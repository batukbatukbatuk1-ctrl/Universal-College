<?php
function sendMail(
    array $u,
    string $kind,
    ?string $url = null,
    ?PHPMailer\PHPMailer\PHPMailer $transport = null,
): bool {
    $ok = false;
    try {
        if (!$transport && !envv('MAIL_HOST')) {
            throw new RuntimeException();
        }
        $lang = one('SELECT lang FROM user_preferences WHERE user_id=?', [$u['id']]) ?: 'mn';
        $words = require ROOT . '/lang/' . ($lang === 'en' ? 'en' : 'mn') . '.php';
        $m = $transport ?? new PHPMailer\PHPMailer\PHPMailer(true);
        $m->isSMTP();
        $m->Host = envv('MAIL_HOST');
        $m->Port = (int) envv('MAIL_PORT', '587');
        $m->SMTPAuth = true;
        $m->Username = envv('MAIL_USERNAME');
        $m->Password = envv('MAIL_PASSWORD');
        $m->SMTPSecure = $m->Port === 465 ? 'ssl' : 'tls';
        $m->Timeout = 8;
        $m->CharSet = 'UTF-8';
        $m->setFrom(envv('MAIL_FROM_ADDRESS'), envv('MAIL_FROM_NAME'));
        $m->addAddress($u['email']);
        $m->Subject = envv('APP_NAME', 'Universal College') . ' · ' . $words[$kind];
        $m->Body = $words['private_notice'] . "\n" . ($url ?? base());
        $ok = $m->send();
    } catch (Throwable $e) {
        error_log('Attendance mail delivery failed');
    }
    query('INSERT INTO email_logs(user_id,kind,sent) VALUES(?,?,?)', [$u['id'], $kind, (int) $ok]);
    return $ok;
}
