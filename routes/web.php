<?php
function dispatchPost(string $action, ?array $user): never
{
    if (!hash_equals($_SESSION['csrf'], post('csrf'))) {
        reject('expired');
    }
    authentication($action, $user);
    if (!$user) {
        go('login');
    }
    $page = match ($action) {
        'add_slot' => (function () {
            permit('manage');
            transaction(fn() => addSlot((int) post('assignment_id'), (int) post('weekday_no'),
                (int) post('period_id'), post('start_time'), post('end_time')));
            return 'assignments';
        })(),
        'entity' => (function () {
            permit('manage');
            $p = post('entity');
            $id = transaction(fn() => saveEntity($p, (int) post('id'), $_POST));
            if (in_array($p, ['users', 'teachers']) && post('active') === '1') {
                transaction(fn() => notifyUsers('approval', '', [$id]));
            }
            return $p;
        })(),
        'open' => go('attendance', ['lesson' => openLesson($user)]),
        'quick_attendance' => quickAttendance($user),
        'archive_assignment' => (function () {
            permit('manage');
            transaction(fn() => archiveAssignment((int) post('id')));
            return 'assignments';
        })(),
        'set_active' => (function () {
            $entity = post('entity');
            $active = post('active');
            if (!in_array($active,['0','1'],true)) {
                reject();
            }
            transaction(fn() => setCatalogActive($entity,(int)post('id'),$active === '1'));
            return $entity;
        })(),
        'save_lesson' => (function () use ($user) {
            saveLesson($user);
            $_SESSION['flash'] = 'saved';
            go('attendance', ['lesson' => (int) post('lesson_id')] +
                array_intersect_key(queryParameters(),array_flip(['search','status','page','per_page','sort','dir'])));
        })(),
        'preview' => (function () {
            permit('manage');
            importPreview();
            return 'import';
        })(),
        'confirm_import' => (function () {
            permit('manage');
            confirmImport();
            return 'import';
        })(),
        'policies' => (function () {
            savePolicies();
            return 'policies';
        })(),
        'settings' => (function () {
            settingsSave();
            return 'settings';
        })(),
        'site_colors' => (function () use ($user) {
            saveSiteColors((int) $user['id']);
            return 'preferences';
        })(),
        'announce' => (function () {
            announce();
            return 'notifications';
        })(),
        'read_all' => (function () use ($user) {
            query('UPDATE notification_recipients SET is_read=1 WHERE user_id=?', [$user['id']]);
            return 'notifications';
        })(),
        'backup' => (function () {
            permit('manage');
            createBackup();
            audit('backup');
            return 'backups';
        })(),
        'revoke' => (function () use ($user) {
            query('UPDATE users SET auth_version=auth_version+1 WHERE id=?', [$user['id']]);
            $_SESSION['ver']++;
            audit('revoke_sessions');
            return 'profile';
        })(),
        'profile' => (function () use ($user) {
            $name = post('name', 150);
            if (!$name) {
                reject();
            }
            query('UPDATE users SET name=? WHERE id=?', [$name, $user['id']]);
            return 'profile';
        })(),
        default => reject(),
    };
    $_SESSION['flash'] = 'saved';
    go($page, in_array($action,['entity','set_active','archive_assignment','add_slot'],true) &&
        ($_GET['p'] ?? '') === $page ? queryParameters(['edit','add','details']) : []);
}
function privatePage(string $p, array $u): void
{
    if (isset(CATALOG[$p])) {
        catalogPage($p, $u);
        return;
    }
    switch ($p) {
        case 'dashboard':
        case 'reports':
        case 'analytics':
            permit('report');
            reportPage($p, $u);
            break;
        case 'attendance':
            if ($u['role_id'] === 'manager') {
                permit('monitor');
            }
            attendancePage($u);
            break;
        case 'import':
            importPage();
            break;
        case 'audit':
            permit('monitor');
            panel('audit');
            listing(
                'SELECT h.*,u.name FROM attendance_history h JOIN users u ON u.id=h.user_id ORDER BY h.id DESC',
                [],
                [
                    'attendance_id' => 'record',
                    'name' => 'users',
                    'old_status' => 'old_status',
                    'new_status' => 'new_status',
                    'reason' => 'reason',
                    'created_at' => 'created_at',
                ],
            );
            echo '</section>';
            break;
        case 'logins':
            permit('manage');
            panel('logins');
            listing(
                'SELECT h.created_at,u.name,h.success FROM login_history h LEFT JOIN users u ON u.id=h.user_id ORDER BY h.id DESC',
                [],
                ['created_at' => 'created_at', 'name' => 'users', 'success' => 'success'],
            );
            echo '</section>';
            break;
        case 'policies':
            policyPage();
            break;
        case 'settings':
            settingsPage();
            break;
        case 'requests':
            if ($u['role_id'] !== 'admin') {
                reject('denied');
            }
            permit('manage');
            require ROOT . '/app/views/admin/teacher_requests.php';
            break;
        case 'preferences':
            panel('preferences');
            prefs('preferences');
            echo '</section>';
            panel('site_colors');
            echo '<p>' . label('site_colors_help') . '</p>';
            form('site_colors', 'class="formgrid"');
            foreach (siteColors((int) $u['id']) as $key => $value) {
                field($key, 'color', $value);
            }
            button('save');
            echo '</form></section>';
            break;
        case 'backups':
            permit('manage');
            panel('backups');
            form('backup');
            button('backup');
            echo '</form>';
            foreach (array_reverse(glob(ROOT . '/storage/backups/*.ucbak') ?: []) as $f) {
                echo '<p>' . e(basename($f)) . '</p>';
            }
            echo '</section>';
            break;
        case 'notifications':
            notificationPage($u);
            break;
        case 'profile':
            sessionList($u);
            panel('profile');
            form('profile', 'class="tools"');
            field('name', 'text', $u['name']);
            button('save');
            echo '</form>';
            form('revoke');
            button('revoke');
            echo '</form></section>';
            if (setting('google') === 'on' && one('SELECT 1 FROM approved_accounts WHERE user_id=?', [$u['id']])) {
                panel('link_google');
                if (one('SELECT 1 FROM google_accounts WHERE user_id=?', [$u['id']])) {
                    echo label('linked');
                } else {
                    form('google');
                    field('password', 'password');
                    button('link_google');
                    echo '</form>';
                }
                echo '</section>';
            }
            break;
        default:
            reject('missing');
    }
}
