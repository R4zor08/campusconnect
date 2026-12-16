<?php

declare(strict_types=1);

/**
 * Cross-role synthetic E2E against live Render API.
 * Creates disposable records and deletes them afterward.
 * Env: E2E_BASE (default Render), ROLE_* credentials.
 */

$base = rtrim(getenv('E2E_BASE') ?: 'https://campusconnect-api-wjga.onrender.com/api/v1', '/');

function httpJson(string $method, string $url, ?array $body = null, ?string $token = null): array
{
    $ch = curl_init($url);
    $headers = ['Accept: application/json', 'Content-Type: application/json'];
    if ($token) {
        $headers[] = 'Authorization: Bearer '.$token;
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 120,
        CURLOPT_CONNECTTIMEOUT => 30,
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body),
    ]);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode((string) $raw, true);

    return ['code' => $code, 'json' => is_array($json) ? $json : [], 'raw' => (string) $raw];
}

function assertOk(string $label, array $res, array $okCodes): void
{
    if (! in_array($res['code'], $okCodes, true)) {
        fwrite(STDERR, "FAIL {$label} http={$res['code']} body=".substr($res['raw'], 0, 300)."\n");
        exit(1);
    }
    echo "PASS {$label} http={$res['code']}\n";
}

$adminEmail = getenv('ROLE_ADMIN_EMAIL') ?: 'admin@university.edu';
$adminPass = getenv('ROLE_ADMIN_PASSWORD') ?: 'admin@2025';
$facEmail = getenv('ROLE_FACULTY_EMAIL') ?: 'msantos@university.edu';
$facPass = getenv('ROLE_FACULTY_PASSWORD') ?: 'faculty@2025';
$stuEmail = getenv('ROLE_STUDENT_EMAIL') ?: '';
$stuPass = getenv('ROLE_STUDENT_PASSWORD') ?: '';

$adminLogin = httpJson('POST', $base.'/auth/login', ['email' => $adminEmail, 'password' => $adminPass]);
assertOk('admin_login', $adminLogin, [200]);
$adminToken = $adminLogin['json']['data']['token'] ?? '';

$facLogin = httpJson('POST', $base.'/auth/login', ['email' => $facEmail, 'password' => $facPass]);
assertOk('faculty_login', $facLogin, [200]);
$facToken = $facLogin['json']['data']['token'] ?? '';
$facId = (int) ($facLogin['json']['data']['user']['id'] ?? 0);

if ($stuEmail === '' || $stuPass === '') {
    // Pick an active student from admin list.
    $users = httpJson('GET', $base.'/admin/users?role=student&is_active=1', null, $adminToken);
    assertOk('admin_list_students', $users, [200]);
    $student = $users['json']['data']['users'][0] ?? null;
    if (! $student) {
        fwrite(STDERR, "FAIL no_active_student_for_rsvp_test\n");
        exit(1);
    }
    // Cannot login without password — register a synthetic student instead.
    $synEmail = 'e2e_'.uniqid().'@example.com';
    $synPass = 'E2ePass123!';
    $reg = httpJson('POST', $base.'/auth/register', [
        'name' => 'E2E Student',
        'email' => $synEmail,
        'password' => $synPass,
        'password_confirmation' => $synPass,
        'student_id' => 'E2E-'.substr(uniqid(), -5),
    ]);
    assertOk('student_register', $reg, [201]);
    $stuToken = $reg['json']['data']['token'] ?? '';
    $stuId = (int) ($reg['json']['data']['user']['id'] ?? 0);
    $cleanupStudent = true;
} else {
    $stuLogin = httpJson('POST', $base.'/auth/login', ['email' => $stuEmail, 'password' => $stuPass]);
    assertOk('student_login', $stuLogin, [200]);
    $stuToken = $stuLogin['json']['data']['token'] ?? '';
    $stuId = (int) ($stuLogin['json']['data']['user']['id'] ?? 0);
    $cleanupStudent = false;
    $synEmail = $stuEmail;
}

// Faculty announcement
$ann = httpJson('POST', $base.'/announcements', [
    'title' => 'E2E Announcement '.uniqid(),
    'body' => 'Synthetic body',
    'category' => 'Academic',
    'priority' => 'low',
], $facToken);
assertOk('faculty_create_announcement', $ann, [201]);
$annId = (int) ($ann['json']['data']['id'] ?? 0);

// Student reads announcements
$annList = httpJson('GET', $base.'/announcements', null, $stuToken);
assertOk('student_list_announcements', $annList, [200]);

// Faculty event
$event = httpJson('POST', $base.'/events', [
    'title' => 'E2E Event '.uniqid(),
    'description' => 'Synthetic event',
    'location' => 'Hall A',
    'date' => date('Y-m-d', strtotime('+14 days')),
    'time_start' => '10:00',
    'time_end' => '11:00',
    'category' => 'Academic',
    'capacity' => 50,
    'is_free' => true,
], $facToken);
assertOk('faculty_create_event', $event, [201]);
$eventId = (int) ($event['json']['data']['id'] ?? 0);

$rsvp = httpJson('POST', $base.'/events/'.$eventId.'/rsvp', null, $stuToken);
assertOk('student_rsvp', $rsvp, [201]);
$cancel = httpJson('DELETE', $base.'/events/'.$eventId.'/rsvp', null, $stuToken);
assertOk('student_cancel_rsvp', $cancel, [200]);

// Schedule for student
$sched = httpJson('POST', $base.'/schedules', [
    'user_id' => $stuId,
    'subject_code' => 'E2E101',
    'subject_name' => 'E2E Subject',
    'instructor' => 'Prof E2E',
    'room' => 'R-E2E',
    'day' => 'Wednesday',
    'time_start' => '13:00',
    'time_end' => '14:00',
    'units' => 1,
], $facToken);
assertOk('faculty_create_schedule', $sched, [201]);
$schedId = (int) ($sched['json']['data']['id'] ?? 0);

$ownSched = httpJson('GET', $base.'/schedules', null, $stuToken);
assertOk('student_view_schedule', $ownSched, [200]);

// Chatbot
$chat = httpJson('POST', $base.'/chatbot', ['message' => 'hello campus'], $stuToken);
assertOk('student_chatbot', $chat, [200]);

// Admin: create pending faculty, activate, deactivate, delete via deactivate only (no delete API)
$pendingEmail = 'e2e_fac_'.uniqid().'@example.com';
$createFac = httpJson('POST', $base.'/admin/faculty', [
    'name' => 'E2E Pending Faculty',
    'email' => $pendingEmail,
], $adminToken);
assertOk('admin_create_faculty_pending', $createFac, [201]);
$pendingId = (int) ($createFac['json']['data']['user']['id'] ?? 0);
$tempPass = $createFac['json']['data']['temporary_password'] ?? '';

$denyLogin = httpJson('POST', $base.'/auth/login', [
    'email' => $pendingEmail,
    'password' => $tempPass,
]);
assertOk('pending_faculty_login_blocked', $denyLogin, [403]);

$activate = httpJson('PATCH', $base.'/admin/users/'.$pendingId, ['is_active' => true], $adminToken);
assertOk('admin_activate_faculty', $activate, [200]);

$allowLogin = httpJson('POST', $base.'/auth/login', [
    'email' => $pendingEmail,
    'password' => $tempPass,
]);
assertOk('activated_faculty_login', $allowLogin, [200]);

$deactivate = httpJson('PATCH', $base.'/admin/users/'.$pendingId, ['is_active' => false], $adminToken);
assertOk('admin_deactivate_faculty', $deactivate, [200]);

// Student cannot create announcement
$stuAnn = httpJson('POST', $base.'/announcements', [
    'title' => 'Nope',
    'body' => 'x',
    'category' => 'Academic',
], $stuToken);
assertOk('student_announcement_forbidden', $stuAnn, [403]);

// Cleanup synthetic content
httpJson('DELETE', $base.'/announcements/'.$annId, null, $facToken);
httpJson('DELETE', $base.'/events/'.$eventId, null, $facToken);
httpJson('DELETE', $base.'/schedules/'.$schedId, null, $facToken);

// Soft-cleanup: keep pending faculty deactivated; if we registered student, deactivate them.
if ($cleanupStudent && $stuId > 0) {
    httpJson('PATCH', $base.'/admin/users/'.$stuId, ['is_active' => false], $adminToken);
    echo "cleanup_student_deactivated id={$stuId}\n";
}
echo "cleanup_pending_faculty_deactivated id={$pendingId}\n";
echo "e2e_status=PASS\n";
