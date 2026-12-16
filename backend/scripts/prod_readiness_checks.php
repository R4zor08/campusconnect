<?php

declare(strict_types=1);

$base = rtrim(getenv('E2E_BASE') ?: 'https://campusconnect-api-wjga.onrender.com/api/v1', '/');
$origin = getenv('E2E_ORIGIN') ?: 'https://razor-campusconnect.vercel.app';
$results = [];

function req(string $method, string $url, ?array $body = null, ?string $token = null, ?string $origin = null): array
{
    $ch = curl_init($url);
    $headers = ['Accept: application/json', 'Content-Type: application/json'];
    if ($token) {
        $headers[] = 'Authorization: Bearer '.$token;
    }
    if ($origin) {
        $headers[] = 'Origin: '.$origin;
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 120,
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body),
    ]);
    $raw = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hs = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $header = substr($raw, 0, $hs);
    $bodyRaw = substr($raw, $hs);
    $json = json_decode($bodyRaw, true);

    return [
        'code' => $code,
        'header' => $header,
        'json' => is_array($json) ? $json : [],
        'raw' => $bodyRaw,
    ];
}

function record(array &$results, string $id, bool $pass, string $detail): void
{
    $results[] = ['id' => $id, 'status' => $pass ? 'PASS' : 'FAIL', 'detail' => $detail];
    echo ($pass ? 'PASS' : 'FAIL')." {$id} — {$detail}\n";
}

// Health / cold-ish readiness
$t0 = microtime(true);
$up = req('GET', str_replace('/api/v1', '', $base).'/up');
$upMs = (int) ((microtime(true) - $t0) * 1000);
record($results, 'render_up', $up['code'] === 200, "http={$up['code']} latency_ms={$upMs}");

$health = req('GET', $base.'/health');
$commit = (string) ($health['json']['commit'] ?? '');
record($results, 'api_health', ($health['code'] === 200 && $commit !== ''), "commit={$commit}");

$ready = req('GET', $base.'/health/ready');
record($results, 'api_ready', $ready['code'] === 200 && ($ready['json']['database'] ?? '') === 'ok', 'database='.($ready['json']['database'] ?? 'n/a'));

// CORS
$opt = req('OPTIONS', $base.'/auth/login', null, null, $origin);
$cors = stripos($opt['header'], 'access-control-allow-origin: '.$origin) !== false;
record($results, 'cors_preflight', $opt['code'] >= 200 && $opt['code'] < 400 && $cors, 'origin='.$origin);

// Validation
$bad = req('POST', $base.'/auth/login', ['email' => 'not-an-email'], null, $origin);
record($results, 'login_validation_422', $bad['code'] === 422, 'http='.$bad['code']);

$badCred = req('POST', $base.'/auth/login', ['email' => 'nobody@example.com', 'password' => 'wrongpass'], null, $origin);
record($results, 'login_invalid_401', $badCred['code'] === 401, 'http='.$badCred['code']);

// Auth + authz with synthetic demo accounts
$stu = req('POST', $base.'/auth/login', [
    'email' => 'demo.student@campusconnect.test',
    'password' => 'DemoStudent!2026',
], null, $origin);
$stuTok = $stu['json']['data']['token'] ?? '';
record($results, 'demo_student_login', $stu['code'] === 200 && ($stu['json']['data']['user']['role'] ?? '') === 'student', 'role='.($stu['json']['data']['user']['role'] ?? ''));

$forbid = req('POST', $base.'/announcements', [
    'title' => 'x', 'body' => 'y', 'category' => 'Academic',
], $stuTok, $origin);
record($results, 'student_announcement_forbidden', $forbid['code'] === 403, 'http='.$forbid['code']);

$fac = req('POST', $base.'/auth/login', [
    'email' => 'demo.faculty@campusconnect.test',
    'password' => 'DemoFaculty!2026',
], null, $origin);
$facTok = $fac['json']['data']['token'] ?? '';
record($results, 'demo_faculty_login', $fac['code'] === 200, 'http='.$fac['code']);

$adm = req('POST', $base.'/auth/login', [
    'email' => 'demo.admin@campusconnect.test',
    'password' => 'DemoAdmin!2026',
], null, $origin);
$admTok = $adm['json']['data']['token'] ?? '';
record($results, 'demo_admin_login', $adm['code'] === 200, 'http='.$adm['code']);

// Token expiry / logout
$logout = req('POST', $base.'/auth/logout', null, $stuTok, $origin);
record($results, 'logout', $logout['code'] === 200 || $logout['code'] === 204, 'http='.$logout['code']);
$meAfter = req('GET', $base.'/auth/me', null, $stuTok, $origin);
record($results, 'token_revoked_401', $meAfter['code'] === 401, 'http='.$meAfter['code']);

// Faculty CRUD smoke + cleanup
$ann = req('POST', $base.'/announcements', [
    'title' => 'PRODREADINESS Announcement',
    'body' => 'Disposable',
    'category' => 'Academic',
    'priority' => 'low',
], $facTok, $origin);
$annId = (int) ($ann['json']['data']['id'] ?? 0);
record($results, 'faculty_create_announcement', $ann['code'] === 201 && $annId > 0, 'id='.$annId);
if ($annId > 0) {
    $del = req('DELETE', $base.'/announcements/'.$annId, null, $facTok, $origin);
    record($results, 'faculty_delete_announcement', $del['code'] === 200, 'http='.$del['code']);
}

$event = req('POST', $base.'/events', [
    'title' => 'PRODREADINESS Event',
    'description' => 'Disposable',
    'location' => 'Hall',
    'date' => date('Y-m-d', strtotime('+21 days')),
    'time_start' => '09:00',
    'time_end' => '10:00',
    'category' => 'Academic',
    'capacity' => 10,
], $facTok, $origin);
$eventId = (int) ($event['json']['data']['id'] ?? 0);
record($results, 'faculty_create_event', $event['code'] === 201 && $eventId > 0, 'id='.$eventId);
if ($eventId > 0) {
    // re-login student for RSVP
    $stu2 = req('POST', $base.'/auth/login', [
        'email' => 'demo.student@campusconnect.test',
        'password' => 'DemoStudent!2026',
    ], null, $origin);
    $stuTok2 = $stu2['json']['data']['token'] ?? '';
    $rsvp = req('POST', $base.'/events/'.$eventId.'/rsvp', null, $stuTok2, $origin);
    record($results, 'student_rsvp', $rsvp['code'] === 201, 'http='.$rsvp['code']);
    $cancel = req('DELETE', $base.'/events/'.$eventId.'/rsvp', null, $stuTok2, $origin);
    record($results, 'student_cancel_rsvp', $cancel['code'] === 200, 'http='.$cancel['code']);
    $edel = req('DELETE', $base.'/events/'.$eventId, null, $facTok, $origin);
    record($results, 'faculty_delete_event', $edel['code'] === 200, 'http='.$edel['code']);
}

$users = req('GET', $base.'/admin/users?role=faculty', null, $admTok, $origin);
record($results, 'admin_list_users', $users['code'] === 200 && isset($users['json']['data']['users']), 'http='.$users['code']);

$failCount = count(array_filter($results, static fn ($r) => $r['status'] === 'FAIL'));
echo 'prod_readiness_api_status='.($failCount === 0 ? 'PASS' : 'FAIL')." fail_count={$failCount}\n";
exit($failCount === 0 ? 0 : 1);
