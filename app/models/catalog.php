<?php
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
    if ($id) {
        if ($p === 'assignments' && (one('SELECT 1 FROM lessons WHERE assignment_id=? LIMIT 1', [$id]) ||
            one('SELECT 1 FROM timetable WHERE assignment_id=? LIMIT 1', [$id]))) {
            reject('locked');
        }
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
function catalogSelect(string $p): string
{
    return match ($p) {
        'students' => 'SELECT x.*,en.group_id FROM students x JOIN enrollments en ON x.id=en.student_id',
        'teachers' => "SELECT x.id,x.name,x.email,x.username,x.role_id,x.active,
            EXISTS(SELECT 1 FROM approved_accounts a WHERE a.user_id=x.id) google_ok,
            (SELECT GROUP_CONCAT(DISTINCT sub.name ORDER BY sub.name SEPARATOR ', ')
             FROM teacher_assignments ta JOIN subjects sub ON sub.id=ta.subject_id
             WHERE ta.teacher_id=x.id) subjects FROM users x",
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
    $where = ['1=1'];
    $params = [];
    if ($p === 'teachers') {
        $where[] = "x.role_id='teacher'";
    }
    $dashboardFilters = [];
    if (isset($_GET['dashboard']) && in_array($p, ['students', 'teachers', 'groups', 'subjects'], true)) {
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
                'teachers' => 'a.teacher_id=x.id',
                'groups' => 'a.group_id=x.id',
                'subjects' => 'a.subject_id=x.id',
            };
            $where[] = 'EXISTS(SELECT 1' . ASSIGN_JOIN .
                "WHERE $scope AND g.active=1 AND teacher.active=1 AND $relation)";
        }
    } elseif ($u['role_id'] === 'teacher') {
        $col = match ($p) {
            'groups' => 'a.group_id=x.id',
            'subjects' => 'a.subject_id=x.id',
            'students' => 'a.group_id=en.group_id',
            'assignments' => 'a.id=x.id',
            default => 'a.teacher_id=x.id',
        };
        $where[] = "EXISTS(SELECT 1 FROM teacher_assignments a WHERE a.teacher_id=? AND $col)";
        $params[] = $u['id'];
    }
    if ($p === 'groups') {
        require ROOT . '/app/views/components/groups.php';
        return;
    }
    $term = trim($_GET['search'] ?? '');
    if ($term !== '') {
        $where[] =
            $p === 'assignments'
                ? 'x.id=?'
                : ($p === 'students'
                    ? '(x.name LIKE ? OR x.code LIKE ?)'
                    : 'x.name LIKE ?');
        $params[] = $p === 'assignments' ? $term : "%$term%";
        if ($p === 'students') {
            $params[] = "%$term%";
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
        echo '<details class="panel" ' .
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
        echo '</form></details>';
    }
    panel($p);
    filterForm($p, $dashboardFilters);
    if ($p === 'teachers') {
        $cols[] = 'subjects';
    }
    $offset = (pageNum() - 1) * 40;
    $rows = query(
        catalogSelect($p) . ' WHERE ' . implode(' AND ', $where) . " ORDER BY x.id DESC LIMIT 41 OFFSET $offset",
        $params,
    )->fetchAll();
    echo '<div class="scroll"><table><thead><tr><th>ID</th>';
    foreach ($cols as $k) {
        echo '<th>' . label($k) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach (array_slice($rows, 0, 40) as $row) {
        echo '<tr><td>' .
            ($admin
                ? '<a href="' . e(url($p, ['edit' => $row['id']])) . '">' . e($row['id']) . '</a>'
                : e($row['id'])) .
            '</td>';
        foreach ($cols as $k) {
            echo '<td>' .
                (in_array($k, ['active', 'google_ok'])
                    ? label($row[$k] ? 'yes' : 'no')
                    : ($k === 'role_id'
                        ? label($row[$k])
                        : e($row[$k]))) .
                '</td>';
        }
        echo '</tr>';
    }
    if (!$rows) {
        echo '<tr><td>' . label('empty') . '</td></tr>';
    }
    echo '</tbody></table></div>';
    pager(count($rows) > 40);
    echo '</section>';
}
