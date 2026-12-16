<?php

declare(strict_types=1);

/**
 * Upsert dedicated SYNTHETIC demo accounts (not production university emails).
 * Prints emails only — never prints passwords.
 *
 * Env (optional overrides):
 *   DEMO_STUDENT_EMAIL / DEMO_STUDENT_PASSWORD
 *   DEMO_FACULTY_EMAIL / DEMO_FACULTY_PASSWORD
 *   DEMO_ADMIN_EMAIL   / DEMO_ADMIN_PASSWORD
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

$accounts = [
    [
        'role' => 'student',
        'email' => getenv('DEMO_STUDENT_EMAIL') ?: 'demo.student@campusconnect.test',
        'name' => 'Demo Student',
        'password' => getenv('DEMO_STUDENT_PASSWORD') ?: 'DemoStudent!2026',
        'student_id' => 'DEMO-STU-001',
    ],
    [
        'role' => 'faculty',
        'email' => getenv('DEMO_FACULTY_EMAIL') ?: 'demo.faculty@campusconnect.test',
        'name' => 'Demo Faculty',
        'password' => getenv('DEMO_FACULTY_PASSWORD') ?: 'DemoFaculty!2026',
        'student_id' => null,
    ],
    [
        'role' => 'admin',
        'email' => getenv('DEMO_ADMIN_EMAIL') ?: 'demo.admin@campusconnect.test',
        'name' => 'Demo Admin',
        'password' => getenv('DEMO_ADMIN_PASSWORD') ?: 'DemoAdmin!2026',
        'student_id' => null,
    ],
];

foreach ($accounts as $a) {
    $hash = password_hash($a['password'], PASSWORD_BCRYPT);
    $find = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $find->execute([$a['email']]);
    $id = $find->fetchColumn();
    if ($id) {
        $upd = $pdo->prepare(
            'UPDATE users SET name=?, password=?, role=?, student_id=?, must_change_password=0, is_active=1, updated_at=NOW() WHERE id=?'
        );
        $upd->execute([$a['name'], $hash, $a['role'], $a['student_id'], $id]);
        echo "upserted role={$a['role']} email={$a['email']} id={$id}\n";
    } else {
        $ins = $pdo->prepare(
            'INSERT INTO users (name, email, password, student_id, role, must_change_password, is_active, created_at, updated_at)
             VALUES (?,?,?,?,?,0,1,NOW(),NOW())'
        );
        $ins->execute([$a['name'], $a['email'], $hash, $a['student_id'], $a['role']]);
        echo "created role={$a['role']} email={$a['email']} id=".$pdo->lastInsertId()."\n";
    }
}

echo "demo_accounts_status=PASS\n";
echo "note=Passwords are synthetic and only for DEMO_MODE dart-defines; not printed.\n";
