<?php

/**
 * Read-only Railway MySQL probe using backend/.env.railway.
 * Does not load local .env DB settings, mutate data, or run migrations.
 *
 * Usage: php scripts/verify_railway_db.php
 */

declare(strict_types=1);

$envFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env.railway';
if (! is_file($envFile)) {
    fwrite(STDERR, "status=FAIL reason=missing_.env.railway\n");
    exit(1);
}

$env = [];
foreach (file($envFile, FILE_IGNORE_NEW_LINES) as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
        continue;
    }
    [$key, $value] = explode('=', $line, 2);
    $key = trim($key);
    $value = trim($value);
    if (
        (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
        (str_starts_with($value, "'") && str_ends_with($value, "'"))
    ) {
        $value = substr($value, 1, -1);
    }
    $env[$key] = $value;
}

$host = $env['DB_HOST'] ?? '';
$port = (int) ($env['DB_PORT'] ?? 0);
$database = $env['DB_DATABASE'] ?? '';
$username = $env['DB_USERNAME'] ?? '';
$password = $env['DB_PASSWORD'] ?? '';
$ca = $env['MYSQL_ATTR_SSL_CA'] ?? '';
while (str_contains($ca, '\\\\')) {
    $ca = str_replace('\\\\', '\\', $ca);
}
$verify = filter_var($env['MYSQL_ATTR_SSL_VERIFY_SERVER_CERT'] ?? true, FILTER_VALIDATE_BOOL);

echo 'target_host=' . $host . PHP_EOL;
echo 'target_port=' . $port . PHP_EOL;
echo 'target_database=' . $database . PHP_EOL;
echo 'username_set=' . ($username !== '' ? 'yes' : 'no') . PHP_EOL;
echo 'password_set=' . ($password !== '' ? 'yes' : 'no') . PHP_EOL;
echo 'ssl_ca_configured=' . ($ca !== '' ? 'yes' : 'no') . PHP_EOL;
echo 'ssl_ca_readable=' . ($ca !== '' && is_readable($ca) ? 'yes' : 'no') . PHP_EOL;
echo 'ssl_verify_server_cert=' . ($verify ? 'yes' : 'no') . PHP_EOL;

$migrationDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations';
$migrationFiles = glob($migrationDir . DIRECTORY_SEPARATOR . '*.php') ?: [];
sort($migrationFiles);
echo 'local_migration_files=' . count($migrationFiles) . PHP_EOL;

if ($host === '' || $port <= 0 || $database === '') {
    fwrite(STDERR, "status=FAIL reason=incomplete_connection_settings\n");
    exit(1);
}

if ($username === '' || $password === '') {
    fwrite(STDERR, "status=BLOCKED reason=credentials_missing_in_.env.railway\n");
    fwrite(STDERR, "action=Set DB_USERNAME and DB_PASSWORD from Railway, then re-run this script.\n");
    exit(2);
}

if ($ca === '' || ! is_readable($ca)) {
    fwrite(STDERR, "status=FAIL reason=ssl_ca_missing_or_unreadable\n");
    exit(1);
}

if (! $verify) {
    fwrite(STDERR, "status=FAIL reason=ssl_verify_disabled\n");
    fwrite(STDERR, "action=Set MYSQL_ATTR_SSL_VERIFY_SERVER_CERT=true with the Railway MySQL CA.\n");
    exit(1);
}

$dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database);
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_TIMEOUT => 15,
    PDO::MYSQL_ATTR_SSL_CA => $ca,
    PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => $verify,
];

try {
    $pdo = new PDO($dsn, $username, $password, $options);
} catch (Throwable $e) {
    fwrite(STDERR, 'status=FAIL reason=connection_error' . PHP_EOL);
    fwrite(STDERR, 'error_class=' . $e::class . PHP_EOL);
    // Never print DSN userinfo or password; message may still mention host.
    fwrite(STDERR, 'error_message=' . preg_replace('/password=[^;\s]+/i', 'password=***', $e->getMessage()) . PHP_EOL);
    exit(1);
}

$sslRow = $pdo->query("SHOW STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_ASSOC) ?: [];
$cipher = (string) ($sslRow['Value'] ?? '');
echo 'ssl_cipher=' . ($cipher !== '' ? $cipher : '(none)') . PHP_EOL;
echo 'tls_active=' . ($cipher !== '' ? 'yes' : 'no') . PHP_EOL;

if ($cipher === '') {
    fwrite(STDERR, "status=FAIL reason=connected_without_tls\n");
    exit(1);
}

$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$tableCount = count($tables);
echo 'table_count=' . $tableCount . PHP_EOL;
echo 'database_empty=' . ($tableCount === 0 ? 'yes' : 'no') . PHP_EOL;

$hasMigrationsTable = in_array('migrations', $tables, true);
echo 'migrations_table=' . ($hasMigrationsTable ? 'present' : 'absent') . PHP_EOL;

$ran = 0;
if ($hasMigrationsTable) {
    $ran = (int) $pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn();
}
echo 'migrations_recorded=' . $ran . PHP_EOL;
echo 'migrations_pending_estimate=' . max(0, count($migrationFiles) - $ran) . PHP_EOL;

echo 'migrate_executed=no' . PHP_EOL;
echo 'local_db_modified=no' . PHP_EOL;
echo 'status=OK' . PHP_EOL;
echo 'migration_readiness=' . (
    $tableCount === 0
        ? 'ready_for_fresh_migrate_after_approval'
        : ($hasMigrationsTable ? 'review_existing_schema_before_migrate' : 'non_empty_without_migrations_table_manual_review')
) . PHP_EOL;

exit(0);
