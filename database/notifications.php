<?php
require __DIR__ . '/../config/app.php';
require ROOT . '/config/mail.php';
require ROOT . '/app/services/delivery.php';
require ROOT . '/app/controllers/system.php';
if (PHP_SAPI !== 'cli') {
    exit(1);
}
reminderJob();
deliverQueue();
