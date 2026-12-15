<?php

/**
 * Compare local vs Railway role accounts (no secrets printed).
 */

declare(strict_types=1);

function loadEnv(string $path): array
{
    $env = [];
    if (! is_file($path)) {
        return $env;
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v);
        if ((str_starts_with($v, '"') && str_ends_with($v, '"')) || (str_starts_with($v, "'") && str_ends_with($v, "'"))) {
            $v = substr($v, 1, -1);
        }
        $env[$k] = $v;
    }

    return $env;
}

function pdoFrom(array $env, bool $ssl = false): PDO
{
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 30,
    ];
    if ($ssl) {
        $ca = $env['MYSQL_ATTR_SSL_CA'] ?? '';
        if ($ca === '' || ! is_readable($ca)) {
            $bundled = dirname(__DIR__).'/certs/railway-mysql-ca.pem';
            if (is_readable($bundled)) {
                $ca = $bundled;
            }
        }
        $opts[PDO::MYSQL_ATTR_SSL_CA] = $ca;
        $opts[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }

    return new PDO(
        sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $env['DB_HOST'],
            (int) $env['DB_PORT'],
            $env['DB_DATABASE']
        ),
        $env['DB_USERNAME'],
        $env['DB_PASSWORD'],
        $opts
    );
}

function maskEmail(string $email): string
{
    $parts = explode('@', $email, 2);
    if (count($parts) !== 2) {
        return '***';
    }
    $local = $parts[0];
    $domain = $parts[1];
    $keep = min(2, strlen($local));

    return substr($local, 0, $keep).str_repeat('*', max(3, strlen($local) - $keep)).'@'.$domain;
}

function summarizeUsers(PDO $pdo): array
{
    $rows = $pdo->query('SELECT id, email, role, student_id, name, created_at FROM users ORDER BY role, id')->fetchAll(PDO::FETCH_ASSOC);
    $byRole = ['student' => 0, 'faculty' => 0, 'admin' => 0, 'other' => 0];
    foreach ($rows as $r) {
        $role = $r['role'] ?? 'other';
        if (! isset($byRole[$role])) {
            $byRole['other']++;
        } else {
            $byRole[$role]++;
        }
    }

    return ['rows' => $rows, 'counts' => $byRole, 'total' => count($rows)];
}

function tableExists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->execute([$table]);

    return (int) $stmt->fetchColumn() > 0;
}

$localEnv = loadEnv(dirname(__DIR__).'/.env');
$railEnv = loadEnv(dirname(__DIR__).'/.env.railway');

echo "Connecting local...\n";
$local = pdoFrom($localEnv, false);
echo "Connecting railway...\n";
$rail = pdoFrom($railEnv, true);

$l = summarizeUsers($local);
$r = summarizeUsers($rail);

echo 'local_users_total='.$l['total'].' roles='.json_encode($l['counts'])."\n";
echo 'railway_users_total='.$r['total'].' roles='.json_encode($r['counts'])."\n";

$railEmails = [];
foreach ($r['rows'] as $row) {
    $railEmails[strtolower($row['email'])] = $row;
}

$targets = ['student', 'faculty', 'admin'];
echo "--- role account comparison (masked) ---\n";
foreach ($l['rows'] as $row) {
    $role = $row['role'] ?? '';
    if (! in_array($role, $targets, true)) {
        continue;
    }
    $email = strtolower($row['email']);
    $inCloud = isset($railEmails[$email]);
    $cloudRole = $inCloud ? ($railEmails[$email]['role'] ?? '') : '';
    $hashLocal = $local->prepare('SELECT password FROM users WHERE id = ?');
    $hashLocal->execute([$row['id']]);
    $lp = (string) $hashLocal->fetchColumn();
    $rp = '';
    if ($inCloud) {
        $hashRail = $rail->prepare('SELECT password FROM users WHERE id = ?');
        $hashRail->execute([$railEmails[$email]['id']]);
        $rp = (string) $hashRail->fetchColumn();
    }
    echo sprintf(
        "role=%s email=%s local_id=%s cloud=%s cloud_role=%s hash_match=%s student_id_set=%s\n",
        $role,
        maskEmail($row['email']),
        $row['id'],
        $inCloud ? 'yes' : 'MISSING',
        $cloudRole !== '' ? $cloudRole : 'n/a',
        $inCloud ? ($lp !== '' && $lp === $rp ? 'yes' : 'no') : 'n/a',
        ($row['student_id'] ?? '') !== '' ? 'yes' : 'no'
    );
}

foreach (['students', 'personal_access_tokens', 'notifications', 'announcements', 'events', 'schedules'] as $t) {
    $le = tableExists($local, $t);
    $re = tableExists($rail, $t);
    $lc = $le ? (int) $local->query("SELECT COUNT(*) FROM {$t}")->fetchColumn() : -1;
    $rc = $re ? (int) $rail->query("SELECT COUNT(*) FROM {$t}")->fetchColumn() : -1;
    echo "table={$t} local=".($le ? $lc : 'absent').' railway='.($re ? $rc : 'absent')."\n";
}
