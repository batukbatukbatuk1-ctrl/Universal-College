<?php
function isHttpsRequest(): bool
{
    return in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true);
}

if (prod() && !isHttpsRequest()) {
    http_response_code(403);
    exit();
}
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params([
    'path' => '/',
    'secure' => isHttpsRequest(),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header(
    "Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'; base-uri 'none'",
);
if (prod()) {
    header('Strict-Transport-Security: max-age=31536000');
}
if (isset($_GET['p'])) {
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
}
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
function go(string $page, array $params = []): never
{
    header('Location: ?' . http_build_query(['p' => $page] + $params), true, 303);
    exit();
}
function reject(string $key = 'invalid'): never
{
    throw new DomainException($key);
}
function currentUser(): ?array
{
    if (empty($_SESSION['uid'])) {
        return null;
    }
    $user = query('SELECT id,name,username,email,role_id,auth_version FROM users WHERE id=? AND active=1', [
        $_SESSION['uid'],
    ])->fetch();
    if (
        !$user ||
        $user['auth_version'] != $_SESSION['ver'] ||
        time() - ($_SESSION['seen'] ?? 0) > 60 * (int) setting('timeout', '30')
    ) {
        $_SESSION = [];
        session_regenerate_id(true);
        go('login');
    }
    $_SESSION['seen'] = time();
    activeSession();
    return $user;
}
function allowed(string $perm): bool
{
    global $user;
    return $user &&
        (bool) one('SELECT 1 FROM role_permissions WHERE role_id=? AND permission_id=?', [
            $user['role_id'],
            $perm,
        ]);
}
function permit(string $perm): void
{
    if (!allowed($perm)) {
        reject('denied');
    }
}
function csrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}
function post(string $k, int $max = 180): string
{
    $v = $_POST[$k] ?? '';
    if (!is_string($v) || mb_strlen($v) > $max) {
        reject();
    }
    return in_array($k, ['password', 'new_password', 'password_confirmation'], true) ? $v : trim($v);
}
function authSession(array $u): void
{
    $prefs = query('SELECT lang,theme FROM user_preferences WHERE user_id=?', [$u['id']])->fetch();
    session_regenerate_id(true);
    $_SESSION = [
        'uid' => $u['id'],
        'ver' => $u['auth_version'],
        'seen' => time(),
        'csrf' => bin2hex(random_bytes(32)),
        'lang' => $prefs['lang'] ?? ($_SESSION['lang'] ?? 'mn'),
        'theme' => $prefs['theme'] ?? ($_SESSION['theme'] ?? 'system'),
    ];
}
function rateKey(string $purpose = ''): string
{
    return hash('sha256', $purpose . ($_SERVER['REMOTE_ADDR'] ?? 'cli'));
}
function loginLog(?int $id, bool $ok, string $purpose = ''): void
{
    query('INSERT INTO login_history(user_id,rate_key,success) VALUES(?,?,?)', [
        $id,
        rateKey($purpose),
        (int) $ok,
    ]);
}
function throttle(string $purpose = ''): void
{
    if (
        one(
            'SELECT COUNT(*) FROM login_history WHERE rate_key=? AND success=0 AND created_at>NOW()-INTERVAL 15 MINUTE',
            [rateKey($purpose)],
        ) >= (int) setting('attempts', '8')
    ) {
        reject('throttled');
    }
}
function rememberCookie(string $v, int $until): void
{
    setcookie('remember', $v, [
        'expires' => $until,
        'path' => '/',
        'secure' => isHttpsRequest(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}
function remember(array $u): void
{
    $v = bin2hex(random_bytes(32));
    query('INSERT INTO remember_tokens VALUES(?,?,?,NOW()+INTERVAL 30 DAY)', [
        hash('sha256', $v),
        $u['id'],
        $u['auth_version'],
    ]);
    rememberCookie($v, time() + 2592000);
}
function resumeSession(): void
{
    if (isset($_SESSION['uid']) || empty($_COOKIE['remember'])) {
        return;
    }
    transaction(function () {
        $hash = hash('sha256', $_COOKIE['remember']);
        $u = query(
            'SELECT u.* FROM remember_tokens r JOIN users u ON u.id=r.user_id WHERE r.token=? AND r.expires>NOW() AND u.active=1 AND r.version=u.auth_version FOR UPDATE',
            [$hash],
        )->fetch();
        query('DELETE FROM remember_tokens WHERE token=?', [$hash]);
        if ($u) {
            authSession($u);
            remember($u);
        } else {
            rememberCookie('', 1);
        }
    });
}
