<?php
require_once __DIR__ . '/../views/components/teachers.php';
const CATALOG = [
    'groups' => ['name', 'active'],
    'subjects' => ['name', 'subject_code', 'description'],
    'academic_years' => ['name'],
    'semesters' => ['name', 'year_id', 'starts', 'ends'],
    'lesson_periods' => ['name'],
    'assignments' => ['teacher_id', 'group_id', 'subject_id', 'semester_id'],
    'students' => ['code', 'name', 'group_id', 'active'],
    'teachers' => ['name', 'username', 'email', 'active', 'google_ok'],
    'users' => ['name', 'username', 'email', 'role_id', 'active', 'google_ok'],
];
const LOOKUPS = [
    'group_id' => 'SELECT id,name FROM `groups` ORDER BY name',
    'teacher_id' =>
        "SELECT t.id,u.name FROM teachers t JOIN users u ON u.id=t.id WHERE u.active=1 AND role_id='teacher' ORDER BY u.name",
    'subject_id' => 'SELECT id,name FROM subjects ORDER BY name',
    'year_id' => 'SELECT id,name FROM academic_years ORDER BY name',
    'semester_id' =>
        "SELECT s.id,CONCAT(y.name,' / ',s.name) FROM semesters s JOIN academic_years y ON y.id=s.year_id ORDER BY starts DESC",
    'period_id' => 'SELECT id,name FROM lesson_periods ORDER BY id',
];
function catalogTable(string $p): string
{
    if (!isset(CATALOG[$p])) {
        reject();
    }
    return match ($p) {
        'groups' => '`groups`',
        'assignments' => 'teacher_assignments',
        'teachers' => 'users',
        default => $p,
    };
}
function saveEntity(string $p, int $id, array $data): int
{
    $table = catalogTable($p);
    $classification = [];
    if ($p === 'groups' && (isset($data['grade_level']) || isset($data['group_year']))) {
        $grade = $data['grade_level'] ?? '';
        $year = $data['group_year'] ?? '';
        $name = is_string($data['name'] ?? null) ? trim($data['name']) : '';
        if (
            !in_array($grade, ['1', '2', '3'], true) ||
            !is_string($year) || !preg_match('/^(19|20|21)\d{2}$/D', $year) ||
            $name === '' || mb_strlen($name) > 113
        ) {
            reject('group_classification_invalid');
        }
        $data['name'] = $name . ' - ' . $year;
        $data['active'] = '1';
        $classification = ['grade_level' => (int) $grade, 'group_year' => (int) $year];
    }
    $fields = CATALOG[$p];
    $values = [];
    foreach ($fields as $k) {
        if ($p === 'subjects' && $k !== 'name' && !array_key_exists($k, $data)) {
            continue;
        }
        $v = trim((string) ($data[$k] ?? ''));
        if ($p === 'subjects' && $k === 'subject_code' && mb_strlen($v) > 32) {
            reject();
        }
        if ($v === '' || mb_strlen($v) > 150) {
            reject();
        }
        $values[$k] = $v;
    }
    if ($classification) {
        $values += $classification;
        if ($id) {
            unset($values['active']);
        }
    }
    foreach (['active', 'google_ok'] as $k) {
        if (isset($values[$k]) && !in_array($values[$k], ['0', '1'], true)) {
            reject();
        }
    }
    $group = $values['group_id'] ?? null;
    $approved = $values['google_ok'] ?? null;
    unset($values['google_ok']);
    if ($p === 'students') {
        unset($values['group_id']);
    }
    if (in_array($p, ['teachers', 'users'])) {
        if (($newPassword = $data['new_password'] ?? '') !== '') {
            if (
                !is_string($newPassword) ||
                mb_strlen($newPassword) < (int) setting('password_length', '12') ||
                strlen($newPassword) > 72
            ) {
                reject('password_policy');
            }
            $values['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
        }
        if (
            !filter_var($values['email'], FILTER_VALIDATE_EMAIL) ||
            !preg_match('/^[\w.-]{1,80}$/D', $values['username'])
        ) {
            reject();
        }
        $values['role_id'] = $p === 'teachers' ? 'teacher' : $values['role_id'];
        if (
            !in_array($values['role_id'], ['admin', 'teacher', 'manager'], true) ||
            ($id && $id == ($_SESSION['uid'] ?? 0) && (!$values['active'] || $values['role_id'] !== 'admin'))
        ) {
            reject();
        }
        if ($id && $p === 'teachers' && one('SELECT role_id FROM users WHERE id=?', [$id]) !== 'teacher') {
            reject();
        }
        if (
            $id &&
            one('SELECT id FROM teacher_assignments WHERE teacher_id=? LIMIT 1', [$id]) &&
            $values['role_id'] !== 'teacher'
        ) {
            reject();
        }
    }
    if (
        $p === 'semesters' &&
        (!validDay($values['starts']) || !validDay($values['ends']) || $values['ends'] < $values['starts'])
    ) {
        reject();
    }
    $replacementSlots = [];
    if ($p === 'assignments') {
        if (!one("SELECT 1 FROM teachers t JOIN users u ON u.id=t.id
            JOIN `groups` g ON g.id=? WHERE t.id=? AND u.active=1 AND u.role_id='teacher' AND g.active=1",
            [$values['group_id'], $values['teacher_id']])) {
            reject();
        }
        $existing = $id ? query('SELECT * FROM teacher_assignments WHERE id=? FOR UPDATE', [$id])->fetch() : null;
        if ($id && !$existing) {
            reject('missing');
        }
        if ($existing && !$existing['active']) {
            reject('locked');
        }
        if ($existing && (one('SELECT 1 FROM lessons WHERE assignment_id=? LIMIT 1', [$id]) ||
            one('SELECT 1 FROM timetable WHERE assignment_id=? LIMIT 1', [$id]))) {
            foreach ($values as $key => $value) {
                if ($existing[$key] != $value) {
                    $replacementSlots = query('SELECT weekday_no,period_id,LEFT(start_time,5) AS starts,
                        LEFT(end_time,5) AS ends FROM timetable WHERE assignment_id=?', [$id])->fetchAll();
                    archiveAssignment($id);
                    $id = 0;
                    break;
                }
            }
        }
        if (!$id) {
            $prior = query('SELECT id,active FROM teacher_assignments WHERE teacher_id=? AND group_id=? AND subject_id=? AND semester_id=? FOR UPDATE',
                array_values($values))->fetch();
            if ($prior && !$prior['active']) {
                if (one('SELECT 1 FROM timetable old_slot JOIN teacher_assignments old_a ON old_a.id=old_slot.assignment_id
                    JOIN semesters old_sem ON old_sem.id=old_a.semester_id JOIN timetable new_slot ON
                    new_slot.weekday_no=old_slot.weekday_no AND (new_slot.period_id=old_slot.period_id OR
                    (new_slot.start_time<old_slot.end_time AND new_slot.end_time>old_slot.start_time))
                    JOIN teacher_assignments new_a ON new_a.id=new_slot.assignment_id
                    JOIN semesters new_sem ON new_sem.id=new_a.semester_id WHERE old_a.id=? AND new_a.active=1
                    AND (old_a.teacher_id=new_a.teacher_id OR old_a.group_id=new_a.group_id)
                    AND new_sem.starts<=old_sem.ends AND new_sem.ends>=old_sem.starts LIMIT 1 FOR UPDATE', [$prior['id']])) {
                    reject('teacher_overlap');
                }
                query('UPDATE teacher_assignments SET active=1 WHERE id=?', [$prior['id']]);
                if (!one('SELECT 1 FROM timetable WHERE assignment_id=? LIMIT 1', [$prior['id']])) {
                    foreach ($replacementSlots as $slot) {
                        addSlot((int)$prior['id'], (int)$slot['weekday_no'], (int)$slot['period_id'], $slot['starts'], $slot['ends']);
                    }
                }
                audit('restore:assignments:' . $prior['id']);
                return (int) $prior['id'];
            }
        }
    }
    if ($id) {
        if ($table === 'users' && one('SELECT email FROM users WHERE id=?', [$id]) !== $values['email']) {
            query('DELETE FROM google_accounts WHERE user_id=?', [$id]);
            query('DELETE FROM password_reset_tokens WHERE user_id=?', [$id]);
        }
        if (!one("SELECT id FROM $table WHERE id=? FOR UPDATE", [$id])) {
            reject();
        }
        $sets = implode('=?,', array_keys($values)) . '=?';
        if ($table === 'users') {
            $sets .= ',auth_version=auth_version+1';
            if ($values['active'] === '1' || $values['role_id'] !== 'teacher') {
                $sets .= ',registration_pending=0';
            }
        }
        query("UPDATE $table SET $sets WHERE id=?", [...array_values($values), $id]);
    } else {
        $keys = implode(',', array_keys($values));
        $marks = implode(',', array_fill(0, count($values), '?'));
        query("INSERT INTO $table($keys) VALUES($marks)", array_values($values));
        $id = (int) db()->lastInsertId();
        if ($p === 'assignments') {
            foreach ($replacementSlots as $slot) {
                addSlot($id, (int) $slot['weekday_no'], (int) $slot['period_id'], $slot['starts'], $slot['ends']);
            }
        }
    }
    if ($p === 'students') {
        query('INSERT INTO enrollments VALUES(?,?) ON DUPLICATE KEY UPDATE group_id=VALUES(group_id)', [
            $id,
            $group,
        ]);
    }
    if ($table === 'users') {
        if ($values['role_id'] === 'teacher') {
            query('INSERT IGNORE INTO teachers VALUES(?)', [$id]);
        }
        if ($approved) {
            query('INSERT IGNORE INTO approved_accounts VALUES(?)', [$id]);
        } else {
            query('DELETE FROM approved_accounts WHERE user_id=?', [$id]);
        }
    }
    audit("save:$p:$id");
    return $id;
}
function archiveAssignment(int $id): void
{
    permit('manage');
    if (!one('SELECT id FROM teacher_assignments WHERE id=? AND active=1 FOR UPDATE', [$id])) {
        reject('missing');
    }
    query('UPDATE teacher_assignments SET active=0 WHERE id=?', [$id]);
    audit('archive:assignments:' . $id);
}
function setCatalogActive(string $entity, int $id, bool $active): void
{
    permit('manage');
    if (!in_array($entity, ['users','teachers','students','groups'],true) ||
        (in_array($entity,['users','teachers'],true) && $id === (int)($_SESSION['uid'] ?? 0))) {
        reject('denied');
    }
    $table = catalogTable($entity);
    $extra = $entity === 'teachers' ? " AND role_id='teacher'" : '';
    $row = query("SELECT active FROM $table WHERE id=?$extra FOR UPDATE",[$id])->fetch();
    if (!$row) {
        reject('missing');
    }
    if ((bool)$row['active'] !== $active) {
        $changes = $table === 'users' ? ',auth_version=auth_version+1,registration_pending=0' : '';
        query("UPDATE $table SET active=?$changes WHERE id=?",[(int)$active,$id]);
        audit("active:$entity:$id:" . (int)$active);
        if ($active && $table === 'users') {
            notifyUsers('approval','',[$id]);
        }
    }
}
function catalogSelect(string $p): string
{
    return match ($p) {
        'students' => 'SELECT x.*,en.group_id,g.name group_name FROM students x JOIN enrollments en ON x.id=en.student_id JOIN `groups` g ON g.id=en.group_id',
        'teachers' => "SELECT x.id,x.name,x.email,x.username,x.role_id,x.active,
            EXISTS(SELECT 1 FROM approved_accounts a WHERE a.user_id=x.id) google_ok,
            (SELECT GROUP_CONCAT(DISTINCT sub.name ORDER BY sub.name SEPARATOR ', ')
             FROM teacher_assignments ta JOIN subjects sub ON sub.id=ta.subject_id
             WHERE ta.teacher_id=x.id AND ta.active=1) subjects,
            (SELECT GROUP_CONCAT(DISTINCT g.name ORDER BY g.name SEPARATOR ', ')
             FROM teacher_assignments ta JOIN `groups` g ON g.id=ta.group_id
             WHERE ta.teacher_id=x.id AND ta.active=1) AS `groups` FROM users x",
        'assignments' => 'SELECT x.*,teacher.name teacher_name,g.name group_name,sub.name subject_name,sem.name semester_name
            FROM teacher_assignments x JOIN users teacher ON teacher.id=x.teacher_id JOIN `groups` g ON g.id=x.group_id
            JOIN subjects sub ON sub.id=x.subject_id JOIN semesters sem ON sem.id=x.semester_id',
        'users'
            => 'SELECT x.id,x.name,x.email,x.username,x.role_id,x.active,EXISTS(SELECT 1 FROM approved_accounts a WHERE a.user_id=x.id) google_ok FROM users x',
        default => 'SELECT x.* FROM ' . catalogTable($p) . ' x',
    };
}
function catalogPage(string $p, array $u): void
{
    if (
        $u['role_id'] !== 'admin' &&
        !in_array($p, ['groups', 'students', 'subjects', 'teachers', 'assignments'])
    ) {
        reject('denied');
    }
    if ($p === 'teachers') {
        teachersPage($u);
        return;
    }
    $where = ['1=1'];
    $params = [];
    if ($p === 'assignments') {
        $where[] = 'x.active=1';
        if (isset($_GET['teacher_id'])) {
            $where[] = 'x.teacher_id=?';
            $params[] = (int) $_GET['teacher_id'];
        }
    }
    if ($p === 'students' && isset($_GET['group_id']) && !isset($_GET['dashboard'])) {
        $where[] = 'en.group_id=?';
        $params[] = (int) $_GET['group_id'];
    }
    $dashboardFilters = [];
    if (isset($_GET['dashboard']) && in_array($p, ['students', 'groups', 'subjects'], true)) {
        permit('report');
        $dashboardFilters = dashboardParams();
        dashboardReturn($dashboardFilters);
        $dashboardFilters['dashboard'] = 1;
        if ($p !== 'subjects') {
            $where[] = 'x.active=1';
        }
        [$scope, $params] = assignmentFilter($u);
        if ($params) {
            $relation = match ($p) {
                'students' => 'a.group_id=en.group_id',
                'groups' => 'a.group_id=x.id',
                'subjects' => 'a.subject_id=x.id',
            };
            $where[] = 'EXISTS(SELECT 1' . ASSIGN_JOIN .
                "WHERE $scope AND a.active=1 AND g.active=1 AND teacher.active=1 AND $relation)";
        }
    } elseif ($u['role_id'] === 'teacher') {
        $col = match ($p) {
            'groups' => 'a.group_id=x.id',
            'subjects' => 'a.subject_id=x.id',
            'students' => 'a.group_id=en.group_id',
            'assignments' => 'a.id=x.id',
            default => 'a.teacher_id=x.id',
        };
        $where[] = "EXISTS(SELECT 1 FROM teacher_assignments a WHERE a.active=1 AND a.teacher_id=? AND $col)";
        $params[] = $u['id'];
    }
    if ($p === 'groups') {
        require ROOT . '/app/views/components/groups.php';
        return;
    }
    $term = is_string($_GET['search'] ?? null) ? mb_substr(trim($_GET['search']),0,180) : '';
    if ($term !== '') {
        $searchColumns = match ($p) {
            'assignments' => ['CAST(x.id AS CHAR)','teacher.name','g.name','sub.name','sem.name'],
            'students' => ['x.name','x.code','g.name'],
            'users' => ['x.name','x.username','x.email'],
            'subjects' => ['x.name','x.subject_code','x.description'],
            default => ['x.name'],
        };
        $pattern = '%' . strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']) . '%';
        $where[] = '(' . implode(' OR ',array_map(fn($column)=>"$column LIKE ? ESCAPE '!'", $searchColumns)) . ')';
        array_push($params,...array_fill(0,count($searchColumns),$pattern));
    }
    $options = [];
    if (in_array($p,['students','users'],true)) {
        $options['catalog_active'] = ['teacher_account_status',[''=>t('all'),1=>t('teacher_active'),0=>t('teacher_inactive')]];
        $active = $_GET['catalog_active'] ?? '';
        if (in_array($active,['0','1'],true)) {
            $where[] = 'x.active=?';
            $params[] = (int)$active;
        }
    }
    if ($p === 'users') {
        $options['catalog_role'] = ['role_id',[''=>t('all'),'admin'=>t('admin'),'manager'=>t('manager'),'teacher'=>t('teacher')]];
        if (in_array($_GET['catalog_role'] ?? '', ['admin','manager','teacher'],true)) {
            $where[] = 'x.role_id=?';
            $params[] = $_GET['catalog_role'];
        }
    }
    if ($p === 'students' && !isset($_GET['group_id'])) {
        [$groupScope,$groupArgs] = scopeSQL($u);
        $groupOptions = $u['role_id'] === 'teacher'
            ? query('SELECT DISTINCT a.group_id,g.name' . ASSIGN_JOIN . "WHERE $groupScope AND a.active=1 ORDER BY g.name",$groupArgs)->fetchAll(PDO::FETCH_KEY_PAIR)
            : query(LOOKUPS['group_id'])->fetchAll(PDO::FETCH_KEY_PAIR);
        $options['catalog_group'] = ['groups',[''=>t('all')]+$groupOptions];
        if (filter_var($_GET['catalog_group'] ?? '',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])) {
            $where[] = 'en.group_id=?';
            $params[] = (int)$_GET['catalog_group'];
        }
    }
    $admin = allowed('manage');
    if ($p === 'assignments') {
        timetablePanel($u);
    }
    $cols = CATALOG[$p];
    if ($admin) {
        $id = (int) ($_GET['edit'] ?? 0);
        $row = $id ? query(catalogSelect($p) . ' WHERE x.id=?', [$id])->fetch() : [];
        if ($id && !$row) {
            reject();
        }
        echo '<details class="panel entity-editor" ' .
            ($id ? 'open' : '') .
            '><summary>' .
            label($id ? 'edit' : 'add') .
            '</summary>';
        form('entity', 'class="formgrid"');
        hidden('id', $id);
        hidden('entity', $p);
        foreach ($cols as $k) {
            if (isset(LOOKUPS[$k])) {
                selectBox($k, query(LOOKUPS[$k])->fetchAll(PDO::FETCH_KEY_PAIR), $row[$k] ?? '');
            } elseif (in_array($k, ['active', 'google_ok'])) {
                selectBox($k, [1 => 'yes', 0 => 'no'], $row[$k] ?? ($k === 'active' ? 1 : 0), true);
            } elseif ($k === 'role_id') {
                selectBox($k, choices(['teacher', 'manager', 'admin']), $row[$k] ?? 'teacher', true);
            } else {
                field(
                    $k,
                    match ($k) {
                        'email' => 'email',
                        'starts', 'ends' => 'date',
                        default => 'text',
                    },
                    $row[$k] ?? '',
                );
            }
        }
        if (in_array($p, ['users', 'teachers'])) {
            field('new_password', 'password', '', false);
        }
        button('save');
        if ($id) {
            echo linkTo($p,'cancel',queryParameters(['edit','details']));
        }
        echo '</form></details>';
    }
    panel($p);
    if ($p === 'students' && isset($_GET['group_id']) && !isset($_GET['dashboard']) && allowed('record')) {
        echo '<p>' . linkTo('attendance', 'open_lesson', ['attendance_group' => (int) $_GET['group_id']]) . '</p>';
    }
    $listFilters = $dashboardFilters;
    if ($p === 'assignments' && isset($_GET['teacher_id'])) {
        $listFilters['teacher_id'] = (int) $_GET['teacher_id'];
    }
    if ($p === 'students' && isset($_GET['group_id'])) {
        $listFilters['group_id'] = (int) $_GET['group_id'];
    }
    filterForm($p, $listFilters,$options);
    if (isset($_GET['details'])) {
        $detail = query(catalogSelect($p) . ' WHERE ' . implode(' AND ', $where) . ' AND x.id=?',
            [...$params,(int)$_GET['details']])->fetch();
        if (!$detail) {
            reject('missing');
        }
        echo '<section class="record-details" id="record-details"><h3>' . label('view_details') . '</h3><dl class="record-detail-grid">';
        foreach ($cols as $key) {
            $value = $detail[$key] ?? '';
            if ($p === 'assignments') {
                $value = $detail[str_replace('_id','_name',$key)];
            } elseif ($key === 'group_id' && $p === 'students') {
                $value = $detail['group_name'];
            }
            echo '<div><dt>' . label($key) . '</dt><dd>' . statusBadge($key,$value) . '</dd></div>';
        }
        echo '</dl>' . linkTo($p,'back',queryParameters(['details','edit'])) . '</section>';
    }
    $size = paginationSize();
    $offset = (pageNum() - 1) * $size;
    $sort = $_GET['sort'] ?? 'id';
    $sort = is_string($sort) && in_array($sort,['id',...$cols],true) ? $sort : 'id';
    $order = $sort === 'google_ok' ? 'google_ok' : ($p === 'assignments' && $sort !== 'id'
        ? str_replace('_id','_name',$sort) : ($p === 'students' && $sort === 'group_id' ? 'g.name' : 'x.' . $sort));
    $direction = ($_GET['dir'] ?? '') === 'asc' ? 'ASC' : 'DESC';
    $rows = query(
        catalogSelect($p) . ' WHERE ' . implode(' AND ', $where) . " ORDER BY $order $direction,x.id DESC LIMIT ? OFFSET ?",
        [...$params,$size+1,$offset],
    )->fetchAll();
    $displayCols = $p === 'users' ? array_values(array_diff($cols,['email'])) : $cols;
    echo '<div class="scroll"><table><thead><tr><th>' . tableSort('id','teacher_number') . '</th>';
    foreach ($displayCols as $k) {
        echo '<th>' . tableSort($k, $k === 'group_id' ? 'groups' : $k) . '</th>';
    }
    echo '<th>' . label('teacher_actions') . '</th>';
    echo '</tr></thead><tbody>';
    foreach (array_slice($rows, 0, $size) as $row) {
        echo '<tr><td>' .
            ($admin
                ? '<a href="' . e(url($p, ['edit' => $row['id']] + queryParameters(['edit','details']))) . '">' . e($row['id']) . '</a>'
                : e($row['id'])) .
            '</td>';
        foreach ($displayCols as $k) {
            if ($p === 'assignments') {
                $name = $row[str_replace('_id', '_name', $k)];
                echo '<td>' . ($k === 'group_id'
                    ? '<a class="data-badge badge-class" href="' . e(url('students', ['group_id' => $row[$k]])) . '">' . e($name) . '</a>'
                    : ($k === 'subject_id' ? '<span class="data-badge badge-class">' . e($name) . '</span>' : e($name))) . '</td>';
                continue;
            }
            $value = $row[$k] ?? '';
            echo '<td>' . ($k === 'name' && $p === 'users'
                ? '<strong>' . e($value) . '</strong><small class="table-secondary">' . e($row['email']) . '</small>'
                : ($k === 'group_id' && $p === 'students'
                    ? '<a class="data-badge badge-class" href="' . e(url('groups',['search'=>$row['group_name']])) .
                        '">' . e($row['group_name']) . '</a>' : statusBadge($k,$value))) . '</td>';
        }
        echo '<td>';
        menuStart('catalog-menu-' . $row['id']);
        menuLink($p,'view_details',['details'=>$row['id']]+queryParameters(['details','edit']),'view');
        if ($admin) {
            menuLink($p,'edit',['edit'=>$row['id']]+queryParameters(['details','edit']),'edit');
            if (in_array($p,['users','students'],true)) {
                activeMenuAction($p,$row);
            }
        }
        if ($p === 'assignments') {
            if (allowed('record')) {
                menuLink('attendance','open_lesson',['assignment_id'=>$row['id']],'attendance');
            }
            if ($admin) {
                form('archive_assignment');
                hidden('id', $row['id']);
                echo '<button type="submit" class="action-danger" data-confirm="' . label('archive_assignment_confirm') . '">' . sidebarIcon('minus') .
                    label('archive_assignment') . '</button></form>';
            }
        }
        menuEnd();
        echo '</td>';
        echo '</tr>';
    }
    if (!$rows) {
        echo '<tr><td colspan="' . (count($displayCols)+2) . '">' . label('empty') . '</td></tr>';
    }
    echo '</tbody></table></div>';
    pager(count($rows) > $size,$size);
    echo '</section>';
}
