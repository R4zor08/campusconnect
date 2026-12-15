<?php

/**
 * Capture Railway MySQL auto-generated CA from a live TLS handshake (SSLRequest).
 * Writes storage/app/railway_tls/railway-mysql-ca.pem for MYSQL_ATTR_SSL_CA.
 * Does not print credentials. Re-run if Railway rotates MySQL certificates.
 */

declare(strict_types=1);

$envFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env.railway';
$env = [];
foreach (file($envFile, FILE_IGNORE_NEW_LINES) as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
        continue;
    }
    [$k, $v] = explode('=', $line, 2);
    $env[trim($k)] = trim($v);
}

$host = $env['RAILWAY_MYSQL_PROXY_HOST'] ?? 'interchange.proxy.rlwy.net';
$port = (int) ($env['RAILWAY_MYSQL_PROXY_PORT'] ?? ($env['DB_PORT'] ?? 0));
if ($port <= 0) {
    fwrite(STDERR, "status=FAIL reason=missing_port\n");
    exit(1);
}

$ctx = stream_context_create([
    'ssl' => [
        'capture_peer_cert' => true,
        'capture_peer_cert_chain' => true,
        'verify_peer' => false,
        'verify_peer_name' => false,
        'allow_self_signed' => true,
        'SNI_enabled' => true,
    ],
]);

$errno = 0;
$errstr = '';
$fp = stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx);
if ($fp === false) {
    fwrite(STDERR, "status=FAIL reason=tcp_connect\n");
    exit(1);
}
stream_set_timeout($fp, 20);

$lenData = fread($fp, 4);
$payloadLen = unpack('V', substr($lenData, 0, 3) . "\x00")[1];
$seq = ord($lenData[3]);
$payload = fread($fp, $payloadLen);

$capabilities = 0x800 | 0x200 | 0x8000 | 0x80000 | 0x8 | 0x1000000;
$body = pack('V', $capabilities) . pack('V', 16777215) . chr(45) . str_repeat("\0", 23);
$packet = substr(pack('V', strlen($body)), 0, 3) . chr(($seq + 1) & 0xFF) . $body;
fwrite($fp, $packet);

if (stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
    fwrite(STDERR, "status=FAIL reason=tls_enable\n");
    exit(1);
}

$params = stream_context_get_params($fp);
$chain = $params['options']['ssl']['peer_certificate_chain'] ?? [];
if ($chain === []) {
    fwrite(STDERR, "status=FAIL reason=empty_chain\n");
    exit(1);
}

$outDir = dirname(__DIR__) . '/storage/app/railway_tls';
if (! is_dir($outDir)) {
    mkdir($outDir, 0755, true);
}

$caCert = $chain[count($chain) - 1];
openssl_x509_export($caCert, $caPem);
$caPath = $outDir . '/railway-mysql-ca.pem';
file_put_contents($caPath, $caPem);

$leaf = $params['options']['ssl']['peer_certificate'] ?? null;
if ($leaf) {
    openssl_x509_export($leaf, $leafPem);
    file_put_contents($outDir . '/railway-mysql-server.pem', $leafPem);
    $parsed = openssl_x509_parse($leaf);
    echo 'server_cn=' . ($parsed['subject']['CN'] ?? '') . PHP_EOL;
}

// Mirror to a space-free path for dotenv/PDO on Windows.
$mirror = 'C:/laragon/tmp/railway-mysql-ca.pem';
if (is_dir('C:/laragon/tmp') || @mkdir('C:/laragon/tmp', 0755, true)) {
    file_put_contents($mirror, $caPem);
    echo 'ca_mirror=' . $mirror . PHP_EOL;
}

echo 'ca_path=' . $caPath . PHP_EOL;
echo 'status=OK' . PHP_EOL;
fclose($fp);
exit(0);
