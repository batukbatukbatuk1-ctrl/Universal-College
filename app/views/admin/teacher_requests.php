<?php
(function () {
    panel('teacher_requests');
    $size = paginationSize('request_size');
    $offset = (pageNum('request_page') - 1) * $size;
    $filters = "registration_pending=1 AND role_id='teacher' AND active=0";
    $args = [];
    $term = is_string($_GET['request_search'] ?? null) ? mb_substr(trim($_GET['request_search']),0,180) : '';
    if ($term !== '') {
        $pattern = '%' . strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']) . '%';
        $filters .= " AND (name LIKE ? ESCAPE '!' OR username LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!')";
        $args = [$pattern,$pattern,$pattern];
    }
    $sort = $_GET['request_sort'] ?? 'id';
    $sort = is_string($sort) && in_array($sort,['id','name','username','email'],true) ? $sort : 'id';
    $dir = ($_GET['request_dir'] ?? '') === 'asc' ? 'ASC' : 'DESC';
    echo '<form method="get" class="tools table-filter">';
    hidden('p',$_GET['p'] ?? 'requests');
    foreach (queryParameters(['request_search','request_page']) as $key=>$value) {
        hidden($key,$value);
    }
    field('request_search','search',$term,false);
    button('search');
    echo '</form>';
    $pending = query(
        "SELECT id,name,username,email FROM users WHERE $filters ORDER BY $sort $dir,id DESC LIMIT ? OFFSET ?",
        [...$args,$size+1,$offset],
    )->fetchAll();
    if (!$pending) {
        echo '<p>' . label('no_teacher_requests') . '</p>';
    } else {
        echo '<div class="scroll"><table><thead><tr>';
        foreach (['name', 'username', 'email', 'review_request'] as $column) {
            echo '<th scope="col">' . ($column === 'review_request' ? label($column) : tableSort($column,$column,'request_sort','request_dir','request_page')) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach (array_slice($pending, 0, $size) as $request) {
            echo '<tr><td><strong>' . e($request['name']) . '</strong></td><td>' . e($request['username']) . '</td><td><small>' .
                e($request['email']) . '</small></td><td>' .
                linkTo('users', 'review_request', ['edit' => $request['id']]) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    pager(count($pending) > $size,$size,'request_page','request_size');
    echo '</section>';
})();
