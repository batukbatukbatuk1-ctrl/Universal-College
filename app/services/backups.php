<?php
function backupKey(): string
{
    $key = base64_decode(envv('APP_KEY'), true);
    if (!$key || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
        reject('backup_key');
    }
    return $key;
}
function writeBackupChunk($stream, string $bytes): void
{
    if (fwrite($stream, $bytes) !== strlen($bytes)) {
        throw new RuntimeException('Incomplete backup write');
    }
}
function createBackup(): string
{
    $key = backupKey();
    $dir = ROOT . '/storage/backups';
    if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
        throw new RuntimeException();
    }
    $name = date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.ucbak';
    $file = tempnam($dir, 'partial-');
    try {
        $cmd = [
            envv('MYSQLDUMP_PATH', 'mysqldump'),
            '--single-transaction',
            '--quick',
            '--no-tablespaces',
            '--skip-lock-tables',
            '--skip-add-locks',
            '--skip-triggers',
            '--no-create-info',
            '--complete-insert',
            '--hex-blob',
            '--host=' . envv('DB_HOST'),
            '--port=' . envv('DB_PORT', '3306'),
            '--user=' . envv('DB_USERNAME'),
            envv('DB_DATABASE'),
        ];
        $proc = proc_open(
            $cmd,
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'a'],
            ],
            $pipes,
            null,
            ['MYSQL_PWD' => envv('DB_PASSWORD')] + getenv(),
        );
        if (!is_resource($proc)) {
            reject('backup_failed');
        }
        fclose($pipes[0]);
        $out = fopen($file, 'wb');
        encryptDump($pipes[1], $out, $key);
        fclose($pipes[1]);
        fclose($out);
        if (proc_close($proc) !== 0) {
            reject('backup_failed');
        }
        if (!rename($file, $dir . '/' . $name)) {
            throw new RuntimeException();
        }
        return $name;
    } finally {
        if (is_file($file)) {
            unlink($file);
        }
    }
}

function encryptDump($input, $out, string $key): void
{
    [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
    writeBackupChunk($out, $header);
    while (!feof($input)) {
        $chunk = fread($input, 65536);
        if ($chunk === false) {
            throw new RuntimeException();
        }
        $cipher = sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk);
        writeBackupChunk($out, pack('N', strlen($cipher)) . $cipher);
    }
    $final = sodium_crypto_secretstream_xchacha20poly1305_push(
        $state,
        '',
        '',
        SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL,
    );
    writeBackupChunk($out, pack('N', strlen($final)) . $final);
}

function decryptDump($in, $out, string $key): void
{
    $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(fread($in, 24), $key);
    $final = false;
    while (!feof($in)) {
        $prefix = fread($in, 4);
        if ($prefix === '') {
            break;
        }
        if (strlen($prefix) !== 4 || $final) {
            reject('corrupt');
        }
        $n = unpack('N', $prefix)[1];
        if ($n < 17 || $n > 65553) {
            reject('corrupt');
        }
        $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, fread($in, $n));
        if (!$result) {
            reject('corrupt');
        }
        [$data, $tag] = $result;
        writeBackupChunk($out, $data);
        $final = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
    }
    if (!$final) {
        reject('truncated');
    }
}
