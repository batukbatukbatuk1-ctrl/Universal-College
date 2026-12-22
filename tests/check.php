<?php
declare(strict_types=1);
require __DIR__ . '/../app/views/components/helpers.php';
require __DIR__ . '/../app/services/attendance.php';
require __DIR__ . '/../app/services/reports.php';
require __DIR__ . '/../app/views/auth/public.php';
require __DIR__ . '/../app/views/components/layout.php';
require __DIR__ . '/../app/controllers/auth.php';
function logoPath(): string
{
    return 'assets/images/logo.svg';
}
function csrf(): string
{
    return '<input type="hidden" name="csrf" value="test">';
}
function envv(string $k): string
{
    return '';
}
function check(bool $result, string $name): void
{
    if (!$result) {
        throw new RuntimeException($name);
    }
    echo "PASS $name\n";
}
$mn = require __DIR__ . '/../lang/mn.php';
$en = require __DIR__ . '/../lang/en.php';
check(array_keys($mn) === array_keys($en), 'Matching translation keys');
foreach (['mn' => $mn, 'en' => $en] as $lang => $words) {
    $_SESSION = ['lang' => $lang, 'theme' => 'dark'];
    ob_start();
    publicPage('login');
    $html = ob_get_clean();
    check(
        str_contains($html, $words['identity']) &&
            str_contains($html, '?p=register') &&
            str_contains($html, '?p=preferences') &&
            !str_contains($html, 'name="theme"'),
        "$lang login links",
    );
    ob_start();
    publicPage('register');
    $registration = ob_get_clean();
    check(
        str_contains($registration, 'name="password_confirmation"') &&
            str_contains($registration, $words['registration_help']),
        "$lang registration form",
    );
    ob_start();
    publicPage('preferences');
    $html = ob_get_clean();
    check(
        str_contains($html, 'value="' . $lang . '" selected') && str_contains($html, 'value="dark" selected'),
        "$lang separate language and theme settings",
    );
}
check(validDay('2028-02-29') && !validDay('2026-02-29'), 'Calendar date validation');
check(pct(array_combine(STATUSES, [8, 1, 1, 6, 4, 5])) === '90%', 'Attendance percentage denominator');
check(pct(array_fill_keys(STATUSES, 0)) === '—', 'Empty attendance');
check(scopeSQL(['role_id' => 'teacher', 'id' => 7]) === ['a.teacher_id=?', [7]], 'Teacher report restriction');
check(e('<script>') === '&lt;script&gt;', 'HTML escaping');
check(count(STATUSES) === 6, 'Six distinct statuses');
check(validRegistrationPassword('Abcde12!'), 'Eight-character registration password');
check(validRegistrationPassword('НууцҮг1!'), 'Mongolian registration password');
foreach (['Abc12!?', 'abcde12!', 'ABCDE12!', 'Abcdefg!', 'Abcdef12', 'Abcde12 ', "Abcd1!\0e", 'A1!' . str_repeat('ө', 35)] as $invalid) {
    check(!validRegistrationPassword($invalid), 'Reject registration password outside the requirements');
}
