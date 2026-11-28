<?php
/**
 * Run the schema against the configured MySQL server.
 *
 *   php database/migrate.php
 *
 * Idempotent: existing tables and customised settings are left untouched.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$vars = [];
$file = $root . '/.env';
if (is_readable($file)) {
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $vars[trim($k)] = trim(trim($v), "\"'");
    }
}

$host = $vars['DB_HOST'] ?? '127.0.0.1';
$port = $vars['DB_PORT'] ?? '3306';
$user = $vars['DB_USER'] ?? 'root';
$pass = $vars['DB_PASSWORD'] ?? 'root';
$name = $vars['DB_NAME'] ?? 'praeworks';

$pdo = new PDO(
    "mysql:host={$host};port={$port};charset=utf8mb4",
    $user,
    $pass,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => true,
    ]
);

$sql = file_get_contents(__DIR__ . '/../schema.sql');
if ($sql === false) {
    fwrite(STDERR, "Could not read schema.sql\n");
    exit(1);
}

$pdo->exec($sql);
$pdo->exec("USE `{$name}`");

echo "Schema applied to {$name}.\n";
foreach ($pdo->query('SHOW TABLES') as $row) {
    echo ' - ' . $row[0] . "\n";
}
