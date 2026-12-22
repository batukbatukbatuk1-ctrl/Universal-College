<?php
require __DIR__ . '/../config/app.php';
if (PHP_SAPI !== 'cli' || envv('APP_ENV') !== 'test' || !str_ends_with(envv('DB_DATABASE'), '_test')) {
    exit(1);
}
$password = envv('TEST_PASSWORD');
if (strlen($password) < 12) {
    exit("Set TEST_PASSWORD (12+ characters).\n");
}
$hash = password_hash($password, PASSWORD_DEFAULT);
query("UPDATE users SET password_hash=? WHERE username='teacher1'", [$hash]);
query(
    "INSERT INTO users(username,name,email,role_id,active,password_hash) VALUES ('webadmin','Demo Administrator','testadmin@example.invalid','admin',1,?) ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash)",
    [$hash],
);
if (isset($argv[1])) {
    $b = new PhpOffice\PhpSpreadsheet\Spreadsheet();
    $b->getActiveSheet()->fromArray([['Нэр'], ['Demo import ' . bin2hex(random_bytes(4))]]);

    (new PhpOffice\PhpSpreadsheet\Writer\Xlsx($b))->save($argv[1]);
}
