<?php
require __DIR__ . '/../config/app.php';
if (PHP_SAPI !== 'cli' || !in_array(envv('APP_ENV'), ['local', 'test'], true)) {
    exit(1);
}
require ROOT . '/app/middleware/session.php';
require ROOT . '/app/views/components/helpers.php';
require ROOT . '/app/views/components/layout.php';
require ROOT . '/app/models/catalog.php';
require ROOT . '/app/services/attendance.php';
require ROOT . '/app/services/reports.php';
$words = require ROOT . '/lang/mn.php';

function verifySchedule(bool $ok, string $check): void
{
    if (!$ok) {
        throw new RuntimeException($check);
    }
    echo "PASS $check\n";
}

$days = schoolDays(today());
verifySchedule(schoolDays('2026-12-20') === ['2026-12-14','2026-12-15','2026-12-16','2026-12-17','2026-12-18'],
    'weekend excluded');
$semester = one("SELECT record_id FROM sample_records WHERE kind='semester'");
verifySchedule((bool) $semester, 'seed semester');
$slots = ' FROM timetable t JOIN teacher_assignments a ON a.id=t.assignment_id WHERE a.semester_id=?';
verifySchedule(one('SELECT COUNT(*)' . $slots, [$semester]) == 50 &&
    one('SELECT COUNT(DISTINCT a.teacher_id)' . $slots, [$semester]) == 19 &&
    one('SELECT COUNT(DISTINCT a.subject_id)' . $slots, [$semester]) == 19 &&
    one('SELECT COUNT(DISTINCT a.group_id)' . $slots, [$semester]) == 2, '50 slots, 19 teachers and subjects, 2 groups');
verifySchedule(!one("SELECT 1 FROM timetable t JOIN teacher_assignments a ON a.id=t.assignment_id
    JOIN timetable b ON t.id<b.id AND t.weekday_no=b.weekday_no
    JOIN teacher_assignments x ON x.id=b.assignment_id
    WHERE a.semester_id=? AND x.semester_id=a.semester_id
    AND (a.teacher_id=x.teacher_id OR a.group_id=x.group_id)
    AND (t.period_id=b.period_id OR (t.start_time<b.end_time AND b.start_time<t.end_time))", [$semester]),
    'no group or teacher clashes');
$row = query('SELECT t.*,a.teacher_id' . $slots . ' ORDER BY t.id LIMIT 1', [$semester])->fetch();
$other = one('SELECT id FROM teacher_assignments WHERE semester_id=? AND teacher_id=? AND id<>?',
    [$semester,$row['teacher_id'],$row['assignment_id']]);
db()->beginTransaction();
try {
    addSlot($other, $row['weekday_no'], $row['period_id'], '08:05', '08:45');
    verifySchedule(false, 'collision was accepted');
} catch (DomainException $e) {
    verifySchedule($e->getMessage() === 'teacher_overlap', 'teacher warning');
} finally {
    db()->rollBack();
}
$base = ' FROM attendance r JOIN lessons l ON l.id=r.lesson_id JOIN teacher_assignments a ON a.id=l.assignment_id
    JOIN enrollments en ON en.student_id=r.student_id AND en.group_id=a.group_id
    JOIN timetable t ON t.assignment_id=a.id AND t.weekday_no=WEEKDAY(l.day)+1 AND t.period_id=l.period_id
    WHERE l.is_sample=1 AND r.is_sample=1 AND a.semester_id=? AND l.day BETWEEN ? AND ?';
$args = [$semester,$days[0],$days[4]];
verifySchedule(one('SELECT COUNT(*)' . $base, $args) == 1000 &&
    one('SELECT COUNT(DISTINCT l.day,r.student_id,l.period_id)' . $base, $args) == 1000 &&
    one('SELECT COUNT(DISTINCT r.status)' . $base, $args) == 5, '1000 unique scheduled attendance records');
$user = ['role_id'=>'admin','id'=>0];
$_GET = ['semester_id'=>$semester];
ob_start();
reportPage('dashboard', $user);
$html = ob_get_clean();
preg_match('/data-kind="line" data-chart="([^"]+)"/', $html, $matches);
$chart = json_decode(html_entity_decode($matches[1]), true);
$expected = query("SELECT l.day,SUM(r.status IN ('present','late'))" . $base . ' GROUP BY l.day ORDER BY l.day', $args)
    ->fetchAll(PDO::FETCH_KEY_PAIR);
verifySchedule(array_keys($chart) === $days && $chart == $expected, 'five daily chart values');
preg_match_all('/<article>.*?<strong>([^<]+)<\/strong>/s', $html, $cards);
$expectedCards = [40,19,2,19];
foreach (['present','absent','late'] as $status) {
    $expectedCards[] = one('SELECT COUNT(DISTINCT r.student_id)' . $base . ' AND r.status=?', [...$args,$status]);
}
$den = one("SELECT COUNT(*)" . $base . " AND r.status IN ('present','late','absent')", $args);
$expectedCards[] = round(100*array_sum($expected)/$den, 1) . '%';
foreach (['sick','excused'] as $status) {
    $expectedCards[] = one('SELECT COUNT(DISTINCT r.student_id)' . $base . ' AND r.status=?', [...$args,$status]);
}
verifySchedule($cards[1] == $expectedCards, 'ten dashboard metrics');
preg_match_all('/class="card-details" href="([^"]+)"/', $html, $links);
$destinations = ['students', 'teachers', 'groups', 'subjects', 'reports', 'reports', 'reports', 'analytics', 'reports', 'reports'];
verifySchedule(count($links[1]) === count($destinations), 'ten dashboard links');
foreach ($links[1] as $index => $href) {
    parse_str(parse_url(html_entity_decode($href), PHP_URL_QUERY), $params);
    $expected = ['p' => $destinations[$index], 'dashboard' => 1] + dashboardParams();
    if ($destinations[$index] === 'reports') {
        $expected['status'] = [4=>'present',5=>'absent',6=>'late',8=>'sick',9=>'excused'][$index];
    }
    verifySchedule($params == $expected, 'dashboard link and filters ' . ($index + 1));
}
echo json_encode($cards[1]), PHP_EOL;
$teacher = ['role_id'=>'teacher','id'=>$row['teacher_id']];
$otherLesson = one('SELECT l.id FROM lessons l JOIN teacher_assignments a ON a.id=l.assignment_id
    WHERE a.semester_id=? AND a.teacher_id<>? LIMIT 1', [$semester,$teacher['id']]);
try {
    lesson((int) $otherLesson, $teacher, true);
    verifySchedule(false, 'cross-teacher access allowed');
} catch (DomainException $e) {
    verifySchedule($e->getMessage() === 'denied', 'other teacher lesson blocked');
}
$_GET['group_id'] = one('SELECT group_id FROM teacher_assignments WHERE id=?', [$row['assignment_id']]);
$_GET['subject_id'] = one('SELECT subject_id FROM teacher_assignments WHERE id=?', [$row['assignment_id']]);
$_GET['range'] = 'custom';
$_GET['from'] = $_GET['to'] = one('SELECT MAX(day) FROM lessons WHERE assignment_id=?', [$row['assignment_id']]);
verifySchedule(array_sum(stats($teacher)) === 20, 'group, subject and day filters');
$_GET['teacher_id'] = one('SELECT teacher_id FROM teacher_assignments WHERE semester_id=? AND teacher_id<>?',
    [$semester,$teacher['id']]);
verifySchedule(array_sum(stats($teacher)) === 0, 'teacher filter cannot expand scope');
echo json_encode(query('SELECT r.status,COUNT(*)' . $base . ' GROUP BY r.status', $args)->fetchAll(PDO::FETCH_KEY_PAIR)), PHP_EOL;
