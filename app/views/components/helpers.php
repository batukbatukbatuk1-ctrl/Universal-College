<?php
function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function t(string $key): string
{
    global $words;
    return $words[$key] ?? $key;
}
function label(string $key): string
{
    return e(t($key));
}
function url(string $p, array $args = []): string
{
    return '?' . http_build_query(['p' => $p] + $args);
}
function linkTo(string $p, string $caption, array $args = []): string
{
    return '<a href="' . e(url($p, $args)) . '">' . label($caption) . '</a>';
}
function form(string $action, string $extra = ''): void
{
    echo '<form method="post" ' .
        $extra .
        '>' .
        csrf() .
        '<input type="hidden" name="action" value="' .
        e($action) .
        '">';
}
function hidden(string $name, mixed $value): void
{
    echo '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">';
}
function field(string $name, string $type = 'text', mixed $value = '', bool $required = true): void
{
    echo '<label>' .
        label($name) .
        '<input name="' .
        e($name) .
        '" type="' .
        e($type) .
        '" value="' .
        e($value) .
        '" ' .
        ($required ? 'required' : '') .
        '></label>';
}
function selectBox(string $name, array $options, mixed $selected = '', bool $translate = false, ?string $caption = null): void
{
    echo '<label>' . label($caption ?? $name) . '<select name="' . e($name) . '">';
    foreach ($options as $v => $title) {
        echo '<option value="' .
            e($v) .
            '" ' .
            ((string) $selected === (string) $v ? 'selected' : '') .
            '>' .
            e($translate ? t($title) : $title) .
            '</option>';
    }
    echo '</select></label>';
}
function choices(array $keys): array
{
    return array_combine($keys, $keys);
}
function button(string $key): void
{
    $icon = ['save'=>'check','add'=>'plus','search'=>'search','filter'=>'filter','send'=>'send','backup'=>'import',
        'open'=>'attendance','revoke'=>'logout','read_all'=>'check','apply'=>'check'][$key] ?? null;
    $style = in_array($key, ['save','confirm_import','read_all'], true) ? 'btn-success' : ($key === 'revoke' ? 'btn-warning' : '');
    echo '<button type="submit" class="' . $style . '">' .
        ($icon && function_exists('sidebarIcon') ? sidebarIcon($icon) : '') . label($key) . '</button>';
}
function prefs(string $back): void
{
    form('prefs', 'class="tools compact"');
    hidden('back', $back);
    selectBox('lang', ['mn' => 'Монгол', 'en' => 'English'], $_SESSION['lang'] ?? 'mn');
    selectBox('theme', choices(['system', 'light', 'dark']), $_SESSION['theme'] ?? 'system', true);
    button('apply');
    echo '</form>';
}
function statusBadge(string $key, mixed $value): string
{
    $status = (string)$value;
    if (in_array($key, ['status','old_status','new_status'], true) && in_array($status, ['present','late','absent','sick','excused','unrecorded'], true)) {
        return '<span class="data-badge badge-' . $status . '">' . label($status) . '</span>';
    }
    if (in_array($key, ['active','google_ok','is_read','success'], true)) {
        $yes = (bool)$value;
        $caption = match ($key) {
            'active' => $yes ? 'teacher_active' : 'teacher_inactive',
            'google_ok' => $yes ? 'permission_granted' : 'permission_not_granted',
            'is_read' => $yes ? 'read_status' : 'unread_status',
            default => $yes ? 'success_status' : 'failure_status',
        };
        return '<span class="data-badge badge-' . ($yes ? 'positive' : 'neutral') . '">' . label($caption) . '</span>';
    }
    if ($key === 'role_id') {
        return '<span class="data-badge badge-role">' . label($status) . '</span>';
    }
    return e($value);
}
function tableValue(string $key, mixed $value): string
{
    if (in_array($key,['status','old_status','new_status','role_id','active','google_ok','is_read','success'],true)) {
        return statusBadge($key,$value);
    }
    return match ($key) {
        'groups','subject_id' => '<span class="data-badge badge-class">' . e($value) . '</span>',
        'weekday_no' => isset(WEEKDAYS[$value]) ? label(WEEKDAYS[$value]) : e($value),
        'kind' => label((string)$value),
        'day' => $value !== null ? e(displayDate($value)) : '',
        'created_at' => $value !== null ? e(displayTime($value)) : '',
        default => e($value),
    };
}
function grid(array $rows, array $headers, array $sortLinks = []): void
{
    echo '<div class="scroll"><table' . ($sortLinks ? '' : ' data-local-table') . '><thead><tr>';
    foreach ($headers as $key => $h) {
        echo '<th scope="col">' . (isset($sortLinks[$key]) ? $sortLinks[$key] : label($h)) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($headers as $k => $h) {
            echo '<td data-label="' . label($h) . '">' . tableValue($h,$row[$k] ?? null) . '</td>';
        }
        echo '</tr>';
    }
    if (!$rows) {
        echo '<tr><td colspan="' . count($headers) . '">' . label('empty') . '</td></tr>';
    }
    echo '</tbody></table></div>';
}
function paginationSize(string $key = 'per_page', int $default = 40): int
{
    $value = filter_var($_GET[$key] ?? $default, FILTER_VALIDATE_INT);
    return in_array($value, [10,25,40,50,100], true) ? $value : $default;
}
function queryParameters(array $exclude = []): array
{
    return array_filter(array_diff_key($_GET, array_flip(['p', ...$exclude])), 'is_scalar');
}
function pageSizeControl(string $key, string $pageKey, int $size): void
{
    echo '<form method="get" class="page-size">';
    hidden('p', is_string($_GET['p'] ?? null) ? $_GET['p'] : 'dashboard');
    foreach (queryParameters([$key,$pageKey,'edit','add','details']) as $name=>$value) {
        hidden($name,$value);
    }
    selectBox($key,array_combine([10,25,40,50,100],[10,25,40,50,100]),$size,caption:'teacher_per_page');
    button('apply');
    echo '</form>';
}
function pager(bool $next, ?int $size = null, string $pageKey = 'page', string $sizeKey = 'per_page'): void
{
    $n = pageNum($pageKey);
    $params = queryParameters([$pageKey,'edit','add','details']);
    $page = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'dashboard';
    echo '<div class="tools page-navigation">';
    if ($size !== null) {
        pageSizeControl($sizeKey,$pageKey,$size);
    }
    echo '<nav class="page-links" aria-label="' . label('pagination') . '">';
    if ($n > 1) {
        echo linkTo($page, 'prev', [$pageKey => $n - 1] + $params);
    }
    echo '<span>' . label('page_number') . ' ' . $n . '</span>';
    if ($next) {
        echo linkTo($page, 'next', [$pageKey => $n + 1] + $params);
    }
    echo '</nav></div>';
}
function pageNum(string $key = 'page'): int
{
    $number = filter_var($_GET[$key] ?? 1, FILTER_VALIDATE_INT);
    return max(1, min(100000, $number ?: 1));
}
function tableSort(string $column, string $caption, string $sortKey = 'sort', string $dirKey = 'dir', string $pageKey = 'page'): string
{
    $current = ($_GET[$sortKey] ?? '') === $column;
    $direction = $current && ($_GET[$dirKey] ?? '') === 'asc' ? 'desc' : 'asc';
    $href = url(is_string($_GET['p'] ?? null) ? $_GET['p'] : 'dashboard',
        [$sortKey=>$column,$dirKey=>$direction] + queryParameters([$sortKey,$dirKey,$pageKey,'edit','add','details']));
    return '<a class="table-sort" href="' . e($href) . '" aria-label="' . label($caption) . ' · ' . label('sort') . '">' .
        label($caption) . '<span aria-hidden="true">' . ($current ? ($direction === 'desc' ? '↑' : '↓') : '↕') . '</span></a>';
}
function menuStart(string $id): void
{
    echo '<button type="button" class="action-menu-trigger" popovertarget="' . e($id) .
        '" title="' . label('teacher_actions') . '" aria-label="' . label('teacher_actions') . '">⋮</button>' .
        '<div popover class="action-menu" id="' . e($id) . '">';
}
function menuLink(string $page, string $caption, array $args, string $icon): void
{
    echo '<a href="' . e(url($page,$args)) . '">' . sidebarIcon($icon) . label($caption) . '</a>';
}
function menuEnd(): void
{
    echo '</div>';
}
function activeMenuAction(string $entity, array $row): void
{
    if ($entity === 'users' && (int)$row['id'] === (int)($_SESSION['uid'] ?? 0)) {
        return;
    }
    $active = (bool)$row['active'];
    form('set_active');
    hidden('entity',$entity);
    hidden('id',$row['id']);
    hidden('active',$active ? '0' : '1');
    echo '<button type="submit" class="' . ($active ? 'action-danger' : 'action-positive') . '"' .
        ($active ? ' data-confirm="' . label('deactivate_confirm') . '"' : '') . '>' .
        sidebarIcon($active ? 'minus' : 'check') . label($active ? 'deactivate' : 'activate') . '</button></form>';
}
function listing(string $sql, array $args, array $headers): void
{
    static $index = 0;
    $key = 'list' . ++$index;
    $pageKey = $key . '_page';
    $sizeKey = $key . '_size';
    $searchKey = $key . '_search';
    $sortKey = $key . '_sort';
    $dirKey = $key . '_dir';
    $size = paginationSize($sizeKey);
    $offset = (pageNum($pageKey) - 1) * $size;
    $term = $_GET[$searchKey] ?? '';
    $term = is_string($term) ? mb_substr(trim($term),0,180) : '';
    $sort = $_GET[$sortKey] ?? '';
    $sort = is_string($sort) && isset($headers[$sort]) ? $sort : '';
    $direction = ($_GET[$dirKey] ?? '') === 'asc' ? 'ASC' : 'DESC';
    if ($term !== '' || $sort !== '') {
        $sql = "SELECT records.* FROM ($sql) records";
        if ($term !== '') {
            $parts = [];
            $pattern = '%' . strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']) . '%';
            foreach ($headers as $column => $label) {
                $parts[] = "CAST(records." . '`' . $column . '`' . " AS CHAR) LIKE ? ESCAPE '!'";
                $args[] = $pattern;
            }
            $sql .= ' WHERE (' . implode(' OR ', $parts) . ')';
        }
        $order = $sort !== '' ? $sort : array_key_first($headers);
        $sql .= " ORDER BY records." . '`' . $order . '` ' . $direction;
    }
    echo '<form method="get" class="tools table-filter">';
    hidden('p', is_string($_GET['p'] ?? null) ? $_GET['p'] : 'dashboard');
    foreach (queryParameters([$searchKey,$pageKey,'edit','add','details']) as $name=>$value) {
        hidden($name,$value);
    }
    echo '<label>' . label('search') . '<input type="search" name="' . $searchKey . '" value="' . e($term) . '"></label>';
    button('search');
    echo '</form>';
    $rows = query("$sql LIMIT ? OFFSET ?", [...$args,$size+1,$offset])->fetchAll();
    $links = [];
    foreach ($headers as $column=>$caption) {
        $links[$column] = tableSort($column,$caption,$sortKey,$dirKey,$pageKey);
    }
    grid(array_slice($rows, 0, $size), $headers, $links);
    pager(count($rows) > $size, $size, $pageKey, $sizeKey);
}
function filterForm(string $p, array $filters = [], array $options = []): void
{
    echo '<form class="tools" method="get">';
    hidden('p', $p);
    foreach ($filters as $key => $value) {
        hidden($key, $value);
    }
    field('search', 'search', is_string($_GET['search'] ?? null) ? $_GET['search'] : '', false);
    foreach ($options as $key => [$caption,$values]) {
        selectBox($key,$values,$_GET[$key] ?? '',caption:$caption);
    }
    foreach (['sort','dir','per_page'] as $key) {
        if (isset($_GET[$key]) && is_scalar($_GET[$key])) {
            hidden($key,$_GET[$key]);
        }
    }
    button('search');
    echo '<a href="' . e(url($p,$filters)) . '">' . label('clear') . '</a>';
    echo '</form>';
}
function panel(string $name): void
{
    echo '<section class="panel"><h2>' . label($name) . '</h2>';
}
function today(): string
{
    return date('Y-m-d');
}
function validDay(string $v): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
    return $d && $d->format('Y-m-d') === $v;
}
