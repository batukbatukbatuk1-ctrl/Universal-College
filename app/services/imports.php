<?php
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
const IMPORTS = [
    'students' => ['code', 'name', 'group_id'],
    'teachers' => ['username', 'email', 'name'],
    'groups' => ['name'],
];
function sheetDownload(string $name, array $headers, array $rows): never
{
    $book = new Spreadsheet();
    $sheet = $book->getActiveSheet();
    foreach ([$headers, ...$rows] as $i => $row) {
        foreach (array_values($row) as $j => $v) {
            $sheet->setCellValueExplicit([$j + 1, $i + 1], (string) $v, DataType::TYPE_STRING);
        }
    }
    $last = Coordinate::stringFromColumnIndex(count($headers));
    $sheet
        ->getStyle('A1:' . $last . '1')
        ->getFont()
        ->setBold(true);
    $sheet->freezePane('A2');
    for ($j = 1; $j <= count($headers); $j++) {
        $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($j))->setWidth(24);
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $name . '.xlsx"');
    (new Xlsx($book))->save('php://output');
    exit();
}
function importPreview(): void
{
    unset($_SESSION['import']);
    $type = post('entity');
    $keys = IMPORTS[$type] ?? null;
    $file = $_FILES['workbook'] ?? null;
    if (
        !$keys ||
        !$file ||
        $file['error'] !== UPLOAD_ERR_OK ||
        $file['size'] > 2097152 ||
        !is_uploaded_file($file['tmp_name'])
    ) {
        reject();
    }
    $path = $file['tmp_name'];
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        reject();
    }
    $size = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $size += $zip->statIndex($i)['size'];
    }
    $zip->close();
    if ($size > 12000000) {
        reject('narrow');
    }
    $reader = new PhpOffice\PhpSpreadsheet\Reader\Xlsx();
    $info = $reader->listWorksheetInfo($path);
    if (count($info) !== 1 || $info[0]['totalRows'] > 501 || $info[0]['totalColumns'] !== count($keys)) {
        reject('template_error');
    }
    $sheet = $reader->load($path)->getActiveSheet();
    $en = require ROOT . '/lang/en.php';
    $mn = require ROOT . '/lang/mn.php';
    $map = [];
    foreach ($keys as $i => $unused) {
        $header = trim((string) $sheet->getCell([$i + 1, 1])->getValue());
        foreach ($keys as $key) {
            if (in_array($header, [$key, $en[$key], $mn[$key]], true)) {
                $map[$i] = $key;
            }
        }
    }
    if (count(array_unique($map)) !== count($keys)) {
        reject('template_error');
    }
    $rows = [];
    $seen = [];
    $errors = [];
    $existing = match ($type) {
        'students' => ['code' => 'SELECT 1 FROM students WHERE code=?'],
        'teachers' => [
            'email' => 'SELECT 1 FROM users WHERE email=?',
            'username' => 'SELECT 1 FROM users WHERE username=?',
        ],
        'groups' => ['name' => 'SELECT 1 FROM `groups` WHERE name=?'],
    };
    for ($i = 2; $i <= $info[0]['totalRows']; $i++) {
        $row = [];
        $bad = false;
        foreach ($map as $j => $key) {
            $cell = $sheet->getCell([$j + 1, $i]);
            $val = trim((string) $cell->getValue());
            $row[$key] = $val;
            if ($cell->isFormula() || $val === '' || mb_strlen($val) > 150) {
                $bad = true;
            }
        }
        if (!array_filter($row)) {
            continue;
        }
        foreach ($existing as $k => $sql) {
            $token = $k . ':' . mb_strtolower($row[$k]);
            if (isset($seen[$token]) || one($sql, [$row[$k]])) {
                $bad = true;
            }
            $seen[$token] = true;
        }
        if (
            $type === 'teachers' &&
            (!filter_var($row['email'], FILTER_VALIDATE_EMAIL) ||
                !preg_match('/^[\w.-]{1,80}$/D', $row['username']))
        ) {
            $bad = true;
        }
        if (
            $type === 'students' &&
            (!one('SELECT id FROM `groups` WHERE id=? AND active=1', [$row['group_id']]) ||
                mb_strlen($row['code']) > 64)
        ) {
            $bad = true;
        }
        if ($bad) {
            $errors[] = $i;
        }
        $rows[] = $row;
    }
    $_SESSION['import'] = ['type' => $type, 'rows' => $rows, 'errors' => $errors, 'time' => time()];
}
function importPage(): void
{
    permit('manage');
    panel('import');
    echo '<p>' . label('import_help') . '</p>';
    echo '<div class="tools">';
    foreach (IMPORTS as $k => $keys) {
        echo linkTo('template', $k, ['entity' => $k]);
    }
    echo '</div>';
    form('preview', 'enctype="multipart/form-data" class="tools"');
    $entity = $_GET['entity'] ?? ($_SESSION['import']['type'] ?? 'students');
    selectBox('entity', choices(array_keys(IMPORTS)), is_string($entity) && isset(IMPORTS[$entity]) ? $entity : 'students', true);
    field('workbook', 'file');
    button('preview');
    echo '</form></section>';
    if ($data = $_SESSION['import'] ?? null) {
        panel('preview');
        echo '<p>' . count($data['rows']) . ' · ' . label('rows') . '</p>';
        if ($data['errors']) {
            echo '<p class="alert">' . label('row_errors') . ' ' . e(implode(', ', $data['errors'])) . '</p>';
        }
        grid(array_slice($data['rows'], 0, 40), choices(IMPORTS[$data['type']]));
        if (!$data['errors'] && $data['rows']) {
            form('confirm_import');
            button('confirm_import');
            echo '</form>';
        }
        echo '</section>';
    }
}
function confirmImport(): void
{
    $d = $_SESSION['import'] ?? null;
    if (!$d || $d['errors'] || time() - $d['time'] > 900) {
        reject('expired');
    }
    transaction(function () use ($d) {
        foreach ($d['rows'] as $row) {
            saveEntity($d['type'], 0, $row + ['active' => '1', 'google_ok' => '0']);
        }
    });
    unset($_SESSION['import']);
}
