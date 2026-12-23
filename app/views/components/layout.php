<?php
function brand(bool $fallback = false, ?string $defaultLogo = null, string $subtitle = 'portal'): string
{
    $builtInLogo = 'assets/images/logo.svg';
    $logo = $fallback ? $builtInLogo : logoPath();
    $image = '<img src="' . e($logo === $builtInLogo ? ($defaultLogo ?? $logo) : $logo) . '" alt="">';
    if ($logo === $builtInLogo && $defaultLogo !== null) {
        $image = '<span class="sidebar-brand-logo">' . $image . '</span>';
    }
    return '<a class="brand" href="./">' . $image . '<span>' .
        e(
            !$fallback && envv('DB_DATABASE')
                ? setting('school', envv('APP_NAME', 'Universal College'))
                : 'Universal College',
        ) .
        '<small>' .
        label($subtitle) .
        '</small></span></a>';
}
function sidebarIcon(string $name): string
{
    $path = match ($name) {
        'general' => 'M3 10l9-7 9 7v10H3z M9 20v-6h6v6',
        'directory', 'teachers' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M16 4a4 4 0 0 1 0 8 M22 21v-2a4 4 0 0 0-3-4 M13 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0z',
        'insights', 'analytics' => 'M3 3v18h18 M8 16v-4 M13 16V6 M18 16V9',
        'communication', 'notifications' => 'M18 8a6 6 0 0 0-12 0c0 8-3 8-3 10h18c0-2-3-2-3-10 M10 21h4',
        'administration' => 'M12 22s7-3 7-9V5l-7-3-7 3v8c0 6 7 9 7 9z M9 12l2 2 4-4',
        'configuration', 'settings' => 'M4 6h16 M4 12h16 M4 18h16 M8 4v4 M15 10v4 M10 16v4',
        'dashboard' => 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
        'attendance' => 'M4 5h16v16H4z M4 9h16 M8 3v4 M16 3v4 M8 15l3 3 5-5',
        'students' => 'M2 9l10-5 10 5-10 5z M6 11v6c3 3 9 3 12 0v-6',
        'groups' => 'M3 21h18 M5 21V8l7-5 7 5v13 M10 21v-6h4v6',
        'subjects' => 'M12 6c-3-3-7-3-10-2v15c3-1 7-1 10 2 3-3 7-3 10-2V4c-3-1-7-1-10 2v15',
        'assignments' => 'M4 5h16v16H4z M9 5V3h6v2 M8 11h8 M8 16h8',
        'reports' => 'M5 3h10l4 4v14H5z M14 3v5h5 M8 12h8 M8 16h8',
        'requests' => 'M3 4h18v13H8l-5 4z M7 8h10 M7 12h6',
        'users', 'profile' => 'M4 21v-2a5 5 0 0 1 5-5h6a5 5 0 0 1 5 5v2 M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0z',
        'import' => 'M3 14v6h18v-6 M12 3v12 M8 11l4 4 4-4',
        'audit' => 'M3 12a9 9 0 1 1 2 6 M3 5v7h7 M12 7v6l3 2',
        'preferences' => 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z M3 12h18 M12 3c4 4 4 14 0 18-4-4-4-14 0-18z',
        'logout' => 'M11 4H4v16h7 M10 12h11 M17 8l4 4-4 4',
        'search' => 'M21 21l-5-5 M18 11a7 7 0 1 1-14 0 7 7 0 0 1 14 0',
        'check' => 'M5 12l4 4L19 6',
        'plus' => 'M12 5v14 M5 12h14',
        'minus' => 'M5 12h14',
        'filter' => 'M4 5h16l-6 7v5l-4 2v-7z',
        'send' => 'M3 3l18 9-18 9 4-9z M7 12h14',
        'edit' => 'M4 20h4L20 8l-4-4L4 16z M14 6l4 4',
        'view' => 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z M12 9a3 3 0 1 0 0 6 3 3 0 1 0 0-6',
        default => 'M4 6h16 M4 12h16 M4 18h16',
    };
    return '<svg class="sidebar-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" ' .
        'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $path . '"/></svg>';
}

function shellStart(string $p, array $u): void
{
    $report = allowed('report');
    $monitor = allowed('monitor');
    $manage = allowed('manage');
    $visible = [
        'dashboard' => $report,
        'attendance' => $u['role_id'] !== 'manager' || $monitor,
        'reports' => $report,
        'analytics' => $report,
        'requests' => $manage && $u['role_id'] === 'admin',
        'users' => $manage && $u['role_id'] === 'admin',
        'import' => $manage,
        'audit' => $monitor,
        'settings' => $manage,
    ];
    $groups = [
        'general' => ['dashboard', 'attendance'],
        'directory' => ['students', 'teachers', 'groups', 'subjects', 'assignments'],
        'insights' => ['reports', 'analytics'],
        'communication' => ['notifications', 'requests'],
        'administration' => ['users', 'import', 'audit'],
        'configuration' => ['profile', 'preferences', 'settings'],
    ];
    $selectedPage = in_array($p,['academic_years','semesters','lesson_periods','policies','logins','backups'],true) ? 'settings' : $p;
    echo '<div class="shell"><aside id="sidebar" data-sidebar-user="' . e($u['id']) . '">' .
        '<div class="sidebar-header">' .
        brand(defaultLogo: 'assets/images/universal-college-logo.jpg', subtitle: 'sidebar_subtitle') .
        '</div><nav class="sidebar-nav" aria-label="' . label('menu') . '">';
    foreach ($groups as $group => $links) {
        $links = array_filter($links, fn($link) => $visible[$link] ?? true);
        if (!$links) {
            continue;
        }
        $active = in_array($selectedPage, $links, true);
        $groupLabel = label('nav_' . $group);
        echo '<details data-menu-group="' . $group . '"' . ($active ? ' open data-active-group' : '') .
            '><summary title="' . $groupLabel . '">' . sidebarIcon($group) .
            '<span class="sidebar-label">' . $groupLabel . '</span><span class="sidebar-arrow" aria-hidden="true"></span>' .
            '</summary><div class="sidebar-links">';
        foreach ($links as $link) {
            $caption = label($link === 'settings' ? 'sidebar_system_settings' : $link);
            echo '<a href="' . e(url($link)) . '" title="' . $caption . '"' .
                ($selectedPage === $link ? ' aria-current="' . ($p === $link ? 'page' : 'location') . '"' : '') . '>' . sidebarIcon($link) .
                '<span class="sidebar-label">' . $caption . '</span></a>';
        }
        echo '</div></details>';
    }
    echo '</nav><footer class="sidebar-footer"><div class="sidebar-user">' .
        '<span class="sidebar-avatar" aria-hidden="true">' . sidebarIcon('profile') . '</span>' .
        '<div class="sidebar-label"><strong>' . e($u['name']) . '</strong><small>' . label($u['role_id']) .
        '</small></div></div>';
    form('logout');
    echo '<button type="submit" class="sidebar-logout" title="' . label('logout') . '">' . sidebarIcon('logout') .
        '<span class="sidebar-label">' . label('logout') . '</span></button></form></footer></aside>' .
        '<main class="work' . ($p === 'dashboard' ? ' dashboard' : '') . '">' .
        '<header class="top"><button type="button" data-menu aria-controls="sidebar" aria-expanded="false">' .
        sidebarIcon('menu') . '<span>' .
        label('menu') .
        '</span></button><span>' .
        e($u['name']) .
        ' · ' .
        label($u['role_id']) .
        '</span></header><div class="content"><div class="tools heading"><div><small>Universal College</small><h1>' .
        label($p) .
        '</h1></div>';
    echo '</div>';
    $count = one('SELECT COUNT(*) FROM notification_recipients WHERE user_id=? AND is_read=0', [$u['id']]);
    if ($count) {
        echo '<p>' . linkTo('notifications', 'notifications') . ' (' . e($count) . ')</p>';
    }
}
