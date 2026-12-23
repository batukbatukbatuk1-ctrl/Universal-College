<?php
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/../config/app.php';
if (!one("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE()
    AND table_name='teacher_assignments' AND column_name='active'")) {
    db()->exec(file_get_contents(__DIR__ . '/migrations/007_assignment_active.sql'));
}
echo "007_assignment_active ready\n";
