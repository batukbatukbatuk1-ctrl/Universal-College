<?php
$grades = [1 => 'grade_one', 2 => 'grade_two', 3 => 'grade_three'];
$gradeFilter = (int) ($_GET['grade_level'] ?? 0);
$yearFilter = (int) ($_GET['group_year'] ?? 0);
$search = is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '';
$scope = implode(' AND ', $where);
$canEdit = allowed('manage');

if ($canEdit) {
    $editId = (int) ($_GET['edit'] ?? 0);
    $group = $editId ? query('SELECT * FROM `groups` WHERE id=?', [$editId])->fetch() : [];
    if ($editId && !$group) {
        reject('missing');
    }
    $name = $group['name'] ?? '';
    $year = $group['group_year'] ?? '';
    $suffix = ' - ' . $year;
    if ($year && str_ends_with($name, $suffix)) {
        $name = substr($name, 0, -strlen($suffix));
    }

    echo '<details class="panel" ' . ($editId ? 'open' : '') . '><summary>' .
        label($editId ? 'edit' : 'add') . '</summary>';
    form('entity', 'class="formgrid"');
    hidden('id', $editId);
    hidden('entity', 'groups');
    selectBox('grade_level', ['' => 'select_grade'] + $grades, $group['grade_level'] ?? '', true);
    echo '<label>' . label('group_name') . '<input name="name" maxlength="113" required value="' . e($name) .
        '"></label><label>' . label('group_year') . '<input name="group_year" type="number" min="1900" max="2199" required value="' .
        e($year ?: ($editId ? '' : date('Y'))) . '"></label>';
    button('save');
    echo '</form></details>';
}

$years = query(
    "SELECT DISTINCT x.group_year FROM `groups` x WHERE $scope AND x.group_year IS NOT NULL ORDER BY x.group_year DESC",
    $params,
)->fetchAll(PDO::FETCH_COLUMN);
$yearNames = $years ? array_combine($years, $years) : [];
panel('groups');
echo '<form class="tools" method="get">';
hidden('p', 'groups');
foreach ($dashboardFilters as $key => $value) {
    hidden($key, $value);
}
selectBox('grade_level', [0 => 'all'] + $grades, $gradeFilter, true);
selectBox('group_year', [0 => t('all')] + $yearNames, $yearFilter);
echo '<label>' . label('group_name') . '<input type="search" name="search" value="' . e($search) . '"></label>';
button('search');
echo '</form>';

if ($gradeFilter) {
    $where[] = 'x.grade_level=?';
    $params[] = $gradeFilter;
}
if ($yearFilter) {
    $where[] = 'x.group_year=?';
    $params[] = $yearFilter;
}
if ($search !== '') {
    $where[] = 'x.name LIKE ?';
    $params[] = "%$search%";
}
$offset = (pageNum() - 1) * 40;
$rows = query(
    'SELECT x.id,x.grade_level,x.name,x.group_year FROM `groups` x WHERE ' . implode(' AND ', $where) .
        " ORDER BY x.group_year DESC,x.grade_level,x.name,x.id LIMIT 41 OFFSET $offset",
    $params,
)->fetchAll();

echo '<div class="scroll"><table><thead><tr><th scope="col">ID</th>';
foreach (['grade_level', 'group_name', 'group_year'] as $key) {
    echo '<th scope="col">' . label($key) . '</th>';
}
echo '</tr></thead><tbody>';
foreach (array_slice($rows, 0, 40) as $row) {
    $id = e($row['id']);
    echo '<tr><td>' . ($canEdit ? '<a href="' . e(url('groups', ['edit' => $row['id']])) . '">' . $id . '</a>' : $id) .
        '</td><td>' . label($grades[$row['grade_level']] ?? 'group_unclassified') . '</td><td>' .
        e($row['name']) . '</td><td>' . e($row['group_year'] ?? '—') . '</td></tr>';
}
if (!$rows) {
    echo '<tr><td colspan="4">' . label('empty') . '</td></tr>';
}
echo '</tbody></table></div>';
pager(count($rows) > 40);
echo '</section>';
