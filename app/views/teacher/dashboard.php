<?php
function renderTeacherDashboard(int $teacherId): void
{
    panel('assignments');
    listing(
        'SELECT g.name group_name,sub.name subject_name,sem.name semester_name' .
            ASSIGN_JOIN .
            'WHERE a.teacher_id=? AND a.active=1 AND g.active=1 ORDER BY g.name,sub.name',
        [$teacherId],
        ['group_name' => 'groups', 'subject_name' => 'subject_id', 'semester_name' => 'semester_id'],
    );
    echo linkTo('attendance', 'open_lesson') . '</section>';
}
