<?php
require_once __DIR__ . '/timetable.php';
const STATUSES = ['present', 'absent', 'late', 'excused', 'sick', 'unrecorded'];
const STATUS_MARKS = ['present' => 'И', 'late' => 'Х', 'absent' => 'Т', 'sick' => 'Ө', 'excused' => 'Ч'];
const ASSIGN_JOIN = ' FROM teacher_assignments a JOIN `groups` g ON g.id=a.group_id JOIN subjects sub ON sub.id=a.subject_id JOIN users teacher ON teacher.id=a.teacher_id JOIN semesters sem ON sem.id=a.semester_id ';
function scopeSQL(array $u): array
{
    return $u['role_id'] === 'teacher' ? ['a.teacher_id=?', [$u['id']]] : ['1=1', []];
}
function openLesson(array $u): int
{
    permit('record');
    [$scope, $params] = scopeSQL($u);
    $day = post('day');
    if (!validDay($day)) {
        reject();
    }
    $aid = (int) post('assignment_id');
    $period = (int) post('period_id');
    return transaction(function () use ($scope, $params, $day, $aid, $period) {
        $g = one(
            'SELECT g.id' .
                ASSIGN_JOIN .
                "WHERE a.id=? AND $scope AND g.active=1 AND ? BETWEEN sem.starts AND sem.ends FOR UPDATE",
            [$aid, ...$params, $day],
        );
        if (!$g) {
            reject('denied');
        }
        $id = one('SELECT id FROM lessons WHERE assignment_id=? AND day=? AND period_id=?', [$aid, $day, $period]);
        if ($id) {
            return (int) $id;
        }
        if (!one('SELECT active FROM teacher_assignments WHERE id=?', [$aid])) {
            reject('locked');
        }
        if (one('SELECT 1 FROM timetable WHERE assignment_id=?', [$aid]) &&
            !one('SELECT 1 FROM timetable WHERE assignment_id=? AND weekday_no=WEEKDAY(?)+1 AND period_id=?',
                [$aid, $day, $period])) {
            reject('outside_timetable');
        }
        query('INSERT INTO lessons(assignment_id,day,period_id) VALUES(?,?,?)', [$aid, $day, $period]);
        $id = (int) db()->lastInsertId();
        query(
            'INSERT INTO attendance(lesson_id,student_id) SELECT ?,s.id FROM students s JOIN enrollments en ON en.student_id=s.id WHERE en.group_id=? AND s.active=1',
            [$id, $g],
        );
        return $id;
    });
}
function lesson(int $id, array $u, bool $lock = false): array
{
    [$scope, $params] = scopeSQL($u);
    $r = query(
        'SELECT l.*,a.active assignment_active,g.name group_name,sub.name subject_name,teacher.name teacher_name' .
            ASSIGN_JOIN .
            " JOIN lessons l ON l.assignment_id=a.id WHERE l.id=? AND $scope" .
            ($lock ? ' FOR UPDATE' : ''),
        [$id, ...$params],
    )->fetch();
    if (!$r) {
        reject('denied');
    }
    return $r;
}
function saveLesson(array $u): void
{
    permit('record');
    transaction(function () use ($u) {
        $l = lesson((int) post('lesson_id'), $u, true);
        if (!$l['assignment_active'] && $u['role_id'] === 'teacher') {
            reject('denied');
        }
        if ((int) $l['version'] !== (int) post('version')) {
            reject('conflict');
        }
        $reason = post('reason', 500);
        if (
            $l['finalized'] &&
            (!$reason || ($u['role_id'] === 'teacher' && setting('allow_edits', 'on') !== 'on'))
        ) {
            reject('reason_required');
        }
        $statuses = $_POST['status'] ?? [];
        $comments = $_POST['comment'] ?? [];
        if (!is_array($statuses) || !is_array($comments) || count($statuses) > 100) {
            reject();
        }
        foreach ($statuses as $id => $status) {
            if (!in_array($status, STATUSES, true)) {
                reject();
            }
            $comment = $comments[$id] ?? '';
            if (!is_string($comment) || mb_strlen($comment) > 500) {
                reject();
            }
            $row = query('SELECT status,comment FROM attendance WHERE lesson_id=? AND id=?', [
                $l['id'],
                $id,
            ])->fetch();
            if (!$row) {
                reject('denied');
            }
            if ($row['status'] === $status && $row['comment'] === $comment) {
                continue;
            }
            query('UPDATE attendance SET status=?,comment=? WHERE id=?', [$status, $comment, $id]);
            query(
                'INSERT INTO attendance_history(attendance_id,user_id,old_status,new_status,reason) VALUES(?,?,?,?,?)',
                [$id, $u['id'], $row['status'], $status, $reason],
            );
        }
        if (post('all_present') === '1') {
            query(
                "INSERT INTO attendance_history(attendance_id,user_id,old_status,new_status,reason) SELECT id,?,status,'present',? FROM attendance WHERE lesson_id=? AND status<>'present'",
                [$u['id'], $reason, $l['id']],
            );
            query("UPDATE attendance SET status='present' WHERE lesson_id=? AND status<>'present'", [$l['id']]);
        }
        query('UPDATE lessons SET version=version+1,finalized=? WHERE id=?', [
            (int) ($l['finalized'] || post('finalize') === '1'),
            $l['id'],
        ]);
        audit('lesson:' . $l['id']);
    });
}
function quickAttendance(array $u): never
{
    $id = (int) post('attendance_id');
    $status = post('chosen_status');
    if (!isset(STATUS_MARKS[$status]) && $status !== 'unrecorded') {
        reject();
    }
    // Reuse the normal save path and its version, permission and history checks.
    $_POST['status'] = [$id => $status];
    $_POST['comment'] = [$id => $_POST['row_comment'] ?? ''];
    unset($_POST['finalize'], $_POST['all_present']);
    saveLesson($u);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['version' => (int) post('version') + 1, 'message' => t('saved')]);
    exit();
}

function attendanceMarks(): void
{
    echo '<div class="attendance-legend">';
    foreach (STATUS_MARKS as $status => $mark) {
        echo '<span><b class="status-mark status-' . $status . '">' . $mark . '</b> ' . label($status) . '</span>';
    }
    echo '</div>';
}
function attendancePage(array $u): void
{
    [$scope, $params] = scopeSQL($u);
    if (allowed('record')) {
        panel('open_lesson');
        $assignmentSearch = $_GET['assignment_search'] ?? '';
        $assignmentSearch = is_string($assignmentSearch) ? trim($assignmentSearch) : '';
        $prefix = strtr($assignmentSearch, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $pattern = '%' . $prefix;
        $groupId = filter_var($_GET['attendance_group'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        echo '<form method="get" class="tools" data-attendance-search>';
        hidden('p', 'attendance');
        field('assignment_search', 'search', $assignmentSearch, false);
        button('search');
        echo '</form>';
        echo '<div id="attendance-search-results">';
        if ($assignmentSearch !== '') {
            $groupScope = $u['role_id'] === 'teacher'
                ? ' AND EXISTS (SELECT 1 FROM teacher_assignments a WHERE a.active=1 AND a.group_id=g.id AND a.teacher_id=?)'
                : '';
            $matchedGroups = query(
                "SELECT g.id, g.name FROM `groups` g WHERE g.active=1
                 AND (g.name LIKE ? ESCAPE '!' OR CONCAT(g.grade_level, '-р анги') LIKE ? ESCAPE '!')
                 $groupScope ORDER BY g.name, g.id LIMIT 100",
                [$prefix, $prefix, ...$params],
            )->fetchAll();
            echo '<h3>' . label('attendance_group_matches') . '</h3>';
            if (!$matchedGroups) {
                echo '<p>' . label('empty') . '</p>';
            }
            foreach ($matchedGroups as $group) {
                echo '<a class="listrow" href="' .
                    e(url('attendance', ['assignment_search' => $assignmentSearch, 'attendance_group' => $group['id']])) .
                    '"' . ((int) $group['id'] === $groupId ? ' aria-current="true"' : '') . '>' .
                    e($group['name']) . '</a>';
            }
        }
        $selectedAssignment = filter_var($_GET['assignment_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $assignments = query(
            "SELECT a.id, CONCAT(g.name,' · ',sub.name,' · ',teacher.name,' · ',sem.name)" . ASSIGN_JOIN .
                "WHERE $scope AND a.active=1 AND g.active=1 AND " .
                ($selectedAssignment ? 'a.id=?' : ($groupId
                    ? 'g.id=?'
                    : "(g.name LIKE ? ESCAPE '!' OR sub.name LIKE ? ESCAPE '!' OR teacher.name LIKE ? ESCAPE '!' OR a.id=?)")) .
                ' ORDER BY g.name,a.id LIMIT 100',
            [...$params, ...($selectedAssignment ? [$selectedAssignment] : ($groupId ? [$groupId] : [$prefix, $pattern, $pattern, (int) $assignmentSearch]))],
        )->fetchAll(PDO::FETCH_KEY_PAIR);
        if (!$assignments) {
            echo '<p>' . label('attendance_no_assignments') . '</p>';
        } else {
            form('open', 'class="tools"');
            selectBox('assignment_id', $assignments);
            field('day', 'date', today());
            selectBox('period_id', query(LOOKUPS['period_id'])->fetchAll(PDO::FETCH_KEY_PAIR));
            button('open');
            echo '</form>';
        }
        echo '</div></section>';
    }
    if ($id = (int) ($_GET['lesson'] ?? 0)) {
        $l = lesson($id, $u);
        panel('roster');
        if ($l['is_sample']) {
            echo '<p>' . label('sample_data') . '</p>';
        }
        echo '<p>' .
            e(
                implode(' · ', [
                    $l['group_name'],
                    $l['subject_name'],
                    $l['day'],
                    t($l['finalized'] ? 'finalized' : 'draft'),
                ]),
            ) .
            '</p>';
        echo '<form class="tools" method="get">';
        hidden('p', 'attendance');
        hidden('lesson', $id);
        hidden('per_page',paginationSize());
        foreach (['sort','dir'] as $key) {
            if (isset($_GET[$key]) && is_scalar($_GET[$key])) hidden($key,$_GET[$key]);
        }
        field('search', 'search', $_GET['search'] ?? '', false);
        selectBox('status', ['' => 'all'] + choices(STATUSES), $_GET['status'] ?? '', true);
        button('filter');
        echo '</form>';
        $term = '%' . ($_GET['search'] ?? '') . '%';
        $status = $_GET['status'] ?? '';
        $size = paginationSize();
        $offset = (pageNum() - 1) * $size;
        $sort = $_GET['sort'] ?? 'name';
        $order = match ($sort) {
            'code' => 's.code',
            'status' => 'r.status',
            'comment' => 'r.comment',
            default => 's.name',
        };
        $direction = ($_GET['dir'] ?? '') === 'desc' ? 'DESC' : 'ASC';
        $rows = query(
            "SELECT r.*,s.code,s.name FROM attendance r JOIN students s ON s.id=r.student_id WHERE lesson_id=? AND (name LIKE ? OR code LIKE ?) AND (?='' OR status=?) ORDER BY $order $direction,s.id LIMIT ? OFFSET ?",
            [$id, $term, $term, $status, $status,$size+1,$offset],
        )->fetchAll();
        if (!allowed('record') || (!$l['assignment_active'] && $u['role_id'] === 'teacher')) {
            $columns = choices(['code','name','status','comment']);
            $links = [];
            foreach ($columns as $key) $links[$key] = tableSort($key,$key);
            grid(array_slice($rows, 0, $size), $columns,$links);
        } else {
            form('save_lesson', 'class="attendance-roster" data-quick-attendance data-save-error="' . label('quick_save_error') .
                '" data-reason-required="' . label('reason_required') . '"');
            hidden('lesson_id', $id);
            hidden('version', $l['version']);
            echo '<div class="scroll"><table><thead><tr>';
            foreach (['code', 'name', 'status', 'comment'] as $k) {
                echo '<th>' . tableSort($k,$k) . '</th>';
            }
            echo '</tr></thead><tbody>';
            foreach (array_slice($rows, 0, $size) as $r) {
                $rid = (int) $r['id'];
                echo '<tr><td>' .
                    e($r['code']) .
                    '</td><td>' .
                    e($r['name']) .
                    '</td><td><div class="status-picker" data-attendance-id="' . $rid . '">';
                foreach (STATUSES as $s) {
                    echo '<label class="status-mark status-' . $s . '" title="' . label($s) . '">' .
                        '<input type="radio" name="status[' . $rid . ']" value="' . $s . '" aria-label="' .
                        e($r['name']) . ' · ' . label($s) . '"' .
                        ($r['status'] === $s ? ' checked' : '') . '><span>' . (STATUS_MARKS[$s] ?? '—') .
                        '</span></label>';
                }
                echo '</div></td><td><input aria-label="' .
                    label('comment') .
                    '" name="comment[' .
                    $rid .
                    ']" maxlength="500" value="' .
                    e($r['comment']) .
                    '"></td></tr>';
            }
            echo '</tbody></table></div><div class="tools">';
            if ($l['finalized']) {
                field('reason');
            } else {
                echo '<label><input type="checkbox" name="finalize" value="1">' . label('finalize') . '</label>';
            }
            button('save');
            echo '<button name="all_present" value="1" data-confirm="' .
                label('all_present') .
                '">' .
                label('all_present') .
                '</button></div></form>';
        }
        attendanceMarks();
        echo '<p data-attendance-feedback role="status" aria-live="polite"></p>';
        pager(count($rows) > $size,$size);
        echo '</section>';
        return;
    }
    lessonHistory($u);
}

function lessonHistory(array $user): void
{
    [$scope, $params] = scopeSQL($user);
    $join = ASSIGN_JOIN . ' JOIN lessons l ON l.assignment_id=a.id ';
    $term = trim(is_string($_GET['history_search'] ?? null) ? $_GET['history_search'] : '');
    $from = $_GET['starts'] ?? '';
    $to = $_GET['ends'] ?? '';
    if (!is_string($from) || !is_string($to) || ($from !== '' && !validDay($from)) ||
        ($to !== '' && !validDay($to)) || mb_strlen($term) > 150) {
        reject();
    }
    $where = [$scope];
    $args = $params;
    if ($term !== '') {
        $like = '%' . strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $where[] = "(sub.name LIKE ? ESCAPE '!' OR teacher.name LIKE ? ESCAPE '!'
            OR g.name LIKE ? ESCAPE '!' OR CAST(l.day AS CHAR) LIKE ? ESCAPE '!')";
        array_push($args, $like, $like, $like, str_replace(['/', '.'], '-', $like));
    }
    if ($from !== '') {
        $where[] = 'l.day >= ?';
        $args[] = $from;
    }
    if ($to !== '') {
        $where[] = 'l.day <= ?';
        $args[] = $to;
    }
    echo '<section class="panel lesson-history" id="lesson-history"><h2>' . label('history') . '</h2>' .
        '<form method="get" action="#lesson-history" class="history-filters">';
    hidden('p', 'attendance');
    hidden('per_page',paginationSize());
    echo '<label class="history-search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" ' .
        'stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>' .
        '<input type="search" name="history_search" maxlength="150" aria-label="' . label('history_search') .
        '" placeholder="' . label('history_search') . '" value="' . e($term) . '"></label>';
    field('starts', 'date', $from, false);
    field('ends', 'date', $to, false);
    foreach (['group_id' => 'g.name', 'teacher_id' => 'teacher.name', 'subject_id' => 'sub.name'] as $key => $column) {
        $selected = $_GET[$key] ?? '0';
        if (!is_string($selected) || !preg_match('/^\d{1,10}$/D', $selected)) {
            reject();
        }
        $options = query("SELECT DISTINCT a.$key,$column $join WHERE $scope ORDER BY $column", $params)
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        selectBox($key, [0 => t('all')] + $options, $selected, caption: $key === 'group_id' ? 'groups' : $key);
        if ((int) $selected > 0) {
            $where[] = "a.$key=?";
            $args[] = (int) $selected;
        }
    }
    echo '<div class="tools history-actions">';
    button('search');
    echo '<a class="history-clear" href="?p=attendance#lesson-history">' . label('clear') . '</a></div></form>' .
        '<div id="history-results" aria-live="polite">';
    if ($from !== '' && $to !== '' && $from > $to) {
        echo '<p>' . label('history_dates') . '</p></div></section>';
        return;
    }
    $source = $join . ' WHERE ' . implode(' AND ', $where);
    $total = (int) one("SELECT COUNT(*) $source", $args);
    echo '<p>' . sprintf(label('history_count'), $total) . '</p>';
    if (!$total) {
        echo '<p>' . label('history_empty') . '</p></div></section>';
        return;
    }
    $size = paginationSize();
    $offset = (pageNum() - 1) * $size;
    $rows = query('SELECT l.id,l.day,g.name group_name,sub.name subject_name,teacher.name teacher_name' .
        $source . ' ORDER BY l.day DESC,l.id DESC LIMIT ? OFFSET ?', [...$args, $size,$offset]);
    foreach ($rows as $r) {
        echo '<a class="listrow" href="' .
            e(url('attendance', ['lesson' => $r['id']])) .
            '">' .
            e(implode(' · ', array_slice($r, 1))) .
            ' →</a>';
    }
    pager($offset + $size < $total,$size);
    echo '</div></section>';
}
