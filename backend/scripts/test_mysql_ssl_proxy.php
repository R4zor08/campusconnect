<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$ca = $root.'/certs/railway-mysql-ca.pem';
$cn = 'MySQL_Server_9.7.4_Auto_Generated_Server_Certificate';
$port = 3307;
$readyFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'campusconnect_mysql_proxy_'.$port.'.ready';
@unlink($readyFile);

$cmd = sprintf(
    'php %s 127.0.0.1 %d interchange.proxy.rlwy.net 22639 %s %s',
    escapeshellarg($root.'/docker/mysql_ssl_proxy.php'),
    $port,
    escapeshellarg($ca),
    escapeshellarg($cn)
);

$envFile = $root.'/.env.railway';
$env = [];
foreach (file($envFile, FILE_IGNORE_NEW_LINES) as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
        continue;
    }
    [$k, $v] = explode('=', $line, 2);
    $env[trim($k)] = trim($v);
}

$childEnv = [];
foreach (array_merge($_ENV, [
    'DB_USERNAME' => $env['DB_USERNAME'],
    'DB_PASSWORD' => $env['DB_PASSWORD'],
    'DB_DATABASE' => $env['DB_DATABASE'],
]) as $k => $v) {
    if (is_string($v) || is_numeric($v)) {
        $childEnv[(string) $k] = (string) $v;
    }
}
foreach (['PATH', 'SystemRoot', 'TEMP', 'TMP', 'USERPROFILE', 'HOMEDRIVE', 'HOMEPATH'] as $keep) {
    $val = getenv($keep);
    if ($val !== false) {
        $childEnv[$keep] = $val;
    }
}

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['file', $root.'/storage/logs/proxy_test.out', 'w'],
    2 => ['file', $root.'/storage/logs/proxy_test.err', 'w'],
];
$proc = proc_open($cmd, $descriptors, $pipes, $root, $childEnv);
if (! is_resource($proc)) {
    fwrite(STDERR, "status=FAIL reason=proc_open\n");
    exit(1);
}
fclose($pipes[0]);

$ready = false;
for ($i = 0; $i < 50; $i++) {
    if (is_file($readyFile)) {
        $ready = true;
        break;
    }
    usleep(100000);
}
if (! $ready) {
    proc_terminate($proc);
    echo "status=FAIL reason=proxy_not_listening\n";
    echo @file_get_contents($root.'/storage/logs/proxy_test.err');
    exit(1);
}

try {
    $pdo = new PDO(
        sprintf('mysql:host=127.0.0.1;port=%d;dbname=%s;charset=utf8mb4', $port, $env['DB_DATABASE']),
        $env['DB_USERNAME'],
        $env['DB_PASSWORD'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 30]
    );
    $row = $pdo->query('select 1 as ok')->fetch(PDO::FETCH_ASSOC);
    echo 'status=OK ok='.$row['ok'].PHP_EOL;
    echo 'db='.$env['DB_DATABASE'].PHP_EOL;
} catch (Throwable $e) {
    echo 'status=FAIL reason=pdo'.PHP_EOL;
    echo 'error='.preg_replace('/password=[^;\s]+/i', 'password=***', $e->getMessage()).PHP_EOL;
    echo @file_get_contents($root.'/storage/logs/proxy_test.err');
    proc_terminate($proc);
    exit(1);
}

proc_terminate($proc);
@unlink($readyFile);
exit(0);
