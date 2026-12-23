<?php

const TEACHER_PAGE_SIZES = [10, 25, 50, 100];

function teacherDirectoryFilter(array $user): array
{
    $where = ["x.role_id='teacher'"];
    $args = [];
    $filters = [];
    $scope = '1=1';
    $scopeArgs = [];
    if (isset($_GET['dashboard'])) {
        permit('report');
        $filters = dashboardParams() + ['dashboard' => 1];
        [$scope, $scopeArgs] = assignmentFilter($user);
        $where[] = 'x.active=1';
    } elseif ($user['role_id'] === 'teacher') {
        [$scope, $scopeArgs] = scopeSQL($user);
    }
    foreach (['teacher_group', 'teacher_subject'] as $key) {
        $value = $_GET[$key] ?? '0';
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^\d{1,10}$/D', (string)$value) || $value > 2147483647) {
            reject();
        }
        $filters[$key] = (int)$value;
    }
    $filterStatus = $_GET['account_status'] ?? '';
    if (!in_array($filterStatus, ['', 'active', 'inactive', 'pending'], true)) {
        reject();
    }
    $filters['account_status'] = $filterStatus;
    if ($filterStatus !== '') {
        $where[] = match ($filterStatus) {
            'active' => 'x.active=1',
            'pending' => 'x.active=0 AND x.registration_pending=1',
            default => 'x.active=0 AND x.registration_pending=0',
        };
    }
    $term = $_GET['search'] ?? '';
    if (!is_string($term) || mb_strlen($term) > 180) {
        reject();
    }
    $filters['search'] = trim($term);
    if ($filters['search'] !== '') {
        $pattern = '%' . strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $where[] = "(x.name LIKE ? ESCAPE '!' OR x.username LIKE ? ESCAPE '!' OR x.email LIKE ? ESCAPE '!')";
        array_push($args, $pattern, $pattern, $pattern);
    }
    if ($filters['teacher_group']) {
        $scope .= ' AND a.group_id=?';
        $scopeArgs[] = $filters['teacher_group'];
    }
    if ($filters['teacher_subject']) {
        $scope .= ' AND a.subject_id=?';
        $scopeArgs[] = $filters['teacher_subject'];
    }
    if ($scopeArgs) {
        $activeGroup = isset($filters['dashboard']) ? ' AND g.active=1' : '';
        $where[] = 'EXISTS(SELECT 1' . ASSIGN_JOIN .
            "WHERE $scope AND a.teacher_id=x.id AND a.active=1$activeGroup)";
        array_push($args, ...$scopeArgs);
    }
    $size = filter_var($_GET['per_page'] ?? 25, FILTER_VALIDATE_INT);
    if (!in_array($size, TEACHER_PAGE_SIZES, true)) {
        reject();
    }
    $filters['per_page'] = $size;
    $sort = $_GET['sort'] ?? 'id';
    $filters['sort'] = is_string($sort) && in_array($sort,['id','name','username','active','subjects','classes'],true) ? $sort : 'id';
    $filters['dir'] = ($_GET['dir'] ?? '') === 'asc' ? 'asc' : 'desc';
    return [implode(' AND ', $where), $args, $filters];
}

function teacherDirectoryRows(string $where, array $args, int $limit, int $offset = 0): array
{
    $order = match ($_GET['sort'] ?? 'id') {
        'name' => 'x.name',
        'username' => 'x.username',
        'active' => 'x.active',
        'subjects' => '(SELECT MIN(s.name) FROM teacher_assignments a JOIN subjects s ON s.id=a.subject_id WHERE a.active=1 AND a.teacher_id=x.id)',
        'classes' => '(SELECT MIN(g.name) FROM teacher_assignments a JOIN `groups` g ON g.id=a.group_id WHERE a.active=1 AND a.teacher_id=x.id)',
        default => 'x.id',
    };
    $direction = ($_GET['dir'] ?? '') === 'asc' ? 'ASC' : 'DESC';
    $rows = query("SELECT x.id,x.name,x.email,x.username,x.role_id,x.active,x.registration_pending,
        EXISTS(SELECT 1 FROM approved_accounts aa WHERE aa.user_id=x.id) google_ok
        FROM users x WHERE $where ORDER BY $order $direction,x.id DESC LIMIT ? OFFSET ?", [...$args,$limit,$offset])->fetchAll();
    if (!$rows) {
        return [];
    }
    $ids = array_column($rows, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $assignments = query("SELECT DISTINCT a.teacher_id,g.id group_id,g.name group_name,sub.id subject_id,sub.name subject_name" .
        ASSIGN_JOIN . "WHERE a.active=1 AND a.teacher_id IN ($placeholders) ORDER BY g.name,sub.name", $ids);
    $classes = [];
    $subjects = [];
    foreach ($assignments as $assignment) {
        $classes[$assignment['teacher_id']][$assignment['group_id']] = $assignment['group_name'];
        $subjects[$assignment['teacher_id']][$assignment['subject_id']] = $assignment['subject_name'];
    }
    foreach ($rows as &$row) {
        $row['classes'] = $classes[$row['id']] ?? [];
        $row['subjects'] = $subjects[$row['id']] ?? [];
        asort($row['subjects'], SORT_NATURAL | SORT_FLAG_CASE);
    }
    unset($row);
    return $rows;
}

function teacherAccountStatus(array $row): string
{
    return $row['active'] ? 'active' : ($row['registration_pending'] ? 'pending' : 'inactive');
}

function exportTeachers(array $user): never
{
    permit('manage');
    [$where, $args] = teacherDirectoryFilter($user);
    if (one("SELECT COUNT(*) FROM users x WHERE $where", $args) > 20000) {
        reject('narrow');
    }
    $rows = [];
    foreach (teacherDirectoryRows($where, $args, 20000) as $row) {
        $rows[] = [$row['id'],$row['name'],$row['email'],$row['username'],t('teacher_' . teacherAccountStatus($row)),
            implode(', ', $row['subjects']),implode(', ', $row['classes']),t($row['role_id']),t($row['google_ok'] ? 'yes' : 'no')];
    }
    sheetDownload('teachers', array_map('t', ['teacher_number','name','email','username','teacher_account_status',
        'subjects','teacher_classes','role_id','google_ok']), $rows);
}

function teacherInitials(string $name): string
{
    $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
    return mb_strtoupper(implode('', array_map(fn($word) => mb_substr($word, 0, 1), array_slice($words, 0, 2))));
}

function teacherBadge(array $row): string
{
    $status = teacherAccountStatus($row);
    return '<span class="teacher-status teacher-status-' . $status . '">' . label('teacher_' . $status) . '</span>';
}

function teacherDirectoryBadges(array $items, string $detailUrl, string $kind = 'groups', bool $all = false): void
{
    echo '<div class="teacher-badges">';
    foreach ($all ? $items : array_slice($items,0,3,true) as $id=>$name) {
        $href = $kind === 'groups' ? url('students',['group_id'=>$id]) : url('subjects',['search'=>$name]);
        echo '<a class="teacher-class" title="' . e($name) . '" href="' . e($href) . '">' . e($name) . '</a>';
    }
    if (!$all && count($items) > 3) {
        echo '<a class="teacher-class teacher-more" href="' . e($detailUrl) . '" aria-label="' .
            label($kind === 'groups' ? 'teacher_classes' : 'subjects') . ' +' . (count($items)-3) . '">+' . (count($items)-3) . '</a>';
    }
    if (!$items) {
        echo '—';
    }
    echo '</div>';
}

function teacherDirectoryEditor(array $filters): void
{
    if (!isset($_GET['add']) && !isset($_GET['edit'])) {
        return;
    }
    permit('manage');
    $id = (int)($_GET['edit'] ?? 0);
    $row = $id ? query(catalogSelect('teachers') . " WHERE x.id=? AND x.role_id='teacher'", [$id])->fetch() : [];
    if ($id && !$row) {
        reject('missing');
    }
    echo '<section class="panel teacher-panel" id="teacher-editor"><div class="tools teacher-panel-heading"><h2>' .
        label($id ? 'edit' : 'teacher_add') . '</h2>' . linkTo('teachers','back',$filters) . '</div>';
    form('entity', 'class="formgrid"');
    hidden('id', $id);
    hidden('entity', 'teachers');
    field('name', 'text', $row['name'] ?? '');
    field('username', 'text', $row['username'] ?? '');
    field('email', 'email', $row['email'] ?? '');
    selectBox('active', [1 => 'yes', 0 => 'no'], $row['active'] ?? 1, true);
    selectBox('google_ok', [1 => 'yes', 0 => 'no'], $row['google_ok'] ?? 0, true);
    field('new_password', 'password', '', false);
    button('save');
    echo linkTo('teachers','cancel',$filters);
    echo '</form></section>';
}

function teachersPage(array $user): void
{
    [$where, $args, $filters] = teacherDirectoryFilter($user);
    $size = $filters['per_page'];
    $total = (int)one("SELECT COUNT(*) FROM users x WHERE $where", $args);
    $lastPage = max(1, (int)ceil($total / $size));
    $page = min(pageNum(), $lastPage);
    $filters['page'] = $page;
    $rows = teacherDirectoryRows($where, $args, $size, ($page - 1) * $size);
    $admin = allowed('manage');
    echo '<div class="teacher-directory">';
    if (isset($filters['dashboard'])) {
        dashboardReturn(array_intersect_key($filters, array_flip(['range','from','to','bucket',...REPORT_IDS])));
    }
    if ($admin) {
        teacherDirectoryEditor($filters);
    }
    if (isset($_GET['details'])) {
        $details = teacherDirectoryRows("$where AND x.id=?", [...$args,(int)$_GET['details']], 1);
        if (!$details) {
            reject('missing');
        }
        $row = $details[0];
        echo '<section class="panel teacher-panel" id="teacher-details"><div class="tools teacher-panel-heading"><h2>' .
            e($row['name']) . '</h2>' . linkTo('teachers','back',$filters) . '</div><dl class="teacher-detail-grid">';
        foreach (['teacher_number'=>$row['id'],'email'=>$row['email'],'username'=>$row['username'],
            'role_id'=>t($row['role_id']),'teacher_account_status'=>t('teacher_' . teacherAccountStatus($row)),
            'google_ok'=>t($row['google_ok'] ? 'yes' : 'no')] as $key=>$value) {
            echo '<div><dt>' . label($key) . '</dt><dd>' . e($value) . '</dd></div>';
        }
        echo '</dl><h3>' . label('subjects') . '</h3>';
        teacherDirectoryBadges($row['subjects'],'','subjects',true);
        echo '<h3>' . label('teacher_classes') . '</h3>';
        teacherDirectoryBadges($row['classes'],'','groups',true);
        echo '<p>' . linkTo('assignments','assignments',['teacher_id'=>$row['id']]) . '</p></section>';
    }
    echo '<section class="panel teacher-panel"><div class="teacher-toolbar"><div><p class="teacher-total">' .
        sprintf(label('teacher_total'), $total) . '</p></div>';
    if ($admin) {
        echo '<div class="teacher-toolbar-actions"><a class="teacher-secondary" href="' . e(url('import',['entity'=>'teachers'])) . '">' .
            label('import') . '</a><a class="teacher-secondary" href="' . e(url('teachers_export',$filters)) . '">' .
            label('excel_export') . '</a><a class="button teacher-add" href="' . e(url('teachers',['add'=>1]+$filters)) .
            '#teacher-editor">+ ' . label('teacher_add') . '</a></div>';
    }
    echo '</div><form class="teacher-filters" method="get">';
    hidden('p','teachers');
    foreach (array_intersect_key($filters,array_flip(['dashboard','range','from','to','bucket',...REPORT_IDS])) as $key=>$value) {
        hidden($key,$value);
    }
    hidden('per_page',$size);
    hidden('sort',$filters['sort']);
    hidden('dir',$filters['dir']);
    echo '<label>' . label('search') . '<input type="search" name="search" maxlength="180" placeholder="' .
        label('teacher_search') . '" value="' . e($filters['search']) . '"></label>';
    [$scope,$scopeArgs] = scopeSQL($user);
    foreach (['teacher_group'=>['a.group_id','g.name','groups'],'teacher_subject'=>['a.subject_id','sub.name','subjects']] as $key=>[$id,$name,$label]) {
        $options = query("SELECT DISTINCT $id,$name" . ASSIGN_JOIN . "WHERE $scope AND a.active=1 ORDER BY $name",$scopeArgs)
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        selectBox($key,[0=>t('all')]+$options,$filters[$key],caption:$label);
    }
    selectBox('account_status',[''=>'all','active'=>'teacher_active','inactive'=>'teacher_inactive','pending'=>'teacher_pending'],
        $filters['account_status'],true,'teacher_account_status');
    echo '<div class="teacher-filter-actions">';
    button('filter');
    echo linkTo('teachers','clear',array_intersect_key($filters,array_flip(['dashboard','range','from','to','bucket','per_page',...REPORT_IDS]))) .
        '</div></form><div class="teacher-table-scroll"><table class="teacher-table"><thead><tr>';
    $columns = ['id'=>'teacher_number','name'=>'teacher','username'=>'username','active'=>'teacher_account_status',
        'subjects'=>'subjects','classes'=>'teacher_classes','actions'=>'teacher_actions'];
    foreach ($columns as $key=>$caption) {
        echo '<th scope="col">' . ($key === 'actions' ? label($caption) : tableSort($key,$caption)) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        $id = (int)$row['id'];
        $detailUrl = url('teachers',['details'=>$id]+$filters) . '#teacher-details';
        $assignUrl = url('assignments',['teacher_id'=>$id]);
        echo '<tr><td data-label="' . label('teacher_number') . '">#' . $id . '</td><td class="teacher-profile-cell"><div class="teacher-profile">' .
            '<span class="teacher-avatar" aria-hidden="true">' . e(teacherInitials($row['name'])) . '</span><div class="teacher-identity">' .
            '<a href="' . e($assignUrl) . '" title="' . e($row['name']) . '">' . e($row['name']) . '</a>' .
            '<small title="' . e($row['email']) . '">' . e($row['email']) . '</small></div></div></td>' .
            '<td data-label="' . label('username') . '" class="teacher-username">' . e($row['username']) . '</td>' .
            '<td data-label="' . label('teacher_account_status') . '">' . teacherBadge($row) . '</td>' .
            '<td data-label="' . label('subjects') . '" class="teacher-subject">';
        teacherDirectoryBadges($row['subjects'],$detailUrl,'subjects');
        echo '</td><td data-label="' . label('teacher_classes') . '">';
        teacherDirectoryBadges($row['classes'],$detailUrl);
        echo '</td><td class="teacher-actions-cell"><button type="button" class="teacher-menu-trigger" popovertarget="teacher-menu-' . $id .
            '" title="' . label('teacher_actions') . '" aria-label="' . label('teacher_actions') . ' · ' . e($row['name']) . '">⋯</button>' .
            '<div popover id="teacher-menu-' . $id . '" class="teacher-menu"><a href="' . e($detailUrl) . '">' . sidebarIcon('view') . label('view_details') . '</a>' .
            '<a href="' . e($assignUrl) . '">' . sidebarIcon('assignments') . label('assignments') . '</a>';
        if ($admin) {
            echo '<a href="' . e(url('teachers',['edit'=>$id]+$filters)) . '#teacher-editor">' . sidebarIcon('edit') . label('edit') . '</a>';
            activeMenuAction('teachers',$row);
        }
        echo '</div></td></tr>';
    }
    echo '</tbody></table>';
    if (!$rows) {
        echo '<p class="teacher-empty">' . label('empty') . '</p>';
    }
    echo '</div><div class="teacher-pagination"><form method="get">';
    hidden('p','teachers');
    foreach ($filters as $key=>$value) {
        if (!in_array($key,['page','per_page'],true)) {
            hidden($key,$value);
        }
    }
    selectBox('per_page',array_combine(TEACHER_PAGE_SIZES,TEACHER_PAGE_SIZES),$size,caption:'teacher_per_page');
    button('apply');
    echo '</form><span>' . sprintf(label('teacher_page_range'),$total ? ($page-1)*$size+1 : 0,min($page*$size,$total),$total) . '</span>' .
        '<nav class="teacher-page-links" aria-label="' . label('teacher_per_page') . '">';
    if ($page > 1) echo linkTo('teachers','prev',['page'=>$page-1]+$filters);
    echo '<span>' . $page . ' / ' . $lastPage . '</span>';
    if ($page < $lastPage) echo linkTo('teachers','next',['page'=>$page+1]+$filters);
    echo '</nav></div></section></div>';
}
