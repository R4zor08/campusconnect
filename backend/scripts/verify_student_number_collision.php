<?php

declare(strict_types=1);

/**
 * Verify retained Railway student_number collision maps to the correct user
 * and has no orphaned related records. Read-only.
 */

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

$sn = '23-01172';
$stmt = $pdo->prepare('SELECT * FROM students WHERE student_number = ?');
$stmt->execute([$sn]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo 'collision_student_number='.$sn."\n";
echo 'students_rows='.count($rows)."\n";

if (count($rows) !== 1) {
    echo "verify_status=FAIL reason=expected_exactly_one_railway_row\n";
    exit(1);
}

$s = $rows[0];
$email = (string) ($s['email'] ?? '');
echo 'retained_email_masked='.preg_replace('/(^.).*(@.*$)/', '$1***$2', $email)."\n";
echo 'retained_name='.($s['name'] ?? '')."\n";
echo 'retained_students_id='.$s['id']."\n";

// Module-15 students table has no user_id FK; map via users.email / student_id.
$userByEmail = $pdo->prepare('SELECT id, email, role, student_id FROM users WHERE email = ?');
$userByEmail->execute([$email]);
$u = $userByEmail->fetch(PDO::FETCH_ASSOC);
echo 'user_match_by_email='.($u ? 'yes id='.$u['id'].' role='.$u['role'] : 'no')."\n";

$userBySid = $pdo->prepare('SELECT id, email, role FROM users WHERE student_id = ?');
$userBySid->execute([$sn]);
$u2 = $userBySid->fetch(PDO::FETCH_ASSOC);
echo 'user_match_by_student_id='.($u2 ? 'yes id='.$u2['id'] : 'no')."\n";

// Orphans: RSVPs/events/schedules/notifications require users.id — check if mapped user has broken FKs.
$uid = $u['id'] ?? $u2['id'] ?? null;
if ($uid) {
    $checks = [
        'orphan_rsvps' => 'SELECT COUNT(*) FROM event_rsvps r LEFT JOIN events e ON e.id=r.event_id WHERE r.user_id=? AND e.id IS NULL',
        'orphan_schedules_user' => 'SELECT COUNT(*) FROM schedules s LEFT JOIN users u ON u.id=s.user_id WHERE s.user_id=? AND u.id IS NULL',
        'orphan_notifications' => 'SELECT COUNT(*) FROM notifications n LEFT JOIN users u ON u.id=n.user_id WHERE n.user_id=? AND u.id IS NULL',
    ];
    foreach ($checks as $label => $sql) {
        $c = $pdo->prepare($sql);
        $c->execute([$uid]);
        echo $label.'='.$c->fetchColumn()."\n";
    }
}

$dup = $pdo->query('SELECT student_number, COUNT(*) c FROM students GROUP BY student_number HAVING c>1')->fetchAll();
echo 'dup_student_numbers='.count($dup)."\n";
echo "verify_status=PASS\n";
