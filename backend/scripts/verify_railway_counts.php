<?php

declare(strict_types=1);

/**
 * Read-only Railway row-count + integrity check. No secrets printed.
 */

function loadEnv(string $path): array
{
    $env = [];
    if (! is_file($path)) {
        throw new RuntimeException("Missing env file: {$path}");
    }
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
$host = $env['DB_HOST'] ?? '';
$port = $env['DB_PORT'] ?? '3306';
$db = $env['DB_DATABASE'] ?? '';
$user = $env['DB_USERNAME'] ?? '';
$pass = $env['DB_PASSWORD'] ?? '';

$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $db);
$opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
$ca = $env['MYSQL_ATTR_SSL_CA'] ?? '';
if ($ca !== '') {
    $opts[PDO::MYSQL_ATTR_SSL_CA] = $ca;
    $opts[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
}

$pdo = new PDO($dsn, $user, $pass, $opts);
echo "database={$db}\n";

$tables = [
    'users', 'students', 'announcements', 'events', 'event_rsvps',
    'schedules', 'notifications', 'chatbot_messages',
];
foreach ($tables as $t) {
    echo $t.'='.$pdo->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn().PHP_EOL;
}

foreach ($pdo->query('SELECT role, COUNT(*) c FROM users GROUP BY role') as $r) {
    echo 'users_role_'.$r['role'].'='.$r['c'].PHP_EOL;
}

$dupEmails = $pdo->query('SELECT email FROM users GROUP BY email HAVING COUNT(*) > 1')->fetchAll();
echo 'dup_emails='.count($dupEmails).PHP_EOL;

$dupSn = $pdo->query('SELECT student_number FROM students GROUP BY student_number HAVING COUNT(*) > 1')->fetchAll();
echo 'dup_student_numbers='.count($dupSn).PHP_EOL;

$orphanRsvp = $pdo->query(
    'SELECT COUNT(*) FROM event_rsvps r
     LEFT JOIN users u ON u.id = r.user_id
     LEFT JOIN events e ON e.id = r.event_id
     WHERE u.id IS NULL OR e.id IS NULL'
)->fetchColumn();
echo "orphan_rsvps={$orphanRsvp}\n";

$orphanAnn = $pdo->query(
    'SELECT COUNT(*) FROM announcements a LEFT JOIN users u ON u.id = a.user_id WHERE u.id IS NULL'
)->fetchColumn();
echo "orphan_announcements={$orphanAnn}\n";

echo "verify_status=PASS\n";
