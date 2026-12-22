<?php
function authentication(string $action, ?array $u): void
{
    if ($action === 'register') {
        if ($u) {
            go('dashboard');
        }
        throttle('registration');
        loginLog(null, false, 'registration');
        registerTeacher();
        $_SESSION['flash'] = 'registration_pending';
        go('login');
    }
    if ($action === 'prefs') {
        $lang = post('lang') ?: $_SESSION['lang'] ?? 'mn';
        $theme = post('theme') ?: $_SESSION['theme'] ?? 'system';
        if (!in_array($lang, ['mn', 'en'], true) || !in_array($theme, ['light', 'dark', 'system'], true)) {
            reject();
        }
        $_SESSION['lang'] = $lang;
        $_SESSION['theme'] = $theme;
        if ($u) {
            query(
                'INSERT INTO user_preferences VALUES(?,?,?) ON DUPLICATE KEY UPDATE lang=VALUES(lang),theme=VALUES(theme)',
                [$u['id'], $lang, $theme],
            );
        }
        $back = preg_match('/^[a-z_]+$/D', post('back')) ? post('back') : ($u ? 'dashboard' : 'login');
        $params = array_intersect_key(
            $_GET,
            array_flip([
                'lesson',
                'edit',
                'page',
                'from',
                'to',
                'group_id',
                'subject_id',
                'teacher_id',
                'semester_id',
                'search',
                'status',
                'range',
                'bucket',
            ]),
        );
        if ($back === 'reset') {
            $params['token'] = $_GET['token'] ?? '';
        }
        go($back, $params);
    }
    if ($action === 'logout') {
        query('DELETE FROM active_sessions WHERE token=?', [hash('sha256', session_id())]);
        query('DELETE FROM remember_tokens WHERE token=?', [hash('sha256', $_COOKIE['remember'] ?? '')]);
        rememberCookie('', 1);
        $_SESSION = [];
        session_regenerate_id(true);
        go('login');
    }
    if ($action === 'login') {
        throttle();
        $id = post('identity');
        $acct = query('SELECT * FROM users WHERE username=? OR email=?', [$id, $id])->fetch();
        $ok =
            password_verify(
                post('password', 1024),
                $acct['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.',
            ) &&
            $acct &&
            $acct['active'];
        loginLog($acct['id'] ?? null, $ok);
        if (!$ok) {
            reject('bad_login');
        }
        authSession($acct);
        if (post('remember')) {
            remember($acct);
        }
        go('dashboard');
    }
    if ($action === 'forgot') {
        throttle();
        loginLog(null, false);
        $acct = query('SELECT * FROM users WHERE email=? AND active=1', [post('email')])->fetch();
        if ($acct) {
            $token = bin2hex(random_bytes(32));
            query('INSERT INTO password_reset_tokens VALUES(?,?,NOW()+INTERVAL 30 MINUTE)', [
                hash('sha256', $token),
                $acct['id'],
            ]);
            sendMail($acct, 'reset', base() . '/?p=reset&token=' . $token);
        }
        $_SESSION['flash'] = 'reset_sent';
        go('login');
    }
    if ($action === 'reset') {
        $password = post('password', 1024);
        if (mb_strlen($password) < (int) setting('password_length', '12') || strlen($password) > 72) {
            reject('password_policy');
        }
        transaction(function () use ($password) {
            $id = one('SELECT user_id FROM password_reset_tokens WHERE token=? AND expires>NOW() FOR UPDATE', [
                hash('sha256', post('token')),
            ]);
            if (!$id) {
                reject('expired');
            }
            query('UPDATE users SET password_hash=?,auth_version=auth_version+1 WHERE id=? AND active=1', [
                password_hash($password, PASSWORD_DEFAULT),
                $id,
            ]);
            query('DELETE FROM password_reset_tokens WHERE user_id=?', [$id]);
            notifyUsers('security', '', [$id]);
        });
        go('login');
    }
    if ($action === 'google') {
        if (
            $u &&
            !password_verify(
                post('password', 1024),
                (string) one('SELECT password_hash FROM users WHERE id=?', [$u['id']]),
            )
        ) {
            reject('bad_login');
        }
        $state = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));
        $_SESSION['oauth'] = [$state, $nonce, time(), $u['id'] ?? null];
        header('Location: ' . googleAuthUrl($state, $nonce));
        exit();
    }
}
function registerTeacher(): void
{
    $name = post('name', 150);
    $username = post('username', 80);
    $email = post('email', 190);
    $password = post('password', 1024);
    if (
        $name === '' ||
        !preg_match('/^[\w.-]{1,80}$/D', $username) ||
        !filter_var($email, FILTER_VALIDATE_EMAIL)
    ) {
        reject();
    }
    if (!validRegistrationPassword($password)) {
        reject('registration_password_policy');
    }
    if ($password !== post('password_confirmation', 1024)) {
        reject('passwords_differ');
    }
    transaction(function () use ($name, $username, $email, $password) {
        query(
            "INSERT INTO users(name,username,email,password_hash,role_id,active,registration_pending)
             VALUES(?,?,?,?,'teacher',0,1)",
            [$name, $username, $email, password_hash($password, PASSWORD_DEFAULT)],
        );
        query('INSERT INTO teachers(id) VALUES(?)', [(int) db()->lastInsertId()]);
    });
}
function validRegistrationPassword(string $password): bool
{
    return mb_strlen($password, 'UTF-8') >= 8 &&
        strlen($password) <= 72 &&
        !str_contains($password, "\0") &&
        preg_match('/\p{Lu}/u', $password) === 1 &&
        preg_match('/\p{Ll}/u', $password) === 1 &&
        preg_match('/\p{Nd}/u', $password) === 1 &&
        preg_match('/[\p{P}\p{S}]/u', $password) === 1;
}
function approvedGoogleAccount(string $email): array
{
    $acct = query(
        'SELECT u.* FROM users u JOIN approved_accounts a ON u.id=a.user_id WHERE u.email=? AND u.active=1',
        [$email],
    )->fetch();
    if (!$acct) {
        reject('denied');
    }
    return $acct;
}
function callback(?array $u): never
{
    $ctx = $_SESSION['oauth'] ?? null;
    unset($_SESSION['oauth']);
    if (!$ctx || !hash_equals($ctx[0], $_GET['state'] ?? '') || time() - $ctx[2] > 600) {
        reject('expired');
    }
    $p = exchangeGoogleCode($_GET['code'] ?? '', $ctx[1]);
    $acct = approvedGoogleAccount($p['email']);
    if ($ctx[3]) {
        if (!$u || $u['id'] != $ctx[3] || $u['id'] != $acct['id']) {
            reject('denied');
        }
        transaction(function () use ($p, $acct) {
            query('INSERT INTO google_accounts VALUES(?,?)', [$p['sub'], $acct['id']]);
            audit('google_link');
            notifyUsers('security', '', [$acct['id']]);
        });
        go('profile');
    }
    if (!one('SELECT 1 FROM google_accounts WHERE subject=? AND user_id=?', [$p['sub'], $acct['id']])) {
        reject('link_first');
    }
    authSession($acct);
    loginLog($acct['id'], true);
    go('dashboard');
}
