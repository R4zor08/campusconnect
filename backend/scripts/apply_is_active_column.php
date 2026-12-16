<?php

declare(strict_types=1);

function loadEnv(string $path): array
{
    $env = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $env[$k] = trim($v, " \t\"'");
    }

    return $env;
}

$env = loadEnv(__DIR__.'/../.env.railway');
$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    $env['DB_HOST'],
    $env['DB_PORT'] ?? '3306',
    $env['DB_DATABASE']
);
$opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
if (! empty($env['MYSQL_ATTR_SSL_CA'])) {
    $opts[PDO::MYSQL_ATTR_SSL_CA] = $env['MYSQL_ATTR_SSL_CA'];
    $opts[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
}
$pdo = new PDO($dsn, $env['DB_USERNAME'], $env['DB_PASSWORD'], $opts);

$cols = $pdo->query('SHOW COLUMNS FROM users LIKE "is_active"')->fetchAll();
if ($cols === []) {
    $pdo->exec('ALTER TABLE users ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER must_change_password');
    echo "column_added=is_active\n";
} else {
    echo "column_exists=is_active\n";
}

$pdo->exec('UPDATE users SET is_active = 1 WHERE is_active IS NULL');
echo 'active_users='.$pdo->query('SELECT COUNT(*) FROM users WHERE is_active = 1')->fetchColumn()."\n";
echo "migrate_status=PASS\n";
