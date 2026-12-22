<?php
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/../config/app.php';
$steps = [
    "columns WHERE table_name='subjects' AND column_name='subject_code'",
    "tables WHERE table_name='timetable'",
    "columns WHERE table_name='lessons' AND column_name='is_sample'",
    "columns WHERE table_name='attendance' AND column_name='is_sample'",
    "tables WHERE table_name='sample_records'",
];
$sql = file_get_contents(__DIR__ . '/migrations/006_timetable.sql');
foreach (explode(';', $sql) as $index => $statement) {
    if (trim($statement) !== '' && !one("SELECT 1 FROM information_schema.{$steps[$index]} AND table_schema=DATABASE()")) {
        db()->exec($statement);
    }
}
echo "006_timetable ready\n";
