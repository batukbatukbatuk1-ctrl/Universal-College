<?php
require __DIR__ . '/../config/app.php';
if (PHP_SAPI !== 'cli') {
    exit(1);
}
if (one('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')) {
    fwrite(STDERR, "Installation requires an empty database.\n");
    exit(1);
}
foreach (glob(__DIR__ . '/migrations/*.sql') as $migration) {
    foreach (explode(';', file_get_contents($migration)) as $statement) {
        if (trim($statement) !== '') {
            db()->exec($statement);
        }
    }
}
if (envv('APP_ENV') === 'test') {
    echo "Installed test schema.\n";
    exit();
}
$url = htmlspecialchars(base() . '/', ENT_XML1);
file_put_contents(
    ROOT . '/public/sitemap.xml',
    '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>' .
        $url .
        '</loc></url></urlset>',
);
echo "Installed.\n";
