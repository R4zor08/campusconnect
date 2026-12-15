<?php

/**
 * Create campusconnect_db on Railway and copy all objects from `railway`.
 * Does not drop `railway`, does not touch local MySQL, does not print secrets.
 *
 * Usage: php scripts/rename_railway_database.php
 */

declare(strict_types=1);

$envFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env.railway';
$env = [];
foreach (file($envFile, FILE_IGNORE_NEW_LINES) as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
        continue;
    }
    [$k, $v] = explode('=', $line, 2);
    $k = trim($k);
    $v = trim($v);
    if (
        (str_starts_with($v, '"') && str_ends_with($v, '"')) ||
        (str_starts_with($v, "'") && str_ends_with($v, "'"))
    ) {
        $v = substr($v, 1, -1);
    }
    $env[$k] = $v;
}

$host = $env['DB_HOST'] ?? '';
$port = (int) ($env['DB_PORT'] ?? 0);
$user = $env['DB_USERNAME'] ?? '';
$pass = $env['DB_PASSWORD'] ?? '';
$ca = $env['MYSQL_ATTR_SSL_CA'] ?? '';
while (str_contains($ca, '\\\\')) {
    $ca = str_replace('\\\\', '\\', $ca);
}
$verify = filter_var($env['MYSQL_ATTR_SSL_VERIFY_SERVER_CERT'] ?? true, FILTER_VALIDATE_BOOL);

$source = 'railway';
$target = 'campusconnect_db';

if ($host === '' || $port <= 0 || $user === '' || $pass === '' || $ca === '' || ! is_readable($ca)) {
    fwrite(STDERR, "status=FAIL reason=incomplete_tls_or_credentials\n");
    exit(1);
}
if (! $verify) {
    fwrite(STDERR, "status=FAIL reason=ssl_verify_disabled\n");
    exit(1);
}

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_TIMEOUT => 60,
    PDO::MYSQL_ATTR_SSL_CA => $ca,
    PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,
];

$serverDsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port);
$pdo = new PDO($serverDsn, $user, $pass, $options);

$cipher = (string) (($pdo->query("SHOW STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_ASSOC)['Value'] ?? ''));
echo 'tls_active=' . ($cipher !== '' ? 'yes' : 'no') . PHP_EOL;
echo 'ssl_cipher=' . ($cipher !== '' ? $cipher : 'none') . PHP_EOL;
if ($cipher === '') {
    fwrite(STDERR, "status=FAIL reason=tls_required\n");
    exit(1);
}

$dbs = $pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN);
echo 'source_exists=' . (in_array($source, $dbs, true) ? 'yes' : 'no') . PHP_EOL;
echo 'target_exists_before=' . (in_array($target, $dbs, true) ? 'yes' : 'no') . PHP_EOL;

$pdo->exec(
    'CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '``', $target) . '`
     CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
);
echo 'target_created_or_present=yes' . PHP_EOL;

// Snapshot source table list + row counts
$pdo->exec('USE `' . str_replace('`', '``', $source) . '`');
$sourceTables = $pdo->query('SHOW FULL TABLES WHERE Table_type = \'BASE TABLE\'')->fetchAll(PDO::FETCH_NUM);
$tableNames = array_map(static fn ($r) => $r[0], $sourceTables);
sort($tableNames);
echo 'source_table_count=' . count($tableNames) . PHP_EOL;

$sourceCounts = [];
foreach ($tableNames as $table) {
    $sourceCounts[$table] = (int) $pdo->query('SELECT COUNT(*) FROM `' . str_replace('`', '``', $table) . '`')->fetchColumn();
}

// Disable FK checks while cloning into target
$pdo->exec('USE `' . str_replace('`', '``', $target) . '`');
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');

foreach ($tableNames as $table) {
    $safe = str_replace('`', '``', $table);
    $src = str_replace('`', '``', $source);
    $tgt = str_replace('`', '``', $target);

    $pdo->exec("DROP TABLE IF EXISTS `{$tgt}`.`{$safe}`");
    $pdo->exec("CREATE TABLE `{$tgt}`.`{$safe}` LIKE `{$src}`.`{$safe}`");
    $pdo->exec("INSERT INTO `{$tgt}`.`{$safe}` SELECT * FROM `{$src}`.`{$safe}`");

    $copied = (int) $pdo->query("SELECT COUNT(*) FROM `{$tgt}`.`{$safe}`")->fetchColumn();
    $expected = $sourceCounts[$table];
    echo 'table=' . $table . ' source_rows=' . $expected . ' target_rows=' . $copied
        . ' match=' . ($copied === $expected ? 'yes' : 'no') . PHP_EOL;
    if ($copied !== $expected) {
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        fwrite(STDERR, "status=FAIL reason=row_count_mismatch table={$table}\n");
        exit(1);
    }
}

$pdo->exec('SET FOREIGN_KEY_CHECKS=1');

// CREATE TABLE ... LIKE does not copy foreign keys — restore them explicitly.
$fkSql = <<<'SQL'
SELECT
    tc.CONSTRAINT_NAME,
    tc.TABLE_NAME,
    rc.UPDATE_RULE,
    rc.DELETE_RULE,
    GROUP_CONCAT(kcu.COLUMN_NAME ORDER BY kcu.ORDINAL_POSITION SEPARATOR ',') AS cols,
    kcu.REFERENCED_TABLE_NAME,
    GROUP_CONCAT(kcu.REFERENCED_COLUMN_NAME ORDER BY kcu.ORDINAL_POSITION SEPARATOR ',') AS ref_cols
FROM information_schema.TABLE_CONSTRAINTS tc
JOIN information_schema.KEY_COLUMN_USAGE kcu
  ON tc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
 AND tc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
 AND tc.TABLE_NAME = kcu.TABLE_NAME
JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
  ON tc.CONSTRAINT_SCHEMA = rc.CONSTRAINT_SCHEMA
 AND tc.CONSTRAINT_NAME = rc.CONSTRAINT_NAME
WHERE tc.CONSTRAINT_TYPE = 'FOREIGN KEY'
  AND tc.TABLE_SCHEMA = :source
GROUP BY tc.CONSTRAINT_NAME, tc.TABLE_NAME, rc.UPDATE_RULE, rc.DELETE_RULE, kcu.REFERENCED_TABLE_NAME
ORDER BY tc.TABLE_NAME, tc.CONSTRAINT_NAME
SQL;
$fkStmt = $pdo->prepare($fkSql);
$fkStmt->execute(['source' => $source]);
$fks = $fkStmt->fetchAll(PDO::FETCH_ASSOC);
$pdo->exec('USE `' . str_replace('`', '``', $target) . '`');
foreach ($fks as $fk) {
    $name = str_replace('`', '``', $fk['CONSTRAINT_NAME']);
    $table = str_replace('`', '``', $fk['TABLE_NAME']);
    $refTable = str_replace('`', '``', $fk['REFERENCED_TABLE_NAME']);
    $cols = implode('`,`', array_map(static fn ($c) => str_replace('`', '``', $c), explode(',', $fk['cols'])));
    $refCols = implode('`,`', array_map(static fn ($c) => str_replace('`', '``', $c), explode(',', $fk['ref_cols'])));
    $pdo->exec(
        "ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` FOREIGN KEY (`{$cols}`) "
        . "REFERENCES `{$refTable}` (`{$refCols}`) ON UPDATE {$fk['UPDATE_RULE']} ON DELETE {$fk['DELETE_RULE']}"
    );
    echo 'fk_restored=' . $fk['TABLE_NAME'] . '.' . $fk['CONSTRAINT_NAME'] . PHP_EOL;
}

$srcFks = (int) $pdo->query(
    "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=" . $pdo->quote($source) . " AND CONSTRAINT_TYPE='FOREIGN KEY'"
)->fetchColumn();
$tgtFks = (int) $pdo->query(
    "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=" . $pdo->quote($target) . " AND CONSTRAINT_TYPE='FOREIGN KEY'"
)->fetchColumn();
echo 'foreign_keys_source=' . $srcFks . PHP_EOL;
echo 'foreign_keys_target=' . $tgtFks . PHP_EOL;
if ($srcFks !== $tgtFks) {
    fwrite(STDERR, "status=FAIL reason=foreign_key_mismatch\n");
    exit(1);
}

// Compare migrations table specifically
$migSrc = (int) $pdo->query("SELECT COUNT(*) FROM `{$source}`.`migrations`")->fetchColumn();
$migTgt = (int) $pdo->query("SELECT COUNT(*) FROM `{$target}`.`migrations`")->fetchColumn();
echo 'migrations_source=' . $migSrc . PHP_EOL;
echo 'migrations_target=' . $migTgt . PHP_EOL;

$srcStill = in_array($source, $pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN), true);
echo 'original_railway_db_preserved=' . ($srcStill ? 'yes' : 'no') . PHP_EOL;
echo 'status=OK' . PHP_EOL;
exit(0);
