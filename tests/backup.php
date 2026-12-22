<?php
require __DIR__ . '/../app/services/backups.php';
function reject(string $key): never
{
    throw new RuntimeException($key);
}
function fixtureStream(string $data = '')
{
    $s = fopen('php://temp', 'w+b');
    fwrite($s, $data);
    rewind($s);
    return $s;
}
$key = random_bytes(32);
$input = str_repeat("INSERT INTO fixture VALUES ('Ирц');\n", 1800);
$encrypted = fixtureStream();
encryptDump(fixtureStream($input), $encrypted, $key);
rewind($encrypted);
$bytes = stream_get_contents($encrypted);
$restored = fixtureStream();
decryptDump(fixtureStream($bytes), $restored, $key);
rewind($restored);
if (stream_get_contents($restored) !== $input) {
    throw new RuntimeException('Restore differs');
}
try {
    decryptDump(fixtureStream(substr($bytes, 0, -21)), fixtureStream(), $key);
} catch (RuntimeException $e) {
    if ($e->getMessage() === 'truncated') {
        echo "PASS encrypted backup, restore and truncation detection\n";
        exit();
    }
    throw $e;
}
throw new RuntimeException('Truncated backup accepted');
