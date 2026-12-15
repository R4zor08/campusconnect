<?php

/**
 * Phase 8 live verification against Render. Prints no secrets/tokens.
 */

declare(strict_types=1);

$base = rtrim($argv[1] ?? 'https://campusconnect-api-wjga.onrender.com', '/');
$results = [];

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
        CURLOPT_TIMEOUT => 120,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADER => true,
    ]);
    if ($json !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json));
    }
    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        curl_close($ch);

        return ['ok' => false, 'status' => 0, 'body' => null, 'error' => $err];
    }
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $body = substr($raw, $headerSize);
    $decoded = json_decode($body, true);

    return [
        'ok' => $status >= 200 && $status < 300,
        'status' => $status,
        'body' => $decoded ?? $body,
        'error' => null,
    ];
}

function pf(bool $ok): string
{
    return $ok ? 'PASS' : 'FAIL';
}

echo "base={$base}\n";

$up = req('GET', $base.'/up');
$health = req('GET', $base.'/api/v1/health');
$ready = req('GET', $base.'/api/v1/health/ready');
$results['health_up'] = $up['status'] === 200;
$results['health_api'] = $health['status'] === 200 && is_array($health['body']) && ($health['body']['success'] ?? false) === true;
$results['health_ready'] = $ready['status'] === 200 && is_array($ready['body']) && ($ready['body']['database'] ?? null) === 'ok';
echo 'check_health_up='.pf($results['health_up'])." status={$up['status']}\n";
echo 'check_health_api='.pf($results['health_api'])." status={$health['status']}\n";
echo 'check_health_ready='.pf($results['health_ready'])." status={$ready['status']} body_database=".(is_array($ready['body']) ? ($ready['body']['database'] ?? 'n/a') : 'n/a')."\n";

$unauth = req('GET', $base.'/api/v1/auth/me');
$results['sanctum_rejects_anon'] = $unauth['status'] === 401;
echo 'check_sanctum_rejects_anon='.pf($results['sanctum_rejects_anon'])." status={$unauth['status']}\n";

$stamp = gmdate('YmdHis');
$email = "phase8.verify.{$stamp}@example.com";
$password = 'Phase8-Verify-'.bin2hex(random_bytes(4)).'!';
$register = req('POST', $base.'/api/v1/auth/register', [
    'name' => 'Phase8 Verifier',
    'email' => $email,
    'password' => $password,
    'password_confirmation' => $password,
]);
$token = null;
if (is_array($register['body'])) {
    $token = $register['body']['data']['token'] ?? $register['body']['token'] ?? null;
}
$results['auth_register'] = $register['status'] === 201 && (bool) $token;
echo 'check_auth_register='.pf($results['auth_register'])." status={$register['status']} token_present=".($token ? 'yes' : 'no')."\n";

$me = $token ? req('GET', $base.'/api/v1/auth/me', null, $token) : ['status' => 0, 'body' => null];
$meEmail = is_array($me['body']) ? ($me['body']['data']['email'] ?? $me['body']['email'] ?? null) : null;
$results['auth_me'] = $me['status'] === 200 && $meEmail === $email;
echo 'check_auth_me='.pf($results['auth_me'])." status={$me['status']} email_match=".($meEmail === $email ? 'yes' : 'no')."\n";

$ann = $token ? req('GET', $base.'/api/v1/announcements', null, $token) : ['status' => 0];
$results['api_announcements'] = ($ann['status'] ?? 0) === 200;
echo 'check_api_announcements='.pf($results['api_announcements'])." status={$ann['status']}\n";

if ($token) {
    $logout = req('POST', $base.'/api/v1/auth/logout', null, $token);
    $results['auth_logout'] = in_array($logout['status'], [200, 204], true);
    echo 'check_auth_logout='.pf($results['auth_logout'])." status={$logout['status']}\n";
} else {
    $results['auth_logout'] = false;
    echo "check_auth_logout=FAIL\n";
}

$login = req('POST', $base.'/api/v1/auth/login', [
    'email' => $email,
    'password' => $password,
]);
$loginToken = null;
if (is_array($login['body'])) {
    $loginToken = $login['body']['data']['token'] ?? $login['body']['token'] ?? null;
}
$results['auth_login'] = $login['status'] === 200 && (bool) $loginToken;
echo 'check_auth_login='.pf($results['auth_login'])." status={$login['status']} token_present=".($loginToken ? 'yes' : 'no')."\n";

if ($loginToken) {
    $me2 = req('GET', $base.'/api/v1/auth/me', null, $loginToken);
    $me2Email = is_array($me2['body']) ? ($me2['body']['data']['email'] ?? $me2['body']['email'] ?? null) : null;
    $results['auth_me_after_login'] = $me2['status'] === 200 && $me2Email === $email;
    echo 'check_auth_me_after_login='.pf($results['auth_me_after_login'])." status={$me2['status']}\n";
    $logout2 = req('POST', $base.'/api/v1/auth/logout', null, $loginToken);
    $results['auth_logout_after_login'] = in_array($logout2['status'], [200, 204], true);
    echo 'check_auth_logout_after_login='.pf($results['auth_logout_after_login'])." status={$logout2['status']}\n";
} else {
    $results['auth_me_after_login'] = false;
    $results['auth_logout_after_login'] = false;
    echo "check_auth_me_after_login=FAIL\n";
    echo "check_auth_logout_after_login=FAIL\n";
}

$railwayUserFound = false;
$tlsActive = false;
$cleanupOk = false;
$envFile = dirname(__DIR__).'/.env.railway';
$healthCommit = is_array($health['body']) ? (string) ($health['body']['commit'] ?? '') : '';
$expectedCommit = getenv('PHASE8_EXPECT_COMMIT') ?: 'fc9fc02';
$results['live_commit'] = $healthCommit !== '' && str_starts_with($healthCommit, substr($expectedCommit, 0, 7));
echo 'live_commit='.($healthCommit !== '' ? $healthCommit : 'n/a').' expected='.$expectedCommit.' check='.pf($results['live_commit'])."\n";

if (is_file($envFile) && $email) {
    $env = [];
    foreach (file($envFile, FILE_IGNORE_NEW_LINES) as $line) {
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
    try {
        $ca = $env['MYSQL_ATTR_SSL_CA'] ?? '';
        if ($ca === '' || ! is_readable($ca)) {
            $bundled = dirname(__DIR__).'/certs/railway-mysql-ca.pem';
            if (is_readable($bundled)) {
                $ca = $bundled;
            }
        }
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $env['DB_HOST'], (int) $env['DB_PORT'], $env['DB_DATABASE']),
            $env['DB_USERNAME'],
            $env['DB_PASSWORD'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 30,
                PDO::MYSQL_ATTR_SSL_CA => $ca,
                PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,
            ]
        );
        $cipher = (string) (($pdo->query("SHOW STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_ASSOC)['Value'] ?? ''));
        $tlsActive = $cipher !== '';
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $userId = $stmt->fetchColumn();
        $railwayUserFound = (bool) $userId;
        echo 'railway_db='.($env['DB_DATABASE'] ?? '')."\n";
        echo 'railway_tls_cipher='.($tlsActive ? $cipher : 'none')."\n";
        echo 'railway_user_persisted='.($railwayUserFound ? 'yes' : 'no')."\n";

        // Remove only this disposable Phase 8 user (+ tokens). Never touch other rows.
        if ($userId && str_ends_with($email, '@example.com') && str_starts_with($email, 'phase8.verify.')) {
            $pdo->prepare('DELETE FROM personal_access_tokens WHERE tokenable_type LIKE ? AND tokenable_id = ?')
                ->execute(['%User%', $userId]);
            $pdo->prepare('DELETE FROM users WHERE id = ? AND email = ?')->execute([$userId, $email]);
            $check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
            $check->execute([$email]);
            $cleanupOk = ((int) $check->fetchColumn()) === 0;
            echo 'railway_user_cleanup='.($cleanupOk ? 'removed' : 'FAILED')."\n";
        } else {
            echo "railway_user_cleanup=skipped\n";
        }
    } catch (Throwable $e) {
        echo 'railway_probe_error='.preg_replace('/password=[^;\s]+/i', 'password=***', $e->getMessage())."\n";
    }
}
$results['render_writes_railway'] = $railwayUserFound;
$results['railway_tls_verify'] = $tlsActive;
$results['railway_cleanup'] = $cleanupOk || ! $railwayUserFound;
echo 'check_render_writes_railway='.pf($results['render_writes_railway'])."\n";
echo 'check_railway_tls_verify='.pf($results['railway_tls_verify'])."\n";
echo 'check_railway_cleanup='.pf($results['railway_cleanup'])."\n";

$failed = array_keys(array_filter($results, static fn ($v) => $v !== true));
echo 'phase8_status='.($failed === [] ? 'PASS' : 'FAIL')."\n";
if ($failed !== []) {
    echo 'failed_checks='.implode(',', $failed)."\n";
}
echo "credentials_printed=no\n";
exit($failed === [] ? 0 : 1);
