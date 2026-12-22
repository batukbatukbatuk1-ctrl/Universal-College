<?php
declare(strict_types=1);
require __DIR__ . '/../config/app.php';
if (PHP_SAPI !== 'cli' || envv('APP_ENV') !== 'test' || !str_ends_with(envv('DB_DATABASE'), '_test')) {
    exit("Requires APP_ENV=test and disposable *_test database.\n");
}
require ROOT . '/app/middleware/session.php';
require ROOT . '/app/views/components/helpers.php';
require ROOT . '/app/views/components/layout.php';
require ROOT . '/app/models/catalog.php';
require ROOT . '/app/services/appearance.php';
require ROOT . '/app/services/attendance.php';
require ROOT . '/app/services/reports.php';
require ROOT . '/app/services/imports.php';
require ROOT . '/app/controllers/system.php';
require ROOT . '/config/mail.php';
require ROOT . '/app/controllers/auth.php';
require ROOT . '/app/services/delivery.php';
function test(bool $ok, string $name): void
{
    if (!$ok) {
        throw new RuntimeException($name);
    }
    echo "PASS $name\n";
}
function refuses(callable $fn, string $reason): bool
{
    try {
        $fn();
    } catch (DomainException $e) {
        return $e->getMessage() === $reason;
    }
    return false;
}
$user = query('SELECT * FROM users WHERE username=?', ['teacher1'])->fetch();
if (!$user) {
    exit("Load tests/fixtures.sql first.\n");
}
$_SESSION['uid'] = $user['id'];
test(allowed('record') && !allowed('manage'), 'Teacher role');
test(
    refuses(fn() => lesson((int) one('SELECT id FROM lessons WHERE assignment_id=2 LIMIT 1'), $user), 'denied'),
    'Other teacher lesson denied',
);
$_POST = ['assignment_id' => '1', 'period_id' => '2', 'day' => today()];
$id = openLesson($user);
test(openLesson($user) === $id, 'Opening lesson twice preserves unique register');
$row = query('SELECT * FROM attendance WHERE lesson_id=? LIMIT 1', [$id])->fetch();
$v = (int) lesson($id, $user)['version'];
$status = $row['status'] === 'present' ? 'late' : 'present';
$_POST = [
    'lesson_id' => (string) $id,
    'version' => (string) $v,
    'status' => [$row['id'] => $status],
    'comment' => [$row['id'] => 'Demo'],
    'reason' => 'Fixture update',
    'finalize' => '1',
];
saveLesson($user);
test(refuses(fn() => saveLesson($user), 'conflict'), 'Stale teacher save rejected');
$_POST['version'] = (string) ($v + 1);
$_POST['reason'] = '';
test(refuses(fn() => saveLesson($user), 'reason_required'), 'Finalized updates need reason');
test(
    (bool) one('SELECT id FROM attendance_history WHERE attendance_id=? AND new_status=?', [$row['id'], $status]),
    'Audit history written',
);
try {
    query('UPDATE attendance_history SET reason=reason WHERE attendance_id=?', [$row['id']]);
    test(false, 'Immutable history');
} catch (PDOException $e) {
    test($e->getCode() === '45000', 'Immutable history');
}
$count = one('SELECT COUNT(*) FROM students');
test(
    (int) $count === 10000 &&
        (int) one('SELECT COUNT(*) FROM teachers') === 100 &&
        (int) one('SELECT COUNT(*) FROM `groups` WHERE name LIKE \'Demo Group %\'') === 1000,
    'Scale fixture',
);
$start = hrtime(true);
$counts = stats(['role_id' => 'manager']);
test(array_sum($counts) >= 10000, 'School-wide aggregation');
echo 'Aggregation ' . round((hrtime(true) - $start) / 1e6, 1) . " ms\n";
test(array_sum(stats($user)) < array_sum($counts), 'Report uses teacher scope');
$words = require ROOT . '/lang/mn.php';
ob_start();
reportPage('dashboard', $user);
$out = ob_get_clean();
test(str_contains($out, 'data-chart'), 'Teacher dashboard rendered');
$unique = bin2hex(random_bytes(4));
db()->beginTransaction();
try {
    $group = saveEntity('groups', 0, ['name' => $unique, 'active' => 1]);
    $tid = saveEntity('teachers', 0, [
        'name' => 'Demo',
        'email' => $unique . '@example.invalid',
        'username' => $unique,
        'active' => 1,
        'google_ok' => 1,
    ]);
    $sid = saveEntity('students', 0, ['name' => 'Demo', 'code' => $unique, 'group_id' => $group, 'active' => 1]);
    test(
        (bool) one('SELECT 1 FROM enrollments WHERE student_id=? AND group_id=?', [$sid, $group]),
        'Student registration and enrollment',
    );
    test((bool) one('SELECT 1 FROM approved_accounts WHERE user_id=?', [$tid]), 'Teacher approval');
    test(approvedGoogleAccount($unique . '@example.invalid')['id'] == $tid, 'Approved Google account lookup');
    query('UPDATE users SET active=0 WHERE id=?', [$tid]);
    test(
        refuses(fn() => approvedGoogleAccount($unique . '@example.invalid'), 'denied'),
        'Deactivated Google account blocked',
    );
    test(
        refuses(fn() => approvedGoogleAccount('unknown@example.invalid'), 'denied'),
        'Unknown Google account blocked',
    );
    notifyUsers('reminder', '', [$tid]);
    test(
        (bool) one('SELECT 1 FROM notification_recipients WHERE user_id=? AND is_read=0', [$tid]),
        'Internal delivery',
    );
    test(
        !sendMail(['id' => $tid, 'email' => $unique . '@example.invalid'], 'reminder') &&
            (bool) one('SELECT 1 FROM email_logs WHERE user_id=? AND sent=0', [$tid]),
        'Unconfigured mail delivery logged',
    );
    $capture = new class extends PHPMailer\PHPMailer\PHPMailer {
        public function postSend()
        {
            return true;
        }
    };
    $_ENV['MAIL_FROM_ADDRESS'] = 'school@example.invalid';
    test(
        sendMail(['id' => $tid, 'email' => $unique . '@example.invalid'], 'reminder', null, $capture) &&
            str_contains($capture->Body, base()) &&
            !str_contains($capture->Body, 'Demo Student'),
        'Bilingual private email template and successful delivery log',
    );
} finally {
    db()->rollBack();
}
$book = new PhpOffice\PhpSpreadsheet\Spreadsheet();
$book->getActiveSheet()->setCellValueExplicit('A1', '=1+1', PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
$tmp = tempnam(sys_get_temp_dir(), 'sheet');
(new PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($tmp);
$loaded = PhpOffice\PhpSpreadsheet\IOFactory::load($tmp);
test(!$loaded->getActiveSheet()->getCell('A1')->isFormula(), 'XLSX string round trip');
unlink($tmp);
$pdf = new Dompdf\Dompdf();
$pdf->loadHtml('<meta charset="UTF-8"><p style="font-family:DejaVu Sans">Ирц бүртгэл</p>');
$pdf->render();
test(str_starts_with($pdf->output(), '%PDF-'), 'Cyrillic PDF generation');
