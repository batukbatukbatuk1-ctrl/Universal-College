<?php
require __DIR__ . '/../config/app.php';
require ROOT . '/app/services/backups.php';
function reject(string $s): never
{
    throw new RuntimeException($s);
}
if (PHP_SAPI !== 'cli' || $argc !== 3) {
    exit("php database/recover.php backup.ucbak new-private-output.sql\n");
}
$in = fopen($argv[1], 'rb');
umask(0077);
$out = fopen($argv[2], 'xb');
if (!$out) {
    exit(1);
}
try {
    decryptDump($in, $out, backupKey());
    fclose($out);
} catch (Throwable $err) {
    fclose($out);
    unlink($argv[2]);
    throw $err;
}
