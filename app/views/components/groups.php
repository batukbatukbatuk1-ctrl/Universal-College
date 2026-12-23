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

    echo '<details class="panel entity-editor" ' . ($editId ? 'open' : '') . '><summary>' .
        label($editId ? 'edit' : 'add') . '</summary>';
    form('entity', 'class="formgrid"');
    hidden('id', $editId);
    hidden('entity', 'groups');
    selectBox('grade_level', ['' => 'select_grade'] + $grades, $group['grade_level'] ?? '', true);
    echo '<label>' . label('group_name') . '<input name="name" maxlength="113" required value="' . e($name) .
        '"></label><label>' . label('group_year') . '<input name="group_year" type="number" min="1900" max="2199" required value="' .
        e($year ?: ($editId ? '' : date('Y'))) . '"></label>';
    button('save');
    if ($editId) {
        echo linkTo('groups','cancel',queryParameters(['edit','details']));
    }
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
foreach (['sort','dir','per_page'] as $key) {
    if (isset($_GET[$key]) && is_scalar($_GET[$key])) hidden($key,$_GET[$key]);
}
selectBox('grade_level', [0 => 'all'] + $grades, $gradeFilter, true);
selectBox('group_year', [0 => t('all')] + $yearNames, $yearFilter);
selectBox('group_status',[''=>t('all'),1=>t('teacher_active'),0=>t('teacher_inactive')],$_GET['group_status'] ?? '',caption:'active');
echo '<label>' . label('group_name') . '<input type="search" name="search" value="' . e($search) . '"></label>';
button('search');
echo linkTo('groups','clear',$dashboardFilters);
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
if (in_array($_GET['group_status'] ?? '', ['0','1'],true)) {
    $where[] = 'x.active=?';
    $params[] = (int)$_GET['group_status'];
}
$size = paginationSize();
$offset = (pageNum() - 1) * $size;
$sort = $_GET['sort'] ?? '';
$sort = is_string($sort) && in_array($sort,['id','grade_level','name','group_year','active'],true) ? $sort : '';
$order = $sort ? 'x.' . $sort . (($_GET['dir'] ?? '') === 'asc' ? ' ASC' : ' DESC') : 'x.group_year DESC,x.grade_level,x.name';
$rows = query(
    'SELECT x.id,x.grade_level,x.name,x.group_year,x.active FROM `groups` x WHERE ' . implode(' AND ', $where) .
        " ORDER BY $order,x.id LIMIT ? OFFSET ?",
    [...$params,$size+1,$offset],
)->fetchAll();

echo '<div class="scroll"><table><thead><tr><th scope="col">' . tableSort('id','teacher_number') . '</th>';
foreach (['grade_level'=>'grade_level','name'=>'group_name','group_year'=>'group_year','active'=>'active'] as $key=>$caption) {
    echo '<th scope="col">' . tableSort($key,$caption) . '</th>';
}
echo '<th>' . label('teacher_actions') . '</th></tr></thead><tbody>';
foreach (array_slice($rows, 0, $size) as $row) {
    $id = e($row['id']);
    echo '<tr><td>' . ($canEdit ? '<a href="' . e(url('groups', ['edit' => $row['id']] + queryParameters(['edit','details']))) . '">' . $id . '</a>' : $id) .
        '</td><td>' . label($grades[$row['grade_level']] ?? 'group_unclassified') . '</td><td>' .
        e($row['name']) . '</td><td>' . e($row['group_year'] ?? '—') . '</td><td>' .
        statusBadge('active',$row['active']) . '</td><td>';
    menuStart('group-menu-' . $row['id']);
    menuLink('students','students',['group_id'=>$row['id']],'students');
    if (allowed('record')) {
        menuLink('attendance','open_lesson',['attendance_group'=>$row['id']],'attendance');
    }
    if ($canEdit) {
        menuLink('groups','edit',['edit'=>$row['id']]+queryParameters(['edit']),'edit');
        activeMenuAction('groups',$row);
    }
    menuEnd();
    echo '</td></tr>';
}
if (!$rows) {
    echo '<tr><td colspan="6">' . label('empty') . '</td></tr>';
}
echo '</tbody></table></div>';
pager(count($rows) > $size,$size);
echo '</section>';
