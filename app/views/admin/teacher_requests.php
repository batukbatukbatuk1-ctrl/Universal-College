<?php
panel('teacher_requests');
$offset = (pageNum() - 1) * 40;
$pending = query(
    "SELECT id,name,username,email FROM users
     WHERE registration_pending=1 AND role_id='teacher' AND active=0
     ORDER BY id DESC LIMIT 41 OFFSET $offset",
)->fetchAll();
if (!$pending) {
    echo '<p>' . label('no_teacher_requests') . '</p>';
} else {
    echo '<div class="scroll"><table><thead><tr>';
    foreach (['name', 'username', 'email', 'review_request'] as $column) {
        echo '<th scope="col">' . label($column) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach (array_slice($pending, 0, 40) as $request) {
        echo '<tr><td>' . e($request['name']) . '</td><td>' . e($request['username']) . '</td><td>' .
            e($request['email']) . '</td><td>' .
            linkTo('users', 'review_request', ['edit' => $request['id']]) . '</td></tr>';
    }
    echo '</tbody></table></div>';
}
pager(count($pending) > 40);
echo '</section>';
