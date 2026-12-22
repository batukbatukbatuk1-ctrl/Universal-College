<?php
function logoPath(): string
{
    $fallback = 'assets/images/logo.svg';
    if (!envv('DB_DATABASE')) {
        return $fallback;
    }
    $v = setting('logo', $fallback);
    return preg_match('~^assets/images/school-[a-f0-9]{32}\.png$~D', $v) && is_file(ROOT . '/public/' . $v)
        ? $v
        : $fallback;
}
function saveLogo(): void
{
    $file = $_FILES['logo'] ?? null;
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 1048576 || !is_uploaded_file($file['tmp_name'])) {
        reject();
    }
    $info = getimagesize($file['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG]) || max($info[0], $info[1]) > 2048) {
        reject();
    }
    $img = imagecreatefromstring(file_get_contents($file['tmp_name']));
    if (!$img) {
        reject();
    }
    $dst = 'assets/images/school-' . bin2hex(random_bytes(16)) . '.png';
    if (!imagepng($img, ROOT . '/public/' . $dst)) {
        throw new RuntimeException();
    }
    query("INSERT INTO settings VALUES('logo',?) ON DUPLICATE KEY UPDATE value=VALUES(value)", [$dst]);
}
function displayDate(string $date): string
{
    $ts = strtotime($date);
    if ($ts === false) {
        return $date;
    }
    $style = setting('date_format', 'local');
    return date(
        match ($style) {
            'iso' => 'Y-m-d',
            'day_first' => 'd/m/Y',
            default => ($_SESSION['lang'] ?? 'mn') === 'mn' ? 'Y оны m сарын d' : 'M j, Y',
        },
        $ts,
    );
}
function displayTime(string $v): string
{
    return displayDate(substr($v, 0, 10)) .
        ' ' .
        date(setting('clock', '24') === '12' ? 'g:i A' : 'H:i', strtotime($v));
}
function activeSession(): void
{
    query(
        'INSERT INTO active_sessions(token,user_id,version,seen) VALUES(?,?,?,NOW()) ON DUPLICATE KEY UPDATE version=VALUES(version),seen=NOW()',
        [hash('sha256', session_id()), $_SESSION['uid'], $_SESSION['ver']],
    );
}
function sessionList(array $u): void
{
    $where = $u['role_id'] === 'admin' ? '1=1' : 'u.id=?';
    $args = $u['role_id'] === 'admin' ? [] : [$u['id']];
    panel('sessions');
    listing(
        "SELECT u.name,s.seen FROM active_sessions s JOIN users u ON u.id=s.user_id WHERE $where AND u.active=1 AND u.auth_version=s.version AND s.seen>TIMESTAMPADD(MINUTE,-?,NOW()) ORDER BY s.seen DESC",
        [...$args, (int) setting('timeout', '30')],
        ['name' => 'name', 'seen' => 'created_at'],
    );
    echo '</section>';
}
