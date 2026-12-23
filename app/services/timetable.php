<?php
const WEEKDAYS = [1 => 'monday', 'tuesday', 'wednesday', 'thursday', 'friday'];

function schoolDays(string $last): array
{
    $days = [];
    for ($date = new DateTimeImmutable($last); count($days) < 5; $date = $date->modify('-1 day')) {
        if ($date->format('N') <= 5) {
            $days[] = $date->format('Y-m-d');
        }
    }
    return array_reverse($days);
}

// Call inside a transaction. Serialize competing changes for either teacher or group.
function addSlot(int $assignment, int $weekday, int $period, string $start, string $end): int
{
    $timePattern = '/^(?:[01]\d|2[0-3]):[0-5]\d$/D';
    if (!isset(WEEKDAYS[$weekday]) || !preg_match($timePattern, $start) ||
        !preg_match($timePattern, $end) || $end <= $start || $period < 1) {
        reject();
    }
    $row = query('SELECT a.teacher_id,a.group_id,sem.starts,sem.ends' . ASSIGN_JOIN .
        'WHERE a.id=? AND a.active=1 FOR UPDATE', [$assignment])->fetch();
    if (!$row) {
        reject();
    }
    $clash = query('SELECT a.teacher_id FROM timetable t JOIN teacher_assignments a ON a.id=t.assignment_id
        JOIN semesters sem ON sem.id=a.semester_id
        WHERE a.active=1 AND (a.teacher_id=? OR a.group_id=?) AND sem.starts<=? AND sem.ends>=?
        AND t.weekday_no=? AND (t.period_id=? OR (t.start_time<? AND t.end_time>?))
        ORDER BY (a.teacher_id=?) DESC LIMIT 1 FOR UPDATE',
        [$row['teacher_id'], $row['group_id'], $row['ends'], $row['starts'], $weekday,
            $period, $end, $start, $row['teacher_id']])->fetch();
    if ($clash) {
        reject($clash['teacher_id'] == $row['teacher_id'] ? 'teacher_overlap' : 'group_overlap');
    }
    query('INSERT INTO timetable(assignment_id,weekday_no,period_id,start_time,end_time) VALUES(?,?,?,?,?)',
        [$assignment, $weekday, $period, $start, $end]);
    return (int) db()->lastInsertId();
}

function timetablePanel(array $user): void
{
    [$scope, $args] = scopeSQL($user);
    if (isset($_GET['teacher_id'])) {
        $scope .= ' AND a.teacher_id=?';
        $args[] = (int) $_GET['teacher_id'];
    }
    echo '<details class="panel" open><summary>' . label('timetable') . '</summary>';
    if (allowed('manage')) {
        echo '<details><summary>' . label('add') . '</summary>';
        form('add_slot', 'class="formgrid"');
        $options = query("SELECT a.id,CONCAT(g.name,' · ',sub.name,' · ',teacher.name,' · ',sem.name)" .
            ASSIGN_JOIN . "WHERE a.active=1 AND g.active=1 AND teacher.active=1 AND $scope ORDER BY g.name,sub.name", $args);
        selectBox('assignment_id', $options->fetchAll(PDO::FETCH_KEY_PAIR));
        selectBox('weekday_no', WEEKDAYS, 1, true);
        selectBox('period_id', query(LOOKUPS['period_id'])->fetchAll(PDO::FETCH_KEY_PAIR));
        field('start_time', 'time', '08:00');
        field('end_time', 'time', '08:40');
        button('save');
        echo '</form></details>';
    }
    $slots = query('SELECT g.name group_id,sub.name subject_id,teacher.name teacher_id,sem.name semester_id,
        t.weekday_no,lp.name period_id,LEFT(t.start_time,5) start_time,LEFT(t.end_time,5) end_time' .
        ASSIGN_JOIN . ' JOIN timetable t ON t.assignment_id=a.id JOIN lesson_periods lp ON lp.id=t.period_id ' .
        "WHERE a.active=1 AND $scope ORDER BY t.weekday_no,t.start_time,g.name", $args);
    $fields = ['group_id','subject_id','teacher_id','weekday_no','period_id','start_time','end_time','semester_id'];
    echo '<div class="scroll"><table><thead><tr>';
    foreach ($fields as $key) {
        echo '<th>' . label($key) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($slots as $row) {
        echo '<tr>';
        foreach ($fields as $key) {
            echo '<td>' . ($key === 'weekday_no' ? label(WEEKDAYS[$row[$key]]) : e($row[$key])) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div></details>';
}
