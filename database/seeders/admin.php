<?php
require __DIR__ . '/../../config/app.php';
if (PHP_SAPI !== 'cli') {
    exit(1);
}
[$script, $email, $username] = $argv + [1 => '', 2 => ''];
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[\w.-]{1,80}$/D', $username)) {
    exit("Usage: php database/seeders/admin.php email username\n");
}
$password = bin2hex(random_bytes(16));
query("INSERT INTO users(email,username,name,password_hash,role_id,active) VALUES(?,?,?,?,'admin',1)", [
    $email,
    $username,
    $username,
    password_hash($password, PASSWORD_DEFAULT),
]);
echo "Initial password (store privately): $password\n";
