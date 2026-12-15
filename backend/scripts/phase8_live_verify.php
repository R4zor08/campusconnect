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
$meEmail = is_array($me['body']) ? ($me['body']['data']['email'] ?? null) : null;
$results['auth_me'] = $me['status'] === 200 && $meEmail === $email;
echo 'check_auth_me='.pf($results['auth_me'])." status={$me['status']} email_match=".($meEmail === $email ? 'yes' : 'no')."\n";

$ann = $token ? req('GET', $base.'/api/v1/announcements', null, $token) : ['status' => 0];
$results['api_announcements'] = ($ann['status'] ?? 0) === 200;
echo 'check_api_announcements='.pf($results['api_announcements'])." status={$ann['status']}\n";

$railwayUserFound = false;
$tlsActive = false;
$envFile = dirname(__DIR__).'/.env.railway';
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
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $env['DB_HOST'], (int) $env['DB_PORT'], $env['DB_DATABASE']),
            $env['DB_USERNAME'],
            $env['DB_PASSWORD'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 30,
                PDO::MYSQL_ATTR_SSL_CA => $env['MYSQL_ATTR_SSL_CA'],
                PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,
            ]
        );
        $cipher = (string) (($pdo->query("SHOW STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_ASSOC)['Value'] ?? ''));
        $tlsActive = $cipher !== '';
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $railwayUserFound = (bool) $stmt->fetchColumn();
        echo 'railway_db='.($env['DB_DATABASE'] ?? '')."\n";
        echo 'railway_tls_cipher='.($tlsActive ? $cipher : 'none')."\n";
        echo 'railway_user_persisted='.($railwayUserFound ? 'yes' : 'no')."\n";
    } catch (Throwable $e) {
        echo 'railway_probe_error='.preg_replace('/password=[^;\s]+/i', 'password=***', $e->getMessage())."\n";
    }
}
$results['render_writes_railway'] = $railwayUserFound;
$results['railway_tls_verify'] = $tlsActive;
echo 'check_render_writes_railway='.pf($results['render_writes_railway'])."\n";
echo 'check_railway_tls_verify='.pf($results['railway_tls_verify'])."\n";

if ($token) {
    $logout = req('POST', $base.'/api/v1/auth/logout', null, $token);
    $results['auth_logout'] = in_array($logout['status'], [200, 204], true);
    echo 'check_auth_logout='.pf($results['auth_logout'])." status={$logout['status']}\n";
} else {
    $results['auth_logout'] = false;
    echo "check_auth_logout=FAIL\n";
}

$failed = array_keys(array_filter($results, static fn ($v) => $v !== true));
echo 'phase8_status='.($failed === [] ? 'PASS' : 'FAIL')."\n";
if ($failed !== []) {
    echo 'failed_checks='.implode(',', $failed)."\n";
}
echo "credentials_printed=no\n";
exit($failed === [] ? 0 : 1);
