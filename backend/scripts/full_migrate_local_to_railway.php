<?php

/**
 * Full non-destructive merge: local campusconnect_db → Railway campusconnect_db.
 *
 * Usage:
 *   php scripts/full_migrate_local_to_railway.php --dry-run
 *   php scripts/full_migrate_local_to_railway.php --apply
 *
 * Skips: sessions, personal_access_tokens, cache*, jobs*, failed_jobs, job_batches,
 *        password_reset_tokens, migrations (schema already applied).
 * Never overwrites existing cloud rows matched by stable unique keys.
 * Stops with exit 3 if a conflict would require delete/overwrite.
 */

declare(strict_types=1);

$apply = in_array('--apply', $argv, true);
$dryRun = ! $apply || in_array('--dry-run', $argv, true);
if ($apply) {
    $dryRun = false;
}

function loadEnv(string $path): array
{
    $env = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $env[trim($k)] = trim(trim($v), "\"'");
    }

    return $env;
}

function makePdo(array $env, bool $ssl): PDO
{
    $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 120];
    if ($ssl) {
        $ca = $env['MYSQL_ATTR_SSL_CA'] ?? '';
        if ($ca === '' || ! is_readable($ca)) {
            $ca = dirname(__DIR__).'/certs/railway-mysql-ca.pem';
        }
        $opts[PDO::MYSQL_ATTR_SSL_CA] = $ca;
        $opts[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }

    return new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $env['DB_HOST'], (int) $env['DB_PORT'], $env['DB_DATABASE']),
        $env['DB_USERNAME'],
        $env['DB_PASSWORD'],
        $opts
    );
}

function backupDb(PDO $pdo, string $dir, string $label): string
{
    if (! is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $file = $dir.DIRECTORY_SEPARATOR.$label.'_'.gmdate('Ymd_His').'.sql';
    $fh = fopen($file, 'wb');
    fwrite($fh, "-- backup {$label} ".gmdate('c')."\nSET FOREIGN_KEY_CHECKS=0;\n");
    $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
    foreach ($tables as $t) {
        $table = $t[0];
        $create = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_ASSOC);
        fwrite($fh, "\nDROP TABLE IF EXISTS `{$table}`;\n".($create['Create Table'] ?? '').";\n\n");
        foreach ($pdo->query("SELECT * FROM `{$table}`") as $row) {
            $cols = array_map(static fn ($c) => '`'.$c.'`', array_keys($row));
            $vals = array_map(static fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row));
            fwrite($fh, 'INSERT INTO `'.$table.'` ('.implode(',', $cols).') VALUES ('.implode(',', $vals).");\n");
        }
    }
    fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
    fclose($fh);

    return $file;
}

function tableCount(PDO $pdo, string $table): int
{
    return (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
}

function maskEmail(string $email): string
{
    $p = explode('@', $email, 2);
    if (count($p) !== 2) {
        return '***';
    }

    return substr($p[0], 0, min(2, strlen($p[0]))).'***@'.$p[1];
}

$SKIP = [
    'sessions', 'personal_access_tokens', 'cache', 'cache_locks',
    'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens', 'migrations',
];

$BUSINESS = [
    'users', 'students', 'announcements', 'events', 'event_rsvps',
    'schedules', 'notifications', 'chatbot_messages',
];

$local = makePdo(loadEnv(dirname(__DIR__).'/.env'), false);
$rail = makePdo(loadEnv(dirname(__DIR__).'/.env.railway'), true);
$backupDir = dirname(__DIR__).'/storage/backups';

echo 'mode='.($dryRun ? 'DRY_RUN' : 'APPLY')."\n";
echo "Backing up LOCAL...\n";
$bLocal = backupDb($local, $backupDir, 'local');
echo 'backup_local='.basename($bLocal).' bytes='.filesize($bLocal)."\n";
echo "Backing up RAILWAY...\n";
$bRail = backupDb($rail, $backupDir, 'railway');
echo 'backup_railway='.basename($bRail).' bytes='.filesize($bRail)."\n";

echo "== inventory ==\n";
foreach ($BUSINESS as $t) {
    echo "table={$t} local=".tableCount($local, $t).' railway='.tableCount($rail, $t)."\n";
}
foreach ($SKIP as $t) {
    try {
        echo "skip_table={$t} local=".tableCount($local, $t).' railway='.tableCount($rail, $t)."\n";
    } catch (Throwable) {
        echo "skip_table={$t} absent\n";
    }
}

// --- Conflict detection for users (email) ---
$hardConflicts = [];
$localUsers = $local->query('SELECT * FROM users')->fetchAll(PDO::FETCH_ASSOC);
$railUsersByEmail = [];
foreach ($rail->query('SELECT * FROM users') as $u) {
    $railUsersByEmail[strtolower($u['email'])] = $u;
}

$userIdMap = []; // local_id => railway_id
$usersInsert = 0;
$usersSkipSame = 0;
$usersConflict = 0;

foreach ($localUsers as $lu) {
    $email = strtolower($lu['email']);
    if (! isset($railUsersByEmail[$email])) {
        $usersInsert++;
        continue;
    }
    $ru = $railUsersByEmail[$email];
    $userIdMap[(int) $lu['id']] = (int) $ru['id'];
    // Same email: compare non-destructive fields. Password/role/name differences = conflict requiring decision.
    $diffs = [];
    foreach (['password', 'role', 'name', 'student_id'] as $f) {
        if ((string) ($lu[$f] ?? '') !== (string) ($ru[$f] ?? '')) {
            $diffs[] = $f;
        }
    }
    if ($diffs === []) {
        $usersSkipSame++;
    } else {
        // Existing cloud record kept; local not overwritten — soft conflict (report, keep cloud).
        $usersConflict++;
        $hardConflicts[] = [
            'table' => 'users',
            'key' => maskEmail($lu['email']),
            'diffs' => $diffs,
            'resolution' => 'keep_railway_skip_local',
        ];
    }
}

// students unique: email, student_number
$studentsInsert = 0;
$studentsSkip = 0;
$studentsConflict = 0;
foreach ($local->query('SELECT * FROM students') as $ls) {
    $dup = $rail->prepare('SELECT * FROM students WHERE email = ? LIMIT 1');
    $dup->execute([$ls['email']]);
    $rs = $dup->fetch(PDO::FETCH_ASSOC);
    if (! $rs) {
        if ($ls['student_number']) {
            $dup2 = $rail->prepare('SELECT id FROM students WHERE student_number = ? LIMIT 1');
            $dup2->execute([$ls['student_number']]);
            if ($dup2->fetchColumn()) {
                // Different email, same student_number — keep Railway row; skip local (no overwrite).
                $studentsConflict++;
                $hardConflicts[] = [
                    'table' => 'students',
                    'key' => 'student_number_collision',
                    'diffs' => ['student_number'],
                    'resolution' => 'keep_railway_skip_local',
                ];
                continue;
            }
        }
        $studentsInsert++;
        continue;
    }
    $diffs = [];
    foreach (['name', 'course', 'year_level', 'student_number'] as $f) {
        if ((string) ($ls[$f] ?? '') !== (string) ($rs[$f] ?? '')) {
            $diffs[] = $f;
        }
    }
    if ($diffs === []) {
        $studentsSkip++;
    } else {
        $studentsConflict++;
        $hardConflicts[] = [
            'table' => 'students',
            'key' => maskEmail($ls['email']),
            'diffs' => $diffs,
            'resolution' => 'keep_railway_skip_local',
        ];
    }
}

echo "== dry_run_summary ==\n";
echo "users_insert={$usersInsert} users_identical={$usersSkipSame} users_soft_conflict={$usersConflict}\n";
echo "students_insert={$studentsInsert} students_identical={$studentsSkip} students_soft_conflict={$studentsConflict}\n";
echo 'soft_conflicts='.count($hardConflicts)."\n";
foreach ($hardConflicts as $c) {
    echo 'conflict table='.$c['table'].' key='.$c['key'].' diffs='.implode(',', $c['diffs']).' resolution='.$c['resolution']."\n";
}

// Stop only if a conflict still requires delete/overwrite (none of the soft keep_railway paths).
$mustStop = false;
foreach ($hardConflicts as $c) {
    if (($c['resolution'] ?? '') === 'stop_required_if_apply_would_overwrite') {
        $mustStop = true;
    }
}
if ($mustStop) {
    echo "migrate_status=STOP conflict_requires_manual_decision\n";
    exit(3);
}
echo "conflicts_resolved_by_keeping_railway=".count(array_filter($hardConflicts, static fn ($c) => ($c['resolution'] ?? '') === 'keep_railway_skip_local'))."\n";

if ($dryRun) {
    echo "migrate_status=DRY_RUN_OK ready_to_apply\n";
    exit(0);
}

// ---------- APPLY ----------
$rail->beginTransaction();
try {
    // 1) Users (insert missing only)
    foreach ($localUsers as $lu) {
        $email = strtolower($lu['email']);
        if (isset($railUsersByEmail[$email])) {
            continue;
        }
        $rail->prepare(
            'INSERT INTO users (name, email, email_verified_at, password, student_id, role, profile_photo, remember_token, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $lu['name'], $lu['email'], $lu['email_verified_at'], $lu['password'], $lu['student_id'],
            $lu['role'], $lu['profile_photo'], $lu['remember_token'], $lu['created_at'], $lu['updated_at'],
        ]);
        $userIdMap[(int) $lu['id']] = (int) $rail->lastInsertId();
        echo 'inserted_user role='.$lu['role'].' email='.maskEmail($lu['email'])."\n";
    }

    // Refresh map for all local users
    foreach ($localUsers as $lu) {
        if (isset($userIdMap[(int) $lu['id']])) {
            continue;
        }
        $st = $rail->prepare('SELECT id FROM users WHERE email = ?');
        $st->execute([$lu['email']]);
        $userIdMap[(int) $lu['id']] = (int) $st->fetchColumn();
    }

    // 2) students CRUD (no user FK)
    $insStudents = 0;
    foreach ($local->query('SELECT * FROM students') as $ls) {
        $dup = $rail->prepare('SELECT id FROM students WHERE email = ?');
        $dup->execute([$ls['email']]);
        if ($dup->fetchColumn()) {
            continue;
        }
        if ($ls['student_number']) {
            $dup2 = $rail->prepare('SELECT id FROM students WHERE student_number = ?');
            $dup2->execute([$ls['student_number']]);
            if ($dup2->fetchColumn()) {
                continue;
            }
        }
        $rail->prepare(
            'INSERT INTO students (name, email, course, year_level, student_number, created_at, updated_at) VALUES (?,?,?,?,?,?,?)'
        )->execute([
            $ls['name'], $ls['email'], $ls['course'], $ls['year_level'], $ls['student_number'],
            $ls['created_at'], $ls['updated_at'],
        ]);
        $insStudents++;
    }
    echo "inserted_students={$insStudents}\n";

    // 3) announcements
    $eventIdMap = [];
    $ann = 0;
    foreach ($local->query('SELECT * FROM announcements') as $row) {
        $lid = (int) $row['user_id'];
        if (! isset($userIdMap[$lid])) {
            continue;
        }
        $cid = $userIdMap[$lid];
        $dup = $rail->prepare('SELECT id FROM announcements WHERE user_id=? AND title=? AND created_at=?');
        $dup->execute([$cid, $row['title'], $row['created_at']]);
        if ($dup->fetchColumn()) {
            continue;
        }
        $rail->prepare(
            'INSERT INTO announcements (user_id,title,body,category,priority,is_pinned,image_url,expires_at,created_at,updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $cid, $row['title'], $row['body'], $row['category'], $row['priority'], $row['is_pinned'],
            $row['image_url'], $row['expires_at'], $row['created_at'], $row['updated_at'],
        ]);
        $ann++;
    }
    echo "inserted_announcements={$ann}\n";

    // 4) events
    $ev = 0;
    foreach ($local->query('SELECT * FROM events') as $row) {
        $lid = (int) $row['user_id'];
        if (! isset($userIdMap[$lid])) {
            continue;
        }
        $cid = $userIdMap[$lid];
        $dup = $rail->prepare('SELECT id FROM events WHERE user_id=? AND title=? AND date=?');
        $dup->execute([$cid, $row['title'], $row['date']]);
        $ex = $dup->fetchColumn();
        if ($ex) {
            $eventIdMap[(int) $row['id']] = (int) $ex;
            continue;
        }
        $rail->prepare(
            'INSERT INTO events (user_id,title,description,date,time_start,time_end,location,category,status,capacity,is_free,contact_email,image_url,registration_deadline,created_at,updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $cid, $row['title'], $row['description'], $row['date'], $row['time_start'], $row['time_end'],
            $row['location'], $row['category'], $row['status'], $row['capacity'], $row['is_free'],
            $row['contact_email'], $row['image_url'], $row['registration_deadline'], $row['created_at'], $row['updated_at'],
        ]);
        $eventIdMap[(int) $row['id']] = (int) $rail->lastInsertId();
        $ev++;
    }
    echo "inserted_events={$ev}\n";

    // 5) schedules
    $sch = 0;
    foreach ($local->query('SELECT * FROM schedules') as $row) {
        $lid = (int) $row['user_id'];
        if (! isset($userIdMap[$lid])) {
            continue;
        }
        $cid = $userIdMap[$lid];
        $dup = $rail->prepare('SELECT id FROM schedules WHERE user_id=? AND subject_code=? AND day=? AND time_start=?');
        $dup->execute([$cid, $row['subject_code'], $row['day'], $row['time_start']]);
        if ($dup->fetchColumn()) {
            continue;
        }
        $rail->prepare(
            'INSERT INTO schedules (user_id,subject_code,subject_name,instructor,room,day,time_start,time_end,units,section,type,semester,school_year,created_at,updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $cid, $row['subject_code'], $row['subject_name'], $row['instructor'], $row['room'], $row['day'],
            $row['time_start'], $row['time_end'], $row['units'], $row['section'], $row['type'],
            $row['semester'], $row['school_year'], $row['created_at'], $row['updated_at'],
        ]);
        $sch++;
    }
    echo "inserted_schedules={$sch}\n";

    // 6) notifications
    $not = 0;
    foreach ($local->query('SELECT * FROM notifications') as $row) {
        $lid = (int) $row['user_id'];
        if (! isset($userIdMap[$lid])) {
            continue;
        }
        $cid = $userIdMap[$lid];
        $dup = $rail->prepare('SELECT id FROM notifications WHERE user_id=? AND title=? AND created_at=?');
        $dup->execute([$cid, $row['title'], $row['created_at']]);
        if ($dup->fetchColumn()) {
            continue;
        }
        $rail->prepare(
            'INSERT INTO notifications (user_id,title,message,type,icon,is_read,read_at,action_url,created_at,updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $cid, $row['title'], $row['message'], $row['type'], $row['icon'], $row['is_read'],
            $row['read_at'], $row['action_url'], $row['created_at'], $row['updated_at'],
        ]);
        $not++;
    }
    echo "inserted_notifications={$not}\n";

    // 7) event_rsvps
    $rsvp = 0;
    foreach ($local->query('SELECT * FROM event_rsvps') as $row) {
        $lid = (int) $row['user_id'];
        $leid = (int) $row['event_id'];
        if (! isset($userIdMap[$lid]) || ! isset($eventIdMap[$leid])) {
            continue;
        }
        $cid = $userIdMap[$lid];
        $ceid = $eventIdMap[$leid];
        $dup = $rail->prepare('SELECT id FROM event_rsvps WHERE user_id=? AND event_id=?');
        $dup->execute([$cid, $ceid]);
        if ($dup->fetchColumn()) {
            continue;
        }
        $rail->prepare(
            'INSERT INTO event_rsvps (user_id,event_id,status,rsvp_at,created_at,updated_at) VALUES (?,?,?,?,?,?)'
        )->execute([
            $cid, $ceid, $row['status'], $row['rsvp_at'] ?? $row['created_at'], $row['created_at'], $row['updated_at'],
        ]);
        $rsvp++;
    }
    echo "inserted_event_rsvps={$rsvp}\n";

    // 8) chatbot_messages
    $chat = 0;
    foreach ($local->query('SELECT * FROM chatbot_messages') as $row) {
        $lid = (int) $row['user_id'];
        if (! isset($userIdMap[$lid])) {
            continue;
        }
        $cid = $userIdMap[$lid];
        $dup = $rail->prepare('SELECT id FROM chatbot_messages WHERE user_id=? AND created_at=? AND message=?');
        $msg = $row['message'] ?? $row['content'] ?? '';
        $dup->execute([$cid, $row['created_at'], $msg]);
        if ($dup->fetchColumn()) {
            continue;
        }
        // Discover columns
        $cols = $rail->query("SHOW COLUMNS FROM chatbot_messages")->fetchAll(PDO::FETCH_COLUMN);
        $data = [];
        foreach ($cols as $c) {
            if ($c === 'id') {
                continue;
            }
            if ($c === 'user_id') {
                $data[$c] = $cid;
            } elseif (array_key_exists($c, $row)) {
                $data[$c] = $row[$c];
            }
        }
        if ($data === []) {
            continue;
        }
        $cnames = array_keys($data);
        $placeholders = implode(',', array_fill(0, count($cnames), '?'));
        $rail->prepare('INSERT INTO chatbot_messages (`'.implode('`,`', $cnames).'`) VALUES ('.$placeholders.')')
            ->execute(array_values($data));
        $chat++;
    }
    echo "inserted_chatbot_messages={$chat}\n";

    $rail->commit();

    echo "== post_counts ==\n";
    foreach ($BUSINESS as $t) {
        echo "table={$t} railway=".tableCount($rail, $t)."\n";
    }
    echo "migrate_status=PASS\n";
} catch (Throwable $e) {
    $rail->rollBack();
    echo 'migrate_status=FAIL error='.preg_replace('/password=[^;\s]+/i', 'password=***', $e->getMessage())."\n";
    exit(1);
}
