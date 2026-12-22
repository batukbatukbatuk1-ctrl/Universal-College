<?php
// Both CLI workers use the same pre-save lesson version and different requests.
require __DIR__ . '/../config/app.php';
if (PHP_SAPI !== 'cli' || envv('APP_ENV') !== 'test' || !str_ends_with(envv('DB_DATABASE'), '_test')) {
    exit(1);
}
require ROOT . '/app/middleware/session.php';
require ROOT . '/app/views/components/helpers.php';
require ROOT . '/app/services/attendance.php';
$user = query("SELECT * FROM users WHERE username='teacher1'")->fetch();
$_SESSION['uid'] = $user['id'];
$_POST = ['assignment_id' => '1', 'period_id' => '3', 'day' => today()];
$id = openLesson($user);
if (($argv[1] ?? '') === 'version') {
    echo lesson($id, $user)['version'];
    exit();
}
if ($argc !== 4) {
    exit(1);
}
$_POST = ['version' => $argv[1], 'lesson_id' => (string) $id, 'status' => [], 'reason' => 'Concurrent save test'];
while (microtime(true) < (float) $argv[2]) {
    usleep(10000);
}
try {
    saveLesson($user);
    echo "saved\n";
} catch (DomainException $e) {
    if ($e->getMessage() !== 'conflict') {
        throw $e;
    }
    echo "conflict\n";
}
