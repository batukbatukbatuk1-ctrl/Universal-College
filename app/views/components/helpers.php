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
    echo '<button type="submit">' . label($key) . '</button>';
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
function grid(array $rows, array $headers): void
{
    echo '<div class="scroll"><table><thead><tr>';
    foreach ($headers as $h) {
        echo '<th>' . label($h) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($headers as $k => $h) {
            echo '<td>' .
                (in_array($h, ['status', 'old_status', 'new_status', 'role_id', 'kind'], true)
                    ? label((string) ($row[$k] ?? ''))
                    : (isset($row[$k]) && $h === 'day'
                        ? e(displayDate($row[$k]))
                        : (isset($row[$k]) && $h === 'created_at'
                            ? e(displayTime($row[$k]))
                            : e($row[$k] ?? '')))) .
                '</td>';
        }
        echo '</tr>';
    }
    if (!$rows) {
        echo '<tr><td colspan="' . count($headers) . '">' . label('empty') . '</td></tr>';
    }
    echo '</tbody></table></div>';
}
function pager(bool $next): void
{
    $n = pageNum();
    $params = $_GET;
    unset($params['page']);
    echo '<div class="tools">';
    if ($n > 1) {
        echo linkTo($params['p'] ?? 'dashboard', 'prev', ['page' => $n - 1] + $params);
    }
    if ($next) {
        echo linkTo($params['p'] ?? 'dashboard', 'next', ['page' => $n + 1] + $params);
    }
    echo '</div>';
}
function pageNum(): int
{
    return max(1, min(100000, (int) ($_GET['page'] ?? 1)));
}
function listing(string $sql, array $args, array $headers): void
{
    $offset = (pageNum() - 1) * 40;
    $rows = query("$sql LIMIT 41 OFFSET $offset", $args)->fetchAll();
    grid(array_slice($rows, 0, 40), $headers);
    pager(count($rows) > 40);
}
function filterForm(string $p, array $filters = []): void
{
    echo '<form class="tools" method="get">';
    hidden('p', $p);
    foreach ($filters as $key => $value) {
        hidden($key, $value);
    }
    field('search', 'search', $_GET['search'] ?? '', false);
    button('search');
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
