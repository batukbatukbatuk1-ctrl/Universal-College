<?php
const REPORT_JOIN =
    ASSIGN_JOIN .
    ' JOIN lessons l ON l.assignment_id=a.id JOIN attendance r ON r.lesson_id=l.id JOIN students s ON s.id=r.student_id JOIN lesson_periods lp ON l.period_id=lp.id ';
const REPORT_COLS = [
    'day' => 'day',
    'period' => 'period_id',
    'group_name' => 'groups',
    'teacher_name' => 'teacher_id',
    'subject_name' => 'subjects',
    'code' => 'code',
    'name' => 'name',
    'status' => 'status',
];
const REPORT_SELECT = 'SELECT l.day,lp.name period,g.name group_name,teacher.name teacher_name,sub.name subject_name,s.code,s.name,r.status ';
const REPORT_RANGES = ['custom', 'five_days', 'daily', 'weekly', 'monthly', 'term'];
const REPORT_BUCKETS = ['daily', 'weekly', 'monthly'];
const REPORT_IDS = ['group_id', 'teacher_id', 'subject_id', 'semester_id'];
const CARD_STATUSES = ['present', 'absent', 'late', 'sick', 'excused'];

function dashboardParams(): array
{
    $range = $_GET['range'] ?? 'custom';
    $bucket = $_GET['bucket'] ?? 'daily';
    if (!in_array($range, REPORT_RANGES, true) || !in_array($bucket, REPORT_BUCKETS, true)) {
        reject();
    }
    foreach (['from', 'to'] as $key) {
        if (isset($_GET[$key]) && (!is_string($_GET[$key]) || !validDay($_GET[$key]))) {
            reject();
        }
    }
    $params = ['range' => $range, 'bucket' => $bucket];
    foreach (REPORT_IDS as $key) {
        $id = $_GET[$key] ?? ($key === 'semester_id' ? setting('current_semester', '0') : 0);
        if ((!is_string($id) && !is_int($id)) || !preg_match('/^\d{1,10}$/D', (string) $id) || $id > 2147483647) {
            reject();
        }
        $params[$key] = (int) $id;
    }
    [$params['from'], $params['to']] = reportDates();
    if ($params['to'] < $params['from']) {
        reject();
    }
    return $params;
}

function dashboardReturn(array $params): void
{
    echo '<p>' . linkTo('dashboard', 'back_dashboard', $params) . '</p>';
}

function reportDates(): array
{
    return match ($_GET['range'] ?? 'custom') {
        'five_days' => [schoolDays(today())[0], schoolDays(today())[4]],
        'daily' => [today(), today()],
        'weekly' => [date('Y-m-d', strtotime('monday this week')), date('Y-m-d', strtotime('sunday this week'))],
        'monthly' => [date('Y-m-01'), date('Y-m-t')],
        'term' => (function () {
            $dates = query('SELECT starts,ends FROM semesters WHERE id=?', [
                (int) ($_GET['semester_id'] ?? 0),
            ])->fetch(PDO::FETCH_NUM);
            if (!$dates) {
                reject('choose_term');
            }
            return $dates;
        })(),
        default => [$_GET['from'] ?? today(), $_GET['to'] ?? today()],
    };
}
function assignmentFilter(array $u): array
{
    [$scope, $args] = scopeSQL($u);
    foreach (REPORT_IDS as $k) {
        if ($id = (int) ($_GET[$k] ?? ($k === 'semester_id' ? setting('current_semester', '0') : 0))) {
            $scope .= " AND a.$k=?";
            $args[] = $id;
        }
    }
    return [$scope, $args];
}
function reportFilter(array $u): array
{
    [$scope, $args] = assignmentFilter($u);
    [$from, $to] = reportDates();
    if (!validDay($from) || !validDay($to) || $to < $from) {
        reject();
    }
    $where = "$scope AND l.day BETWEEN ? AND ?";
    if (($_GET['range'] ?? '') === 'five_days') {
        $where .= ' AND WEEKDAY(l.day)<5';
    }
    array_push($args, $from, $to);
    if (isset($_GET['status']) && in_array($_GET['p'] ?? '', ['reports', 'xlsx', 'pdf'], true)) {
        if (!in_array($_GET['status'], CARD_STATUSES, true)) {
            reject();
        }
        $where .= ' AND r.status=?';
        $args[] = $_GET['status'];
    }
    return [$where, $args, $from, $to];
}
function stats(array $u): array
{
    [$where, $args] = reportFilter($u);
    $counts = array_fill_keys(STATUSES, 0);
    foreach (
        query('SELECT r.status,COUNT(*) total' . REPORT_JOIN . " WHERE $where GROUP BY r.status", $args)
        as $r
    ) {
        $counts[$r['status']] = (int) $r['total'];
    }
    return $counts;
}
function pct(array $c): string
{
    $den = $c['present'] + $c['late'] + $c['absent'];
    return $den ? round((100 * ($c['present'] + $c['late'])) / $den, 1) . '%' : '—';
}
function reportFilters(array $u, string $p): void
{
    echo '<form class="tools" method="get">';
    hidden('p', $p);
    if (isset($_GET['dashboard'])) {
        hidden('dashboard', '1');
    }
    if ($p === 'reports') {
        hidden('bucket', $_GET['bucket'] ?? 'daily');
        if (isset($_GET['status'])) {
            hidden('status', $_GET['status']);
        }
    }
    selectBox(
        'range',
        choices(REPORT_RANGES),
        $_GET['range'] ?? 'custom',
        true,
    );
    [$from, $to] = reportDates();
    field('from', 'date', $from);
    field('to', 'date', $to);
    [$scope, $args] = scopeSQL($u);
    foreach (
        [
            'group_id' => 'g.name',
            'subject_id' => 'sub.name',
            'teacher_id' => 'teacher.name',
            'semester_id' => 'sem.name',
        ]
        as $k => $name
    ) {
        $opts = query("SELECT DISTINCT a.$k,$name" . ASSIGN_JOIN . "WHERE $scope ORDER BY $name", $args)->fetchAll(
            PDO::FETCH_KEY_PAIR,
        );
        selectBox(
            $k,
            [0 => t('all')] + $opts,
            $_GET[$k] ?? ($k === 'semester_id' ? setting('current_semester', '0') : 0),
        );
    }
    if ($p !== 'reports') {
        selectBox('bucket', choices(REPORT_BUCKETS), $_GET['bucket'] ?? 'daily', true);
    }
    button('filter');
    echo '</form>';
}
function chart(string $kind, array $data): void
{
    echo '<div class="chart"><canvas role="img" aria-label="' .
        e(implode(', ', array_map(fn($k, $v) => "$k $v", array_keys($data), $data))) .
        '" data-kind="' .
        e($kind) .
        '" data-chart="' .
        e(json_encode($data, JSON_UNESCAPED_UNICODE)) .
        '"></canvas></div>';
}
function dashboardCards(array $u, string $where, array $args, array $counts, array $filters): void
{
    [$scope, $params] = assignmentFilter($u);
    if ($params) {
        $totals = query('SELECT COUNT(DISTINCT s.id) students,COUNT(DISTINCT a.teacher_id) teachers,
            COUNT(DISTINCT a.group_id) AS `groups`,COUNT(DISTINCT a.subject_id) subjects' .
            ASSIGN_JOIN . " LEFT JOIN enrollments en ON en.group_id=g.id LEFT JOIN students s ON s.id=en.student_id
            AND s.active=1 WHERE $scope AND a.active=1 AND g.active=1 AND teacher.active=1", $params)->fetch();
    } else {
        $totals = [
            'students' => one('SELECT COUNT(*) FROM students WHERE active=1'),
            'teachers' => one("SELECT COUNT(*) FROM users WHERE active=1 AND role_id='teacher'"),
            'groups' => one('SELECT COUNT(*) FROM `groups` WHERE active=1'),
            'subjects' => one('SELECT COUNT(*) FROM subjects'),
        ];
    }
    $students = query("SELECT COUNT(DISTINCT CASE WHEN r.status='present' THEN r.student_id END) present,
        COUNT(DISTINCT CASE WHEN r.status='absent' THEN r.student_id END) absent,
        COUNT(DISTINCT CASE WHEN r.status='late' THEN r.student_id END) late,
        COUNT(DISTINCT CASE WHEN r.status='sick' THEN r.student_id END) sick,
        COUNT(DISTINCT CASE WHEN r.status='excused' THEN r.student_id END) excused,
        MAX(r.is_sample) sample_flag" . REPORT_JOIN . "WHERE $where", $args)->fetch();
    $filters['dashboard'] = 1;
    echo '<div class="cards">';
    foreach (['students','teachers','groups','subjects','present','absent','late','percent','sick','excused'] as $key) {
        $value = $key === 'percent' ? pct($counts) : ($totals[$key] ?? $students[$key]);
        $status = in_array($key, CARD_STATUSES, true);
        $page = $status ? 'reports' : ($key === 'percent' ? 'analytics' : $key);
        $href = url($page, $status ? ['status' => $key] + $filters : $filters);
        echo '<article>' . sidebarIcon($page === $key ? $key : 'attendance') .
            '<span>' . label($key) . '</span><strong>' . e($value) . '</strong>' .
            '<a class="card-details" href="' . e($href) . '" aria-label="' .
            label($key) . ' · ' . e($value) . ' · ' . label('view_details') . '">' .
            label('view_details') . '<span aria-hidden="true">→</span></a></article>';
    }
    echo '</div><p>';
    if ($students['sample_flag']) {
        echo '<strong>' . label('sample_data') . '.</strong> ';
    }
    echo label('student_counts') . '</p>';
}

function dashboardPeriods(array $u, array $filters, string $where, array $args): void
{
    [$scope, $params] = assignmentFilter($u);
    $periods = [
        'daily' => [today(), today()],
        'weekly' => [date('Y-m-d', strtotime('monday this week')), date('Y-m-d', strtotime('sunday this week'))],
        'monthly' => [date('Y-m-01'), date('Y-m-t')],
    ];
    $term = $filters['semester_id'];
    $conditions = [];
    foreach ($periods as $name => [$start, $end]) {
        $conditions[$name] = ['l.day BETWEEN ? AND ?', [$start, $end]];
    }
    $conditions['term'] = [
        $term ? 'l.day BETWEEN sem.starts AND sem.ends' : '? BETWEEN sem.starts AND sem.ends AND l.day BETWEEN sem.starts AND sem.ends',
        $term ? [] : [today()],
    ];
    echo '<section class="panel" data-dashboard-periods><h2>' . label('attendance_periods') . '</h2>';
    $rows = [];
    foreach ($conditions as $name => [$condition, $values]) {
        $row = query("SELECT COUNT(DISTINCT CASE WHEN r.status='present' THEN r.student_id END) present,
            COUNT(DISTINCT CASE WHEN r.status='late' THEN r.student_id END) late,
            COUNT(DISTINCT CASE WHEN r.status='absent' THEN r.student_id END) absent,
            COUNT(DISTINCT CASE WHEN r.status='sick' THEN r.student_id END) sick,
            COUNT(DISTINCT CASE WHEN r.status='excused' THEN r.student_id END) excused,
            SUM(r.status='present') present_rows,SUM(r.status='late') late_rows,SUM(r.status='absent') absent_rows" .
            REPORT_JOIN . "WHERE $scope AND $condition", [...$params, ...$values])->fetch();
        $row['percent'] = pct(['present' => (int) $row['present_rows'], 'late' => (int) $row['late_rows'], 'absent' => (int) $row['absent_rows']]);
        $row['period'] = t($name === 'daily' ? 'today_attendance' : $name);
        $rows[] = $row;
    }
    grid($rows, ['period'=>'range','present'=>'present','late'=>'late','absent'=>'absent','sick'=>'sick','excused'=>'excused','percent'=>'percent']);
    echo '<h2>' . label('group_attendance') . '</h2><p>' . label('group_attendance_units') . '</p>';
    listing("SELECT g.name group_name,SUM(r.status='present') present,SUM(r.status='late') late,
        SUM(r.status='absent') absent,SUM(r.status='sick') sick,SUM(r.status='excused') excused,
        COALESCE(CONCAT(ROUND(100*SUM(r.status IN ('present','late'))/
            NULLIF(SUM(r.status IN ('present','late','absent')),0),1),'%'),'—') percent" .
        REPORT_JOIN . "WHERE $where GROUP BY g.id,g.name ORDER BY g.name", $args,
        ['group_name'=>'groups','present'=>'present','late'=>'late','absent'=>'absent','sick'=>'sick','excused'=>'excused','percent'=>'percent']);
    echo linkTo('reports', 'reports', ['dashboard'=>1] + $filters) . '</section>';
}

function reportPage(string $p, array $u): void
{
    if ($p === 'dashboard' && !isset($_GET['from']) && !isset($_GET['to'])) {
        $_GET['range'] ??= 'five_days';
    }
    $filters = dashboardParams();
    [$where, $args] = reportFilter($u);
    if ($p !== 'dashboard' && isset($_GET['dashboard'])) {
        dashboardReturn($filters);
    }
    reportFilters($u, $p);
    $c = stats($u);
    if ($p === 'analytics') {
        echo '<p class="tools"><strong>' . label('percent') . ' ' . pct($c) . '</strong>' .
            linkTo('reports', 'reports', ['dashboard' => 1] + $filters) . '</p>';
    }
    if ($p === 'dashboard') {
        dashboardCards($u, $where, $args, $c, $filters);
        dashboardPeriods($u, $filters, $where, $args);
        if ($u['role_id'] === 'admin') {
            require ROOT . '/app/views/admin/dashboard.php';
        }
    }
    if ($p !== 'reports') {
        $bucket = match ($_GET['bucket'] ?? 'daily') {
            'weekly' => 'DATE_SUB(l.day,INTERVAL WEEKDAY(l.day) DAY)',
            'monthly' => "DATE_FORMAT(l.day,'%Y-%m')",
            default => 'l.day',
        };
        $collapsible = $p === 'dashboard';
        $panelEnd = $collapsible ? '</details>' : '</section>';
        echo '<div class="twocol">';
        if ($collapsible) {
            echo '<details class="panel dashboard-chart"><summary>' . label('status') . '</summary>';
        } else {
            panel('status');
        }
        chart('doughnut', array_combine(array_map('t', array_keys($c)), array_values($c)));
        foreach ($c as $k => $v) {
            echo '<span class="chip data-badge badge-' . $k . '">' . label($k) . ' ' . e($v) . '</span>';
        }
        echo $panelEnd;
        if ($collapsible) {
            echo '<details class="panel dashboard-chart" open><summary>' . label($bucket === 'l.day' ? 'daily_count' : 'trend') . '</summary>';
        } else {
            panel('trend');
        }
        $series = query(
            "SELECT $bucket period,SUM(r.status IN ('present','late'))" .
                REPORT_JOIN . "WHERE $where GROUP BY period ORDER BY period",
            $args,
        )->fetchAll(PDO::FETCH_KEY_PAIR);
        if (($_GET['range'] ?? '') === 'five_days' && $bucket === 'l.day') {
            $series = array_replace(array_fill_keys(schoolDays(today()), 0), $series);
        }
        chart('line', $series);
        echo $panelEnd . '</div>';
        if ($p === 'dashboard' && $u['role_id'] === 'teacher') {
            require_once ROOT . '/app/views/teacher/dashboard.php';
            renderTeacherDashboard((int) $u['id']);
        }
        if ($p === 'dashboard' && $u['role_id'] === 'manager') {
            require_once ROOT . '/app/views/manager/dashboard.php';
            renderManagerDashboard($where, $args);
        }

        foreach (
            ['groups' => 'g.name', 'subjects' => 'sub.name', 'teachers' => 'teacher.name']
            as $title => $col
        ) {
            if ($collapsible) {
                echo '<details class="panel dashboard-chart"><summary>' . label($title) . '</summary>';
            } else {
                panel($title);
            }
            echo '<p>' . label('completion_rate') . '</p>';
            chart(
                'bar',
                query(
                    "SELECT $col,ROUND(100*SUM(r.status<>'unrecorded')/COUNT(*))" .
                        REPORT_JOIN .
                        "WHERE $where GROUP BY $col ORDER BY 2 DESC LIMIT 20",
                    $args,
                )->fetchAll(PDO::FETCH_KEY_PAIR),
            );
            echo $panelEnd;
        }
        return;
    }
    panel('reports');
    if (isset($_GET['status'])) {
        $unique = one('SELECT COUNT(DISTINCT r.student_id)' . REPORT_JOIN . "WHERE $where", $args);
        echo '<p><strong>' . label($_GET['status']) . '</strong> · ' . label('students') . ' ' . e($unique) .
            ' · ' . label('attendance_rows') . ' ' . e($c[$_GET['status']]) . '</p>';
    }
    echo '<div class="tools">' .
        linkTo('xlsx', 'excel_export', $_GET) .
        linkTo('pdf', 'pdf_export', $_GET) .
        '</div>';
    listing(REPORT_SELECT . REPORT_JOIN . "WHERE $where ORDER BY l.day,l.id,s.name", $args, REPORT_COLS);
    echo '</section>';
    if (isset($_GET['status'])) {
        return;
    }
    panel('frequent');
    listing(
        'SELECT s.code,s.name,COUNT(*) total' .
            REPORT_JOIN .
            "WHERE $where AND r.status='absent' GROUP BY s.id,s.code,s.name ORDER BY total DESC",
        $args,
        ['code' => 'code', 'name' => 'name', 'total' => 'absent'],
    );
    echo '</section>';
    panel('incomplete');
    listing(
        'SELECT l.day,g.name group_name,teacher.name teacher_name,COUNT(*) total' .
            REPORT_JOIN .
            "WHERE $where AND r.status='unrecorded' GROUP BY l.id,l.day,g.name,teacher.name ORDER BY l.day DESC",
        $args,
        ['day' => 'day', 'group_name' => 'groups', 'teacher_name' => 'teacher_id', 'total' => 'unrecorded'],
    );
    echo '</section>';
}
function exportReport(string $type, array $u): never
{
    dashboardParams();
    [$where, $args, $from, $to] = reportFilter($u);
    $rows = query(
        REPORT_SELECT . REPORT_JOIN . "WHERE $where ORDER BY l.day,l.id,s.name LIMIT 20001",
        $args,
    )->fetchAll();
    if (count($rows) > 20000) {
        reject('narrow');
    }
    $c = stats($u);
    if ($type === 'xlsx') {
        sheetDownload(
            'attendance',
            array_map('t', array_values(REPORT_COLS)),
            array_map(function ($r) {
                $r['status'] = t($r['status']);
                return array_values($r);
            }, $rows),
        );
    }
    if (count($rows) > 2000) {
        reject('narrow');
    }
    ob_start();
    echo '<html><meta charset="UTF-8"><style>body{font:10px DejaVu Sans}table{width:100%;border-collapse:collapse}td,th{border-bottom:1px solid #ddd;padding:4px}th{color:#193e8a}</style><body><img width="40" src="data:' .
        (str_ends_with(logoPath(), '.png') ? 'image/png' : 'image/svg+xml') .
        ';base64,' .
        base64_encode(file_get_contents(ROOT . '/public/' . logoPath())) .
        '"><h1>' .
        e(setting('school', envv('APP_NAME'))) .
        '</h1><h2>' .
        label('reports') .
        '</h2><p>' .
        e("$from — $to · " . today()) .
        '</p>';
    grid($rows, REPORT_COLS);
    echo '<p>' . label('percent') . ' ' . pct($c) . '</p>';
    foreach ($c as $k => $v) {
        echo label($k) . ' ' . e($v) . ' &nbsp; ';
    }
    echo '<p>' . label('signature') . ' __________________</p></body></html>';
    $html = ob_get_clean();
    $pdf = new Dompdf\Dompdf();
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->setPaper('A4', 'landscape');
    $pdf->render();
    $pdf->getCanvas()->page_text(745, 565, '{PAGE_NUM} / {PAGE_COUNT}', 'Helvetica', 9);
    $pdf->stream('attendance.pdf');
    exit();
}
