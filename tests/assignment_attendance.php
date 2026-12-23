<?php
require __DIR__ . '/../config/app.php';
if (PHP_SAPI !== 'cli' || envv('APP_ENV') !== 'test' || !str_ends_with(envv('DB_DATABASE'), '_test')) {
    exit(1);
}
require ROOT . '/app/middleware/session.php';
require ROOT . '/app/views/components/helpers.php';
require ROOT . '/app/views/components/layout.php';
require ROOT . '/app/models/catalog.php';
require ROOT . '/app/services/attendance.php';
require ROOT . '/app/services/reports.php';
$words = require ROOT . '/lang/mn.php';
if (($argv[1] ?? '') === 'quick') {
    require ROOT . '/app/controllers/auth.php';
    require ROOT . '/routes/web.php';
    $row = query('SELECT r.id,l.id lesson_id,l.version,a.teacher_id
        FROM attendance r JOIN lessons l ON l.id=r.lesson_id JOIN teacher_assignments a ON a.id=l.assignment_id
        WHERE l.is_sample=1 AND a.active=1 AND l.finalized=0 ORDER BY r.id LIMIT 1')->fetch();
    $user = ['id'=>(int)$row['teacher_id'],'role_id'=>'teacher'];
    $_SESSION['uid'] = $user['id'];
    $_POST = ['csrf'=>$_SESSION['csrf'], 'lesson_id'=>(string)$row['lesson_id'], 'version'=>(string)$row['version'],
        'attendance_id'=>(string)$row['id'],'chosen_status'=>'sick','row_comment'=>'Quick status test'];
    dispatchPost('quick_attendance', $user);
}
function verifyAssignment(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
    echo "PASS $message\n";
}
$row = query('SELECT l.id lesson_id,l.version,l.assignment_id,a.teacher_id,a.group_id,a.subject_id,a.semester_id
    FROM lessons l JOIN teacher_assignments a ON a.id=l.assignment_id WHERE l.is_sample=1 LIMIT 1')->fetch();
$user = ['id' => $row['teacher_id'], 'role_id' => 'teacher'];
$_SESSION['uid'] = $user['id'];
$record = query('SELECT id,status,comment FROM attendance WHERE lesson_id=? LIMIT 1', [$row['lesson_id']])->fetch();
$_POST = ['lesson_id'=>(string)$row['lesson_id'],'version'=>(string)$row['version'],
    'status'=>[$record['id']=>'late'],'comment'=>[$record['id']=>'test']];
saveLesson($user);
verifyAssignment(one('SELECT status FROM attendance WHERE id=?', [$record['id']]) === 'late', 'attendance saved');
verifyAssignment((bool) one('SELECT 1 FROM attendance_history WHERE attendance_id=? AND new_status=?', [$record['id'],'late']) ||
    $record['status'] === 'late', 'attendance audit');
$_GET = ['lesson'=>$row['lesson_id']];
ob_start();
attendancePage($user);
$markup = ob_get_clean();
verifyAssignment(str_contains($markup, 'data-quick-attendance') && str_contains($markup, 'attendance-legend'), 'one click roster rendered');
verifyAssignment(str_contains($markup, 'value="late"') && str_contains($markup, 'status-sick'), 'status marks rendered');
$wrong = ['id'=>(int) one('SELECT id FROM teachers WHERE id<>? LIMIT 1', [$user['id']]), 'role_id'=>'teacher'];
try {
    lesson((int)$row['lesson_id'], $wrong);
    verifyAssignment(false, 'wrong teacher accepted');
} catch (DomainException $e) {
    verifyAssignment($e->getMessage()==='denied', 'wrong teacher denied');
}
$user = ['id'=>0,'role_id'=>'admin'];
unset($_SESSION['uid']);
$_GET = ['teacher_id'=>$row['teacher_id']];
ob_start();
catalogPage('assignments', $user);
$markup = ob_get_clean();
verifyAssignment(str_contains($markup, 'assignment_id=') && str_contains($markup, 'group_id='), 'assignment roster links');
$count = one('SELECT COUNT(*) FROM lessons WHERE assignment_id=?', [$row['assignment_id']]);
$new = transaction(fn() => saveEntity('assignments', (int)$row['assignment_id'], [
    'teacher_id'=>(string)$wrong['id'],'group_id'=>(string)$row['group_id'],
    'subject_id'=>(string)$row['subject_id'],'semester_id'=>(string)$row['semester_id']]));
verifyAssignment($new !== (int)$row['assignment_id'] && !one('SELECT active FROM teacher_assignments WHERE id=?', [$row['assignment_id']]), 'historical assignment replaced safely');
verifyAssignment(one('SELECT COUNT(*) FROM lessons WHERE assignment_id=?', [$row['assignment_id']]) == $count, 'historical lessons retained');
verifyAssignment(one('SELECT COUNT(*) FROM timetable WHERE assignment_id=?', [$new]) ==
    one('SELECT COUNT(*) FROM timetable WHERE assignment_id=?', [$row['assignment_id']]), 'replacement timetable retained');
transaction(fn() => archiveAssignment($new));
verifyAssignment(!one('SELECT active FROM teacher_assignments WHERE id=?', [$new]), 'archive assignment');
$user = ['id'=>$row['teacher_id'],'role_id'=>'teacher'];
$_POST['version'] = (string)one('SELECT version FROM lessons WHERE id=?', [$row['lesson_id']]);
try {
    saveLesson($user);
    verifyAssignment(false, 'archived write accepted');
} catch (DomainException $e) {
    verifyAssignment($e->getMessage()==='denied','archived teacher write denied');
}
$user = ['id'=>0,'role_id'=>'admin'];
$_GET = ['p'=>'dashboard','semester_id'=>$row['semester_id']];
ob_start();
reportPage('dashboard',$user);
$markup = ob_get_clean();
verifyAssignment(str_contains($markup, 'data-dashboard-periods') && str_contains($markup, label('group_attendance')) &&
    substr_count($markup, 'class="card-details"')===10, 'daily weekly monthly term and group dashboard');
