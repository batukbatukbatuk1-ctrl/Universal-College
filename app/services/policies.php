<?php
function policyPage(): void
{
    permit('manage');
    panel('policies');
    echo '<p>' . label('policy_help') . '</p>';
    form('policies', 'class="formgrid"');
    foreach (['teacher' => ['record', 'report'], 'manager' => ['monitor', 'report']] as $role => $permissions) {
        foreach ($permissions as $perm) {
            $k = $role . '_' . $perm;
            $selected = (int) (bool) one('SELECT 1 FROM role_permissions WHERE role_id=? AND permission_id=?', [
                $role,
                $perm,
            ]);
            selectBox($k, [1 => 'yes', 0 => 'no'], $selected, true);
        }
    }
    foreach (STATUSES as $status) {
        foreach (['mn', 'en'] as $lang) {
            $k = $lang . '_' . $status;
            $v = setting($k);
            echo '<label>' .
                e(strtoupper($lang) . ' · ' . t($status)) .
                '<input name="' .
                e($k) .
                '" maxlength="45" value="' .
                e($v) .
                '" placeholder="' .
                label($status) .
                '"></label>';
        }
    }
    button('save');
    echo '</form></section>';
}
function savePolicies(): void
{
    permit('manage');
    transaction(function () {
        foreach (['teacher' => ['record', 'report'], 'manager' => ['monitor', 'report']] as $role => $perms) {
            foreach ($perms as $perm) {
                if (post($role . '_' . $perm) === '1') {
                    query('INSERT IGNORE INTO role_permissions VALUES(?,?)', [$role, $perm]);
                } else {
                    query('DELETE FROM role_permissions WHERE role_id=? AND permission_id=?', [$role, $perm]);
                }
            }
        }
        foreach (STATUSES as $s) {
            foreach (['mn', 'en'] as $l) {
                $k = $l . '_' . $s;
                query('INSERT INTO settings VALUES(?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [
                    $k,
                    post($k, 45),
                ]);
            }
        }
        audit('policies');
    });
}
function configureRequest(): void
{
    global $words;
    if (!envv('DB_DATABASE')) {
        return;
    }
    $tz = setting('timezone', envv('APP_TIMEZONE', 'Asia/Ulaanbaatar'));
    date_default_timezone_set($tz);
    query('SET time_zone=?', [date('P')]);
    foreach (STATUSES as $s) {
        $label = setting(($_SESSION['lang'] ?? envv('APP_LOCALE', 'mn')) . '_' . $s);
        if ($label !== '') {
            $words[$s] = $label;
        }
    }
}
