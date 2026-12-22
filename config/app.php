<?php
declare(strict_types=1);
const ROOT = __DIR__ . '/..';
require ROOT . '/vendor/autoload.php';
Dotenv\Dotenv::createImmutable(ROOT)->safeLoad();
function envv(string $key, string $fallback = ''): string
{
    return $_ENV[$key] ?? getenv($key) ?: $fallback;
}
date_default_timezone_set(envv('APP_TIMEZONE', 'Asia/Ulaanbaatar'));
function prod(): bool
{
    return envv('APP_ENV', 'production') === 'production';
}
function base(): string
{
    return rtrim(envv('APP_URL', 'http://127.0.0.1:8080'), '/');
}
require __DIR__ . '/database.php';
