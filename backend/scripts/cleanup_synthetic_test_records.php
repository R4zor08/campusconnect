<?php

declare(strict_types=1);

/**
 * Remove disposable E2E/UI synthetic content. Keeps dedicated demo.*@campusconnect.test accounts.
 * Never deletes university seeded business emails.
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

$keepEmails = [
    'demo.student@campusconnect.test',
    'demo.faculty@campusconnect.test',
    'demo.admin@campusconnect.test',
];

// Users: ui_e2e_*, e2e_*, ui_fac_*, @example.com synthetics (except keep list)
$users = $pdo->query(
    "SELECT id, email FROM users
     WHERE (
        email LIKE 'ui\\_e2e\\_%@%'
        OR email LIKE 'e2e\\_%@%'
        OR email LIKE 'ui\\_fac\\_%@%'
        OR email LIKE '%@example.com'
     )"
)->fetchAll(PDO::FETCH_ASSOC);

$deletedUsers = 0;
foreach ($users as $u) {
    if (in_array(strtolower($u['email']), $keepEmails, true)) {
        continue;
    }
    $id = (int) $u['id'];
    $pdo->prepare('DELETE FROM event_rsvps WHERE user_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM notifications WHERE user_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM chatbot_messages WHERE user_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM schedules WHERE user_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM personal_access_tokens WHERE tokenable_id=? AND tokenable_type LIKE ?')
        ->execute([$id, '%User']);
    // Announcements/events owned by synthetic users
    $pdo->prepare('DELETE FROM announcements WHERE user_id=?')->execute([$id]);
    $ev = $pdo->prepare('SELECT id FROM events WHERE user_id=?');
    $ev->execute([$id]);
    foreach ($ev->fetchAll(PDO::FETCH_COLUMN) as $eid) {
        $pdo->prepare('DELETE FROM event_rsvps WHERE event_id=?')->execute([(int) $eid]);
        $pdo->prepare('DELETE FROM events WHERE id=?')->execute([(int) $eid]);
    }
    $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
    $deletedUsers++;
    echo "deleted_user email={$u['email']}\n";
}

// Title-pattern content left by staff E2E under real faculty accounts
$ann = $pdo->exec(
    "DELETE FROM announcements WHERE title LIKE 'UI E2E%' OR title LIKE 'E2E Announcement%' OR title LIKE 'Faculty Note%'"
);
$evTitles = $pdo->query(
    "SELECT id FROM events WHERE title LIKE 'UI E2E%' OR title LIKE 'E2E Event%'"
)->fetchAll(PDO::FETCH_COLUMN);
foreach ($evTitles as $eid) {
    $pdo->prepare('DELETE FROM event_rsvps WHERE event_id=?')->execute([(int) $eid]);
    $pdo->prepare('DELETE FROM events WHERE id=?')->execute([(int) $eid]);
}
$sched = $pdo->exec(
    "DELETE FROM schedules WHERE subject_code LIKE 'E2E%' OR subject_name LIKE 'E2E%' OR room LIKE 'R-E2E%'"
);

echo "deleted_users={$deletedUsers}\n";
echo "deleted_announcements_by_title={$ann}\n";
echo 'deleted_events_by_title='.count($evTitles)."\n";
echo "deleted_schedules_by_code={$sched}\n";
echo "cleanup_status=PASS\n";
