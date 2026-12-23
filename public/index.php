<?php
declare(strict_types=1);
require __DIR__ . '/../config/app.php';
foreach (
    [
        'app/middleware/session',
        'app/views/components/helpers',
        'app/services/appearance',
        'config/google',
        'config/mail',
        'app/controllers/auth',
        'app/models/catalog',
        'app/services/attendance',
        'app/services/reports',
        'app/services/imports',
        'app/services/backups',
        'app/controllers/system',
        'app/services/policies',
        'app/services/delivery',
        'app/views/auth/public',
        'app/views/components/layout',
        'routes/web',
    ]
    as $file
) {
    require ROOT . '/' . $file . '.php';
}
$p = is_string($_GET['p'] ?? 'home') ? $_GET['p'] ?? 'home' : 'missing';
$words = require ROOT .
    '/lang/' .
    (($_SESSION['lang'] ?? envv('APP_LOCALE', 'mn')) === 'en' ? 'en' : 'mn') .
    '.php';
try {
    resumeSession();
    $user = currentUser();
    if (!$user && envv('DB_DATABASE') && !isset($_SESSION['lang'])) {
        $_SESSION['lang'] = setting('default_lang', envv('APP_LOCALE', 'mn'));
        $_SESSION['theme'] = setting('default_theme', 'system');
        $words = require ROOT . '/lang/' . ($_SESSION['lang'] === 'en' ? 'en' : 'mn') . '.php';
    }
    configureRequest();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        dispatchPost(post('action'), $user);
    }
    if ($p === 'callback') {
        callback($user);
    }
    if (!$user && !in_array($p, ['home', 'login', 'forgot', 'reset', 'register', 'preferences'], true)) {
        go('login');
    }
    if ($user && ($p === 'dashboard' && !allowed('report'))) {
        go('profile');
    }
    if ($user && in_array($p, ['home', 'login', 'register'], true)) {
        go('dashboard');
    }
    if (in_array($p, ['pdf', 'xlsx'])) {
        permit('report');
        exportReport($p, $user);
    }
    if ($p === 'teachers_export') {
        permit('manage');
        exportTeachers($user);
    }
    if ($p === 'template') {
        permit('manage');
        $entity = $_GET['entity'] ?? '';
        if (!isset(IMPORTS[$entity])) {
            reject();
        }
        sheetDownload($entity, array_map('t', IMPORTS[$entity]), []);
    }
    $colorStyle = '';
    if (envv('DB_DATABASE')) {
        foreach (siteColors(isset($user['id']) ? (int) $user['id'] : null) as $key => $value) {
            $colorStyle .= "--site-$key:$value;";
        }
    }
    ob_start();
    if (!$user) {
        publicPage($p);
    } else {
        shellStart($p, $user);
        privatePage($p, $user);
        echo '</div></main></div>';
    }
    $body = ob_get_clean();
} catch (Throwable $err) {
    if (ob_get_level()) {
        ob_end_clean();
    }
    $key = $err instanceof DomainException && array_key_exists($err->getMessage(), $words) ? $err->getMessage() : 'failed';
    if ($err instanceof PDOException && $err->getCode() === '23000') {
        $key = 'duplicate';
    }
    if ($key === 'failed') {
        error_log(
            'Attendance error ' .
                get_class($err) .
                ' at ' .
                basename($err->getFile()) .
                ' line ' .
                $err->getLine(),
        );
    }
    http_response_code(
        match ($key) {
            'denied' => 403,
            'conflict', 'duplicate' => 409,
            'failed' => 500,
            'missing' => 404,
            default => 422,
        },
    );
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'quick_attendance') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['message' => t($key)], JSON_UNESCAPED_UNICODE);
        exit();
    }
    $back = in_array($p, ['callback', 'reset']) ? 'login' : $p;
    $body =
        '<main class="authcard error-state" role="alert">' .
        brand(true) .
        '<h1>' .
        label($key) .
        '</h1>' .
        linkTo($back, 'back', isset($_GET['lesson']) ? ['lesson' => (int) $_GET['lesson']] : []) .
        '</main>';
}
$lang = ($_SESSION['lang'] ?? envv('APP_LOCALE', 'mn')) === 'en' ? 'en' : 'mn';
?><!doctype html><html lang="<?= e($lang) ?>" data-confirm-title="<?= label('confirm_action') ?>" data-confirm-button="<?= label('confirm_button') ?>" data-cancel="<?= label('cancel') ?>" data-select-search="<?= label('select_search') ?>" data-loading="<?= label('loading') ?>" data-sort-label="<?= label('sort') ?>" data-apply-label="<?= label('apply') ?>" data-validation-required="<?= label('validation_required') ?>" data-validation-email="<?= label('validation_email') ?>" data-validation-invalid="<?= label('invalid') ?>" style="<?= e($colorStyle ?? '') ?>" data-theme="<?= e(
    $_SESSION['theme'] ?? 'system',
) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= label(
    'app_title',
) ?> · Universal College</title><meta name="description" content="<?= label(
     'intro',
 ) ?>"><meta property="og:title" content="Universal College · <?= label(
    'app_title',
) ?>"><meta property="og:description" content="<?= label(
    'intro',
) ?>"><meta property="og:type" content="website"><link rel="icon" type="image/jpeg" href="assets/images/universal-college-logo.jpg"><link rel="stylesheet" href="assets/bootstrap.min.css"><link rel="stylesheet" href="assets/css/app.css"><script src="assets/chart.umd.min.js" defer></script><script defer src="assets/js/app.js"></script></head><body><?php
if ($flash = $_SESSION['flash'] ?? null) {
    unset($_SESSION['flash']);
    echo '<div role="status" class="toastmsg">' . label($flash) . '</div>';
}
echo $body;
?></body></html>
