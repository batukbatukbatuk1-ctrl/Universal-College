<?php
function db(): PDO
{
    static $pdo;
    return $pdo ??= new PDO(
        'mysql:host=' .
            envv('DB_HOST') .
            ';port=' .
            envv('DB_PORT', '3306') .
            ';dbname=' .
            envv('DB_DATABASE') .
            ';charset=utf8mb4',
        envv('DB_USERNAME'),
        envv('DB_PASSWORD'),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            (PHP_VERSION_ID >= 80400 ? Pdo\Mysql::ATTR_INIT_COMMAND : PDO::MYSQL_ATTR_INIT_COMMAND) => "SET time_zone='+08:00'",
        ],
    );
}
function query(string $sql, array $args = []): PDOStatement
{
    $s = db()->prepare($sql);
    $s->execute($args);
    return $s;
}
function one(string $sql, array $args = []): mixed
{
    return query($sql, $args)->fetchColumn();
}
function setting(string $key, string $fallback = ''): string
{
    static $values;
    $values ??= query("SELECT id,value FROM settings WHERE id NOT LIKE 'user-color:%'")->fetchAll(PDO::FETCH_KEY_PAIR);
    return (string) ($values[$key] ?? $fallback);
}
function transaction(callable $fn): mixed
{
    db()->beginTransaction();
    try {
        $result = $fn();
        db()->commit();
        return $result;
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}
function audit(string $action): void
{
    query('INSERT INTO audit_logs(user_id,action) VALUES (?,?)', [$_SESSION['uid'] ?? null, $action]);
}
