<?php
function renderManagerDashboard(string $where, array $args): void
{
    panel('incomplete');
    listing(
        'SELECT teacher.name teacher_name,g.name group_name,l.day,COUNT(*) total' .
            REPORT_JOIN .
            "WHERE $where AND r.status='unrecorded' GROUP BY l.id,teacher.name,g.name,l.day ORDER BY l.day DESC",
        $args,
        ['teacher_name' => 'teacher_id', 'group_name' => 'groups', 'day' => 'day', 'total' => 'unrecorded'],
    );
    echo linkTo('notifications', 'reminder') . '</section>';
}
