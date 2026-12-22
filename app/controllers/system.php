<?php
const SETTINGS = [
    'school' => 'Universal College',
    'contact_email' => '',
    'phone' => '',
    'address' => '',
    'timeout' => '30',
    'attempts' => '8',
    'password_length' => '12',
    'google' => 'off',
    'allow_edits' => 'on',
    'email_notices' => 'off',
    'default_lang' => 'mn',
    'default_theme' => 'system',
    'primary' => '#2563EB',
    'clock' => '24',
    'date_format' => 'local',
    'reminders' => 'on',
    'internal_notices' => 'on',
    'timezone' => 'Asia/Ulaanbaatar',
    'current_semester' => '0',
];
const SITE_COLORS = [
    'primary' => '#2563eb',
    'secondary' => '#7c3aed',
    'background' => '#eaf1fa',
    'card' => '#ffffff',
    'text' => '#17283b',
];

function validSiteColor(string $value): bool
{
    return preg_match('/^#[0-9a-f]{6}$/iD', $value) === 1;
}

function siteColors(?int $userId = null): array
{
    $saved = $userId === null ? [] : query(
        'SELECT id,value FROM settings WHERE id LIKE ?',
        ["user-color:$userId:%"],
    )->fetchAll(PDO::FETCH_KEY_PAIR);
    $colors = SITE_COLORS;
    foreach ($colors as $key => $default) {
        $value = $saved["user-color:$userId:$key"] ?? setting($key, $default);
        if (validSiteColor($value)) {
            $colors[$key] = $value;
        }
    }
    return $colors;
}

function settingsPage(): void
{
    permit('manage');
    panel('settings');
    echo '<p>' . label('settings_help') . '</p>';
    form('settings', 'class="formgrid" enctype="multipart/form-data"');
    field('logo', 'file', '', false);
    foreach (SETTINGS as $k => $default) {
        $v = setting($k, $default);
        if (in_array($k, ['google', 'allow_edits', 'email_notices', 'reminders', 'internal_notices'])) {
            selectBox($k, ['on' => 'yes', 'off' => 'no'], $v, true);
        } elseif ($k === 'current_semester') {
            selectBox($k, [0 => t('all')] + query(LOOKUPS['semester_id'])->fetchAll(PDO::FETCH_KEY_PAIR), $v);
        } elseif ($k === 'clock') {
            selectBox($k, ['24' => '24', '12' => '12'], $v);
        } elseif ($k === 'date_format') {
            selectBox($k, choices(['local', 'iso', 'day_first']), $v, true);
        } elseif ($k === 'default_lang') {
            selectBox($k, ['mn' => 'Монгол', 'en' => 'English'], $v);
        } elseif ($k === 'default_theme') {
            selectBox($k, choices(['system', 'light', 'dark']), $v, true);
        } else {
            field(
                $k,
                match ($k) {
                    'attempts', 'timeout', 'password_length' => 'number',
                    'contact_email' => 'email',
                    'primary' => 'color',
                    default => 'text',
                },
                $v,
                false,
            );
        }
    }
    button('save');
    echo '</form></section>';
    panel('academic');
    foreach (
        ['academic_years', 'semesters', 'lesson_periods', 'assignments', 'users', 'policies', 'logins', 'backups']
        as $k
    ) {
        echo '<p>' . linkTo($k, $k) . '</p>';
    }
    echo '</section>';
}
function settingsSave(): void
{
    permit('manage');
    transaction(function () {
        foreach (SETTINGS as $k => $default) {
            $v = post($k, 512);
            $ok = match ($k) {
                'clock' => in_array($v, ['12', '24'], true),
                'date_format' => in_array($v, ['local', 'iso', 'day_first'], true),
                'school' => $v !== '',
                'contact_email' => !$v || filter_var($v, FILTER_VALIDATE_EMAIL),
                'attempts' => ctype_digit($v) && $v >= 1 && $v <= 30,
                'timeout' => ctype_digit($v) && $v >= 1 && $v <= 480,
                'password_length' => ctype_digit($v) && $v >= 12 && $v <= 72,
                'current_semester' => $v === '0' || one('SELECT id FROM semesters WHERE id=?', [$v]),
                'timezone' => in_array($v, DateTimeZone::listIdentifiers(), true),
                'google', 'allow_edits', 'email_notices', 'internal_notices', 'reminders' => in_array(
                    $v,
                    ['on', 'off'],
                    true,
                ),
                'default_lang' => in_array($v, ['mn', 'en'], true),
                'default_theme' => in_array($v, ['system', 'light', 'dark'], true),
                'primary' => validSiteColor($v),
                default => true,
            };
            if (!$ok) {
                reject();
            }
            query('INSERT INTO settings VALUES(?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [$k, $v]);
        }
        saveLogo();
        audit('settings');
    });
}
function saveSiteColors(int $userId): void
{
    $colors = [];
    foreach (SITE_COLORS as $key => $default) {
        $value = post($key, 7);
        if (!validSiteColor($value)) {
            reject();
        }
        $colors[$key] = strtolower($value);
    }
    transaction(function () use ($userId, $colors) {
        foreach ($colors as $key => $value) {
            query('INSERT INTO settings VALUES(?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [
                "user-color:$userId:$key", $value,
            ]);
        }
    });
}
function notifyUsers(string $kind, string $message, array $ids): void
{
    enqueueNotice($kind, $ids);
    if (setting('internal_notices', 'on') !== 'on' && !in_array($kind, ['security', 'approval'])) {
        return;
    }
    query('INSERT INTO notifications(kind,message) VALUES(?,?)', [$kind, $message]);
    $n = (int) db()->lastInsertId();
    foreach ($ids as $id) {
        query('INSERT INTO notification_recipients(notification_id,user_id) VALUES(?,?)', [$n, $id]);
    }
}
function notificationPage(array $u): void
{
    if (allowed('monitor')) {
        panel('send');
        form('announce', 'class="tools"');
        selectBox('kind', choices(['announcement', 'reminder', 'incomplete']), 'announcement', true);
        selectBox(
            'recipient',
            [0 => t('all')] +
                query("SELECT id,name FROM users WHERE active=1 AND role_id='teacher' ORDER BY name")->fetchAll(
                    PDO::FETCH_KEY_PAIR,
                ),
        );
        field('message');
        button('send');
        echo '</form></section>';
    }
    panel('notifications');
    form('read_all');
    button('read_all');
    echo '</form>';
    listing(
        'SELECT n.kind,n.message,n.created_at,r.is_read FROM notifications n JOIN notification_recipients r ON n.id=r.notification_id WHERE r.user_id=? ORDER BY n.id DESC',
        [$u['id']],
        ['kind' => 'kind', 'message' => 'message', 'created_at' => 'created_at', 'is_read' => 'is_read'],
    );
    echo '</section>';
}
function announce(): void
{
    permit('monitor');
    $kind = post('kind');
    $msg = post('message', 1000);
    if (!in_array($kind, ['announcement', 'reminder', 'incomplete']) || $msg === '') {
        reject();
    }
    $id = (int) post('recipient');
    $users = query('SELECT id,email FROM users WHERE active=1 AND (?=0 OR id=?)', [$id, $id])->fetchAll();
    transaction(fn() => notifyUsers($kind, $msg, array_column($users, 'id')));
}
