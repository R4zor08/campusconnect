<?php

/**
 * Backup Railway, then upsert authorized role accounts from local DB.
 * Never overwrites existing cloud users (matched by email). No secrets printed.
 *
 * Usage: php scripts/migrate_role_accounts.php
 */

declare(strict_types=1);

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
        $k = trim($k);
        $v = trim($v);
        if ((str_starts_with($v, '"') && str_ends_with($v, '"')) || (str_starts_with($v, "'") && str_ends_with($v, "'"))) {
            $v = substr($v, 1, -1);
        }
        $env[$k] = $v;
    }

    return $env;
}

function pdoFrom(array $env, bool $ssl = false): PDO
{
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 60,
    ];
    if ($ssl) {
        $ca = $env['MYSQL_ATTR_SSL_CA'] ?? '';
        if ($ca === '' || ! is_readable($ca)) {
            $bundled = dirname(__DIR__).'/certs/railway-mysql-ca.pem';
            if (is_readable($bundled)) {
                $ca = $bundled;
            }
        }
        $opts[PDO::MYSQL_ATTR_SSL_CA] = $ca;
        $opts[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }

    return new PDO(
        sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $env['DB_HOST'],
            (int) $env['DB_PORT'],
            $env['DB_DATABASE']
        ),
        $env['DB_USERNAME'],
        $env['DB_PASSWORD'],
        $opts
    );
}

function maskEmail(string $email): string
{
    $parts = explode('@', $email, 2);
    if (count($parts) !== 2) {
        return '***';
    }
    $local = $parts[0];
    $keep = min(2, strlen($local));

    return substr($local, 0, $keep).str_repeat('*', max(3, strlen($local) - $keep)).'@'.$parts[1];
}

function backupRailway(PDO $rail, string $dir): string
{
    if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
        throw new RuntimeException("Cannot create backup dir {$dir}");
    }
    $stamp = gmdate('Ymd_His');
    $file = $dir.DIRECTORY_SEPARATOR."railway_backup_{$stamp}.sql";
    $fh = fopen($file, 'wb');
    if ($fh === false) {
        throw new RuntimeException('Cannot open backup file');
    }
    fwrite($fh, "-- CampusConnect Railway backup {$stamp} UTC\nSET FOREIGN_KEY_CHECKS=0;\n\n");

    $tables = $rail->query('SHOW FULL TABLES WHERE Table_type = \'BASE TABLE\'')->fetchAll(PDO::FETCH_NUM);
    foreach ($tables as $t) {
        $table = $t[0];
        fwrite($fh, "\n-- table `{$table}`\n");
        $create = $rail->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_ASSOC);
        $createSql = $create['Create Table'] ?? null;
        if ($createSql) {
            fwrite($fh, "DROP TABLE IF EXISTS `{$table}`;\n{$createSql};\n\n");
        }
        $rows = $rail->query("SELECT * FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $cols = array_map(static fn ($c) => '`'.str_replace('`', '``', $c).'`', array_keys($row));
            $vals = [];
            foreach ($row as $v) {
                if ($v === null) {
                    $vals[] = 'NULL';
                } else {
                    $vals[] = $rail->quote((string) $v);
                }
            }
            fwrite($fh, 'INSERT INTO `'.$table.'` ('.implode(',', $cols).') VALUES ('.implode(',', $vals).");\n");
        }
        echo "backup_table={$table} rows=".count($rows)."\n";
    }
    fwrite($fh, "\nSET FOREIGN_KEY_CHECKS=1;\n");
    fclose($fh);

    return $file;
}

/** Authorized role accounts — emails from env only (never hardcode secrets). */
$targetEmails = array_values(array_filter([
    getenv('ROLE_STUDENT_EMAIL') ?: '',
    getenv('ROLE_FACULTY_EMAIL') ?: '',
    getenv('ROLE_ADMIN_EMAIL') ?: '',
]));
if (count($targetEmails) < 3) {
    fwrite(STDERR, "Set ROLE_STUDENT_EMAIL, ROLE_FACULTY_EMAIL, ROLE_ADMIN_EMAIL\n");
    exit(2);
}

$localEnv = loadEnv(dirname(__DIR__).'/.env');
$railEnv = loadEnv(dirname(__DIR__).'/.env.railway');
$local = pdoFrom($localEnv, false);
$rail = pdoFrom($railEnv, true);

$backupDir = dirname(__DIR__).'/storage/backups';
echo "Backing up Railway...\n";
$backupFile = backupRailway($rail, $backupDir);
echo 'backup_file='.basename($backupFile).' bytes='.filesize($backupFile)."\n";

$idMap = []; // local_user_id => railway_user_id
$migrated = [];
$skipped = [];

$rail->beginTransaction();
try {
    foreach ($targetEmails as $email) {
        $stmt = $local->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (! $user) {
            echo 'local_missing='.maskEmail($email)."\n";
            continue;
        }

        $exists = $rail->prepare('SELECT id, role FROM users WHERE email = ? LIMIT 1');
        $exists->execute([$email]);
        $cloud = $exists->fetch(PDO::FETCH_ASSOC);
        if ($cloud) {
            $idMap[(int) $user['id']] = (int) $cloud['id'];
            $skipped[] = [
                'role' => $user['role'],
                'email' => maskEmail($email),
                'reason' => 'already_exists',
                'cloud_id' => (int) $cloud['id'],
            ];
            echo 'skip_existing role='.$user['role'].' email='.maskEmail($email)."\n";
            continue;
        }

        $ins = $rail->prepare(
            'INSERT INTO users (name, email, email_verified_at, password, student_id, role, profile_photo, remember_token, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $user['name'],
            $user['email'],
            $user['email_verified_at'],
            $user['password'], // bcrypt hash — never printed
            $user['student_id'],
            $user['role'],
            $user['profile_photo'],
            $user['remember_token'],
            $user['created_at'],
            $user['updated_at'],
        ]);
        $newId = (int) $rail->lastInsertId();
        $idMap[(int) $user['id']] = $newId;
        $migrated[] = [
            'role' => $user['role'],
            'email' => maskEmail($email),
            'local_id' => (int) $user['id'],
            'cloud_id' => $newId,
            'has_student_id' => ($user['student_id'] ?? '') !== '',
            'has_profile_photo' => ($user['profile_photo'] ?? '') !== '',
        ];
        echo 'migrated_user role='.$user['role'].' email='.maskEmail($email)." cloud_id={$newId}\n";
    }

    // FK content owned by migrated/mapped users (skip duplicates by natural keys).
    $fkStats = ['announcements' => 0, 'events' => 0, 'schedules' => 0, 'notifications' => 0, 'event_rsvps' => 0, 'students_crud' => 0];
    $eventIdMap = [];

    foreach ($idMap as $localId => $cloudId) {
        $rows = $local->prepare('SELECT * FROM announcements WHERE user_id = ?');
        $rows->execute([$localId]);
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $dup = $rail->prepare('SELECT id FROM announcements WHERE user_id = ? AND title = ? AND created_at = ? LIMIT 1');
            $dup->execute([$cloudId, $row['title'], $row['created_at']]);
            if ($dup->fetchColumn()) {
                continue;
            }
            $rail->prepare(
                'INSERT INTO announcements (user_id, title, body, category, priority, is_pinned, image_url, expires_at, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $cloudId, $row['title'], $row['body'], $row['category'], $row['priority'],
                $row['is_pinned'], $row['image_url'], $row['expires_at'], $row['created_at'], $row['updated_at'],
            ]);
            $fkStats['announcements']++;
        }

        $rows = $local->prepare('SELECT * FROM events WHERE user_id = ?');
        $rows->execute([$localId]);
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $dup = $rail->prepare('SELECT id FROM events WHERE user_id = ? AND title = ? AND date = ? LIMIT 1');
            $dup->execute([$cloudId, $row['title'], $row['date']]);
            $existing = $dup->fetchColumn();
            if ($existing) {
                $eventIdMap[(int) $row['id']] = (int) $existing;
                continue;
            }
            $rail->prepare(
                'INSERT INTO events (user_id, title, description, date, time_start, time_end, location, category, status, capacity, is_free, contact_email, image_url, registration_deadline, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $cloudId, $row['title'], $row['description'], $row['date'], $row['time_start'], $row['time_end'],
                $row['location'], $row['category'], $row['status'], $row['capacity'], $row['is_free'],
                $row['contact_email'], $row['image_url'], $row['registration_deadline'], $row['created_at'], $row['updated_at'],
            ]);
            $eventIdMap[(int) $row['id']] = (int) $rail->lastInsertId();
            $fkStats['events']++;
        }

        $rows = $local->prepare('SELECT * FROM schedules WHERE user_id = ?');
        $rows->execute([$localId]);
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $dup = $rail->prepare('SELECT id FROM schedules WHERE user_id = ? AND subject_code = ? AND day = ? AND time_start = ? LIMIT 1');
            $dup->execute([$cloudId, $row['subject_code'], $row['day'], $row['time_start']]);
            if ($dup->fetchColumn()) {
                continue;
            }
            $rail->prepare(
                'INSERT INTO schedules (user_id, subject_code, subject_name, instructor, room, day, time_start, time_end, units, section, type, semester, school_year, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $cloudId, $row['subject_code'], $row['subject_name'], $row['instructor'], $row['room'], $row['day'],
                $row['time_start'], $row['time_end'], $row['units'], $row['section'], $row['type'],
                $row['semester'], $row['school_year'], $row['created_at'], $row['updated_at'],
            ]);
            $fkStats['schedules']++;
        }

        $rows = $local->prepare('SELECT * FROM notifications WHERE user_id = ?');
        $rows->execute([$localId]);
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $dup = $rail->prepare('SELECT id FROM notifications WHERE user_id = ? AND title = ? AND created_at = ? LIMIT 1');
            $dup->execute([$cloudId, $row['title'], $row['created_at']]);
            if ($dup->fetchColumn()) {
                continue;
            }
            $rail->prepare(
                'INSERT INTO notifications (user_id, title, message, type, icon, is_read, read_at, action_url, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $cloudId, $row['title'], $row['message'], $row['type'], $row['icon'],
                $row['is_read'], $row['read_at'], $row['action_url'], $row['created_at'], $row['updated_at'],
            ]);
            $fkStats['notifications']++;
        }
    }

    // RSVPs after all events are mapped for authorized users.
    foreach ($idMap as $localId => $cloudId) {
        $rows = $local->prepare('SELECT * FROM event_rsvps WHERE user_id = ?');
        $rows->execute([$localId]);
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $localEventId = (int) $row['event_id'];
            if (! isset($eventIdMap[$localEventId])) {
                $ev = $local->prepare('SELECT title, date FROM events WHERE id = ?');
                $ev->execute([$localEventId]);
                $evRow = $ev->fetch(PDO::FETCH_ASSOC);
                if (! $evRow) {
                    continue;
                }
                $find = $rail->prepare('SELECT id FROM events WHERE title = ? AND date = ? LIMIT 1');
                $find->execute([$evRow['title'], $evRow['date']]);
                $cloudEventId = $find->fetchColumn();
                if (! $cloudEventId) {
                    continue;
                }
            } else {
                $cloudEventId = $eventIdMap[$localEventId];
            }
            $dup = $rail->prepare('SELECT id FROM event_rsvps WHERE user_id = ? AND event_id = ? LIMIT 1');
            $dup->execute([$cloudId, $cloudEventId]);
            if ($dup->fetchColumn()) {
                continue;
            }
            $rail->prepare(
                'INSERT INTO event_rsvps (user_id, event_id, status, rsvp_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([
                $cloudId, $cloudEventId, $row['status'] ?? 'confirmed',
                $row['rsvp_at'] ?? $row['created_at'], $row['created_at'], $row['updated_at'],
            ]);
            $fkStats['event_rsvps']++;
        }
    }

    // Module-15 students CRUD rows matching authorized student email (no user_id FK).
    foreach ($targetEmails as $email) {
        $s = $local->prepare('SELECT * FROM students WHERE email = ? LIMIT 1');
        $s->execute([$email]);
        $student = $s->fetch(PDO::FETCH_ASSOC);
        if (! $student) {
            continue;
        }
        $dup = $rail->prepare('SELECT id FROM students WHERE email = ? LIMIT 1');
        $dup->execute([$email]);
        if ($dup->fetchColumn()) {
            continue;
        }
        $rail->prepare(
            'INSERT INTO students (name, email, course, year_level, student_number, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $student['name'], $student['email'], $student['course'], $student['year_level'],
            $student['student_number'], $student['created_at'], $student['updated_at'],
        ]);
        $fkStats['students_crud']++;
    }

    $rail->commit();
    echo 'fk_inserted='.json_encode($fkStats)."\n";
    echo 'migrated_count='.count($migrated).' skipped_count='.count($skipped)."\n";
    echo "migrate_status=PASS\n";
} catch (Throwable $e) {
    $rail->rollBack();
    echo 'migrate_status=FAIL error='.preg_replace('/password=[^;\s]+/i', 'password=***', $e->getMessage())."\n";
    exit(1);
}
