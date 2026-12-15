<?php

/**
 * Verify authorized role accounts can log in against the live API.
 * Credentials must be supplied via env (never printed):
 *   ROLE_STUDENT_EMAIL / ROLE_STUDENT_PASSWORD
 *   ROLE_FACULTY_EMAIL / ROLE_FACULTY_PASSWORD
 *   ROLE_ADMIN_EMAIL   / ROLE_ADMIN_PASSWORD
 */

declare(strict_types=1);

$base = rtrim($argv[1] ?? 'https://campusconnect-api-wjga.onrender.com', '/');

function req(string $method, string $url, ?array $json = null, ?string $token = null): array
{
    $ch = curl_init($url);
    $headers = ['Accept: application/json', 'Content-Type: application/json'];
    if ($token) {
        $headers[] = 'Authorization: Bearer '.$token;
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    if ($json !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json));
    }
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $body = json_decode((string) $raw, true);

    return ['status' => $status, 'body' => is_array($body) ? $body : null];
}

$accounts = [
    [
        'role' => 'student',
        'email' => getenv('ROLE_STUDENT_EMAIL') ?: '',
        'password' => getenv('ROLE_STUDENT_PASSWORD') ?: '',
    ],
    [
        'role' => 'faculty',
        'email' => getenv('ROLE_FACULTY_EMAIL') ?: '',
        'password' => getenv('ROLE_FACULTY_PASSWORD') ?: '',
    ],
    [
        'role' => 'admin',
        'email' => getenv('ROLE_ADMIN_EMAIL') ?: '',
        'password' => getenv('ROLE_ADMIN_PASSWORD') ?: '',
    ],
];

foreach ($accounts as $acct) {
    if ($acct['email'] === '' || $acct['password'] === '') {
        fwrite(STDERR, "Missing env credentials for role={$acct['role']} (set ROLE_*_EMAIL / ROLE_*_PASSWORD)\n");
        exit(2);
    }
}

echo "base={$base}\n";
$allOk = true;
foreach ($accounts as $acct) {
    $role = $acct['role'];
    $login = req('POST', $base.'/api/v1/auth/login', [
        'email' => $acct['email'],
        'password' => $acct['password'],
    ]);
    $token = null;
    if (is_array($login['body'])) {
        $token = $login['body']['data']['token'] ?? $login['body']['token'] ?? null;
    }
    $loginOk = $login['status'] === 200 && (bool) $token;
    $meOk = false;
    if ($token) {
        $me = req('GET', $base.'/api/v1/auth/me', null, $token);
        $user = is_array($me['body']) ? ($me['body']['data'] ?? null) : null;
        $meRole = is_array($user) ? ($user['role'] ?? null) : null;
        $meOk = $me['status'] === 200 && $meRole === $role;
        req('POST', $base.'/api/v1/auth/logout', null, $token);
    }
    $ok = $loginOk && $meOk;
    $allOk = $allOk && $ok;
    echo sprintf(
        "role=%s login=%s me_role_match=%s http=%d\n",
        $role,
        $loginOk ? 'PASS' : 'FAIL',
        $meOk ? 'PASS' : 'FAIL',
        $login['status']
    );
}

echo 'role_login_status='.($allOk ? 'PASS' : 'FAIL')."\n";
exit($allOk ? 0 : 1);
