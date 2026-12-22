<?php
require __DIR__ . '/teacher_requests.php';

panel('administration');
echo '<div class="tools">';
foreach (['users', 'groups', 'students', 'assignments', 'import', 'settings'] as $item) {
    echo linkTo($item, $item);
}
echo '</div></section>';
