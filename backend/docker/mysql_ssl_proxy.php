<?php

/**
 * MySQL TLS offload proxy for Railway on Render.
 *
 * - Upstream: MySQL SSLRequest + TLS with CA + peer_name=cert CN, then auth.
 * - Local: cleartext MySQL server handshake for Laravel/PDO on 127.0.0.1.
 * - Post-auth: raw packet relay (each COM_* resets sequence independently).
 *
 * Env (optional, for upstream auth): DB_USERNAME, DB_PASSWORD, DB_DATABASE
 */

declare(strict_types=1);

$listenHost = $argv[1] ?? '127.0.0.1';
$listenPort = (int) ($argv[2] ?? 3307);
$upstreamHost = $argv[3] ?? 'interchange.proxy.rlwy.net';
$upstreamPort = (int) ($argv[4] ?? 22639);
$caFile = $argv[5] ?? '/var/www/html/certs/railway-mysql-ca.pem';
$certCn = $argv[6] ?? 'MySQL_Server_9.7.4_Auto_Generated_Server_Certificate';

const CLIENT_LONG_PASSWORD = 0x0001;
const CLIENT_FOUND_ROWS = 0x0002;
const CLIENT_LONG_FLAG = 0x0004;
const CLIENT_CONNECT_WITH_DB = 0x0008;
const CLIENT_PROTOCOL_41 = 0x0200;
const CLIENT_TRANSACTIONS = 0x2000;
const CLIENT_SECURE_CONNECTION = 0x8000;
const CLIENT_MULTI_RESULTS = 0x20000;
const CLIENT_PLUGIN_AUTH = 0x80000;
const CLIENT_SSL = 0x0800;
const CLIENT_DEPRECATE_EOF = 0x1000000;

$user = getenv('DB_USERNAME') ?: 'root';
$pass = getenv('DB_PASSWORD') !== false ? (string) getenv('DB_PASSWORD') : '';
$database = getenv('DB_DATABASE') ?: 'campusconnect_db';

if (! is_readable($caFile)) {
    fwrite(STDERR, "proxy: CA not readable\n");
    exit(1);
}

@stream_set_write_buffer(STDERR, 0);

$server = @stream_socket_server("tcp://{$listenHost}:{$listenPort}", $errno, $errstr);
if ($server === false) {
    fwrite(STDERR, "proxy: listen failed {$errstr}\n");
    exit(1);
}
stream_set_blocking($server, false);
$readyFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'campusconnect_mysql_proxy_'.$listenPort.'.ready';
@file_put_contents($readyFile, (string) getmypid());
fwrite(STDERR, "proxy: listening on {$listenHost}:{$listenPort} -> {$upstreamHost}:{$upstreamPort} (verify CN={$certCn})\n");
register_shutdown_function(static function () use ($readyFile): void {
    @unlink($readyFile);
});

function mysql_write($sock, string $packet): bool
{
    $written = 0;
    $n = strlen($packet);
    while ($written < $n) {
        $w = fwrite($sock, substr($packet, $written));
        if ($w === false || $w === 0) {
            return false;
        }
        $written += $w;
    }

    return true;
}

function mysql_packet(string $payload, int $seq): string
{
    return substr(pack('V', strlen($payload)), 0, 3).chr($seq & 0xFF).$payload;
}

function mysql_read_packet($sock): ?string
{
    $hdr = '';
    while (strlen($hdr) < 4) {
        $chunk = fread($sock, 4 - strlen($hdr));
        if ($chunk === false || $chunk === '') {
            $meta = stream_get_meta_data($sock);
            if (! empty($meta['timed_out'])) {
                return null;
            }

            return null;
        }
        $hdr .= $chunk;
    }
    $len = unpack('V', substr($hdr, 0, 3)."\x00")[1];
    $payload = '';
    while (strlen($payload) < $len) {
        $chunk = fread($sock, $len - strlen($payload));
        if ($chunk === false || $chunk === '') {
            return null;
        }
        $payload .= $chunk;
    }

    return $hdr.$payload;
}

function mysql_payload(string $packet): string
{
    return substr($packet, 4);
}

function mysql_seq(string $packet): int
{
    return ord($packet[3]);
}

function xor_bytes(string $a, string $b): string
{
    $out = '';
    $n = strlen($a);
    for ($i = 0; $i < $n; $i++) {
        $out .= chr(ord($a[$i]) ^ ord($b[$i]));
    }

    return $out;
}

function native_password(string $password, string $seed): string
{
    if ($password === '') {
        return '';
    }
    $stage1 = sha1($password, true);
    $stage2 = sha1($stage1, true);
    $stage3 = sha1($seed.$stage2, true);

    return xor_bytes($stage3, $stage1);
}

/** caching_sha2_password fast-auth scramble (32 bytes). */
function caching_sha2_password(string $password, string $seed): string
{
    if ($password === '') {
        return '';
    }
    $digest1 = hash('sha256', $password, true);
    $digest2 = hash('sha256', $digest1, true);
    $digest3 = hash('sha256', $digest2.$seed, true);

    return xor_bytes($digest1, $digest3);
}

function parse_greeting(string $packet): array
{
    $p = mysql_payload($packet);
    $i = 0;
    $proto = ord($p[$i++]);
    $nul = strpos($p, "\0", $i);
    $version = substr($p, $i, $nul - $i);
    $i = $nul + 1;
    $connId = unpack('V', substr($p, $i, 4))[1];
    $i += 4;
    $salt1 = substr($p, $i, 8);
    $i += 8 + 1; // filler
    $capsLow = unpack('v', substr($p, $i, 2))[1];
    $i += 2;
    $charset = ord($p[$i++]);
    $status = unpack('v', substr($p, $i, 2))[1];
    $i += 2;
    $capsHigh = unpack('v', substr($p, $i, 2))[1];
    $i += 2;
    $caps = $capsLow | ($capsHigh << 16);
    $authLen = ord($p[$i++]);
    $i += 10; // reserved
    $salt2Len = max(13, $authLen - 8);
    $salt2 = substr($p, $i, $salt2Len);
    $salt2 = rtrim($salt2, "\0");
    $i += $salt2Len;
    $plugin = '';
    if ($i < strlen($p)) {
        $pn = strpos($p, "\0", $i);
        $plugin = $pn === false ? substr($p, $i) : substr($p, $i, $pn - $i);
    }

    return [
        'proto' => $proto,
        'version' => $version,
        'conn_id' => $connId,
        'salt' => $salt1.$salt2,
        'caps' => $caps,
        'charset' => $charset,
        'status' => $status,
        'plugin' => $plugin !== '' ? $plugin : 'mysql_native_password',
    ];
}

/**
 * @return array{0:resource,1:int} [socket, next_client_seq_to_upstream]
 */
function upstream_connect(
    string $host,
    int $port,
    string $caFile,
    string $certCn,
    string $user,
    string $pass,
    string $database
): array {
    $ctx = stream_context_create([
        'socket' => [
            // Prefer IPv4 bind; some hosts hang on IPv6 routes.
            'bindto' => '0:0',
        ],
        'ssl' => [
            'cafile' => $caFile,
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => $certCn,
            'SNI_enabled' => true,
            'allow_self_signed' => false,
            'crypto_method' => STREAM_CRYPTO_METHOD_TLS_CLIENT,
        ],
    ]);
    // Resolve A records only to avoid IPv6 black holes from some PaaS networks.
    $target = $host;
    $records = @dns_get_record($host, DNS_A) ?: [];
    if ($records !== [] && ! empty($records[0]['ip'])) {
        $target = $records[0]['ip'];
    }
    $fp = @stream_socket_client(
        "tcp://{$target}:{$port}",
        $errno,
        $errstr,
        12,
        STREAM_CLIENT_CONNECT,
        $ctx
    );
    if ($fp === false) {
        throw new RuntimeException("upstream tcp: {$errstr}");
    }
    stream_set_timeout($fp, 30);

    $greetingPacket = mysql_read_packet($fp);
    if ($greetingPacket === null) {
        throw new RuntimeException('upstream greeting missing');
    }
    $greet = parse_greeting($greetingPacket);

    $sslCaps = CLIENT_SSL | CLIENT_PROTOCOL_41 | CLIENT_SECURE_CONNECTION | CLIENT_PLUGIN_AUTH
        | CLIENT_LONG_PASSWORD | CLIENT_LONG_FLAG | CLIENT_TRANSACTIONS | CLIENT_MULTI_RESULTS
        | CLIENT_CONNECT_WITH_DB;
    $sslBody = pack('V', $sslCaps).pack('V', 0xFFFFFF).chr(45).str_repeat("\0", 23);
    if (! mysql_write($fp, mysql_packet($sslBody, 1))) {
        throw new RuntimeException('upstream sslrequest write failed');
    }
    if (stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
        throw new RuntimeException('upstream TLS verify/handshake failed');
    }

    // Avoid CLIENT_DEPRECATE_EOF so resultsets use classic EOF packets the local client understands.
    $caps = CLIENT_PROTOCOL_41 | CLIENT_SECURE_CONNECTION | CLIENT_PLUGIN_AUTH
        | CLIENT_LONG_PASSWORD | CLIENT_LONG_FLAG | CLIENT_TRANSACTIONS | CLIENT_MULTI_RESULTS
        | CLIENT_CONNECT_WITH_DB | CLIENT_FOUND_ROWS | CLIENT_SSL;
    $plugin = $greet['plugin'] ?: 'caching_sha2_password';
    if ($plugin === 'caching_sha2_password') {
        $auth = caching_sha2_password($pass, $greet['salt']);
    } elseif ($plugin === 'mysql_native_password') {
        $auth = native_password($pass, $greet['salt']);
    } else {
        throw new RuntimeException("unsupported greeting plugin {$plugin}");
    }
    $body = pack('V', $caps).pack('V', 0xFFFFFF).chr(45).str_repeat("\0", 23);
    $body .= $user."\0";
    $body .= chr(strlen($auth)).$auth;
    $body .= $database."\0";
    $body .= $plugin."\0";
    if (! mysql_write($fp, mysql_packet($body, 2))) {
        throw new RuntimeException('upstream auth write failed');
    }

    $seq = 2;
    for ($round = 0; $round < 4; $round++) {
        $resp = mysql_read_packet($fp);
        if ($resp === null) {
            throw new RuntimeException('upstream auth response missing');
        }
        $seq = mysql_seq($resp);
        $payload = mysql_payload($resp);
        $hdr = ord($payload[0]);
        if ($hdr === 0x00 || ($hdr === 0xFE && strlen($payload) < 9)) {
            // OK — next client packet sequence is server_seq + 1
            return [$fp, ($seq + 1) & 0xFF];
        }
        if ($hdr === 0xFF) {
            $code = unpack('v', substr($payload, 1, 2))[1];
            $msg = substr($payload, 3);
            if (isset($msg[0]) && $msg[0] === '#') {
                $msg = substr($msg, 6);
            }
            throw new RuntimeException("upstream auth error {$code}: {$msg}");
        }
        if ($hdr === 0x01) {
            // AuthMoreData: 0x01 <status>. status 0x03 = fast_auth_success (OK follows).
            // status 0x04 = request public key. lone/other = full auth (send password over TLS).
            $status = strlen($payload) >= 2 ? ord($payload[1]) : 0x01;
            if ($status === 0x03) {
                continue;
            }
            if ($status === 0x04) {
                throw new RuntimeException('upstream requested RSA public key despite TLS');
            }
            if (! mysql_write($fp, mysql_packet($pass."\0", $seq + 1))) {
                throw new RuntimeException('upstream sha2 full-auth write failed');
            }
            continue;
        }
        if ($hdr === 0x03 && strlen($payload) === 1) {
            // Some servers emit bare fast-auth success byte.
            continue;
        }
        if ($hdr === 0xFE) {
            $i = 1;
            $pn = strpos($payload, "\0", $i);
            $switchPlugin = substr($payload, $i, $pn - $i);
            $i = $pn + 1;
            $switchSalt = rtrim(substr($payload, $i), "\0");
            if ($switchPlugin === 'caching_sha2_password') {
                $auth2 = caching_sha2_password($pass, $switchSalt);
            } elseif ($switchPlugin === 'mysql_native_password') {
                $auth2 = native_password($pass, $switchSalt);
            } else {
                throw new RuntimeException("unsupported auth plugin {$switchPlugin}");
            }
            if (! mysql_write($fp, mysql_packet($auth2, $seq + 1))) {
                throw new RuntimeException('upstream auth switch write failed');
            }
            continue;
        }
        throw new RuntimeException('unexpected upstream auth packet hdr='.$hdr);
    }

    throw new RuntimeException('upstream auth did not complete');
}

/**
 * Speak MySQL server handshake to local PDO, but defer the OK packet until
 * upstream is ready so the client does not race queries.
 * @return int sequence id to use for the OK packet (client_auth_seq + 1)
 */
function local_handshake_until_auth($client, string $user, string $pass): int
{
    $salt1 = random_bytes(8);
    $salt2 = random_bytes(12);
    $plugin = 'mysql_native_password';
    $caps = CLIENT_PROTOCOL_41 | CLIENT_SECURE_CONNECTION | CLIENT_PLUGIN_AUTH
        | CLIENT_LONG_PASSWORD | CLIENT_LONG_FLAG | CLIENT_TRANSACTIONS | CLIENT_MULTI_RESULTS
        | CLIENT_CONNECT_WITH_DB | CLIENT_FOUND_ROWS;
    // Do NOT advertise CLIENT_SSL or CLIENT_DEPRECATE_EOF on the local hop.
    // Advertise 8.4+ so Laravel omits removed NO_AUTO_CREATE_USER from sql_mode.
    $payload = chr(10).'8.4.0-proxy'."\0";
    $payload .= pack('V', random_int(1, 0x7FFFFFFF));
    $payload .= $salt1."\0";
    $payload .= pack('v', $caps & 0xFFFF);
    $payload .= chr(45); // utf8mb4
    $payload .= pack('v', 2); // status AUTOCOMMIT
    $payload .= pack('v', ($caps >> 16) & 0xFFFF);
    $payload .= chr(21); // auth plugin data len (8 + 12 + 1)
    $payload .= str_repeat("\0", 10);
    $payload .= $salt2."\0";
    $payload .= $plugin."\0";

    if (! mysql_write($client, mysql_packet($payload, 0))) {
        throw new RuntimeException('local greeting write failed');
    }

    // Short timeout: TCP probes often connect then drop without MySQL auth.
    stream_set_timeout($client, 5);
    $resp = mysql_read_packet($client);
    if ($resp === null) {
        throw new RuntimeException('local handshake probe/disconnect after greeting');
    }
    stream_set_timeout($client, 60);
    $p = mysql_payload($resp);
    if (strlen($p) < 32) {
        throw new RuntimeException('local handshake too short');
    }
    $i = 32;
    $nul = strpos($p, "\0", $i);
    $clientUser = substr($p, $i, $nul - $i);
    $i = $nul + 1;
    $authLen = ord($p[$i++]);
    $clientAuth = substr($p, $i, $authLen);
    if ($clientUser !== '' && $user !== '' && $clientUser !== $user) {
        fwrite(STDERR, "proxy: local user mismatch (continuing)\n");
    }
    if ($pass !== '' && $authLen === 20) {
        $expected = native_password($pass, $salt1.$salt2);
        if (! hash_equals($expected, $clientAuth)) {
            $err = chr(0xFF).pack('v', 1045).'#28000Access denied for user';
            mysql_write($client, mysql_packet($err, mysql_seq($resp) + 1));
            throw new RuntimeException('local auth denied');
        }
    }

    return mysql_seq($resp) + 1;
}

function local_send_ok($client, int $seq): void
{
    $ok = chr(0x00).chr(0x00).chr(0x00).pack('v', 2).pack('v', 0).pack('v', 0);
    if (! mysql_write($client, mysql_packet($ok, $seq))) {
        throw new RuntimeException('local OK write failed');
    }
}

function command_relay($client, $upstream, int &$upSeq): void
{
    stream_set_blocking($client, true);
    stream_set_blocking($upstream, true);
    stream_set_timeout($client, 60);
    stream_set_timeout($upstream, 60);

    while (true) {
        $cmd = mysql_read_packet($client);
        if ($cmd === null) {
            break;
        }
        $type = ord($cmd[4] ?? "\0");

        // After a successful auth, each new command starts at sequence 0.
        $upCmd = substr($cmd, 0, 3).chr(0).substr($cmd, 4);
        if (! mysql_write($upstream, $upCmd)) {
            break;
        }
        if ($type === 0x01) { // COM_QUIT
            break;
        }

        if (forward_response($upstream, $client, $type) === null) {
            break;
        }
    }
}

function read_lenenc(string $data, int &$offset): int
{
    $first = ord($data[$offset]);
    if ($first < 251) {
        $offset++;

        return $first;
    }
    if ($first === 0xFC) {
        $v = unpack('v', substr($data, $offset + 1, 2))[1];
        $offset += 3;

        return $v;
    }
    if ($first === 0xFD) {
        $v = unpack('V', substr($data, $offset + 1, 3)."\x00")[1];
        $offset += 4;

        return $v;
    }
    // 0xFE 8-byte — not expected for column counts
    $offset += 9;

    return 0;
}

/**
 * Forward column-definition packets followed by classic EOF.
 */
function forward_column_defs($upstream, callable $send, int $count): bool
{
    for ($i = 0; $i < $count; $i++) {
        $col = mysql_read_packet($upstream);
        if ($col === null || ! $send($col)) {
            return false;
        }
    }
    $eof = mysql_read_packet($upstream);
    if ($eof === null || ! $send($eof)) {
        return false;
    }

    return true;
}

/** @return int|null last upstream packet sequence, or null on failure */
function forward_response($upstream, $client, int $cmdType): ?int
{
    $clientSeq = 1;
    $lastUpSeq = 0;
    $send = static function (string $packet) use ($client, &$clientSeq, &$lastUpSeq): bool {
        $lastUpSeq = mysql_seq($packet);
        $out = substr($packet, 0, 3).chr($clientSeq & 0xFF).substr($packet, 4);
        $clientSeq = ($clientSeq + 1) & 0xFF;

        return mysql_write($client, $out);
    };

    // COM_STMT_CLOSE / COM_STMT_RESET — no server response.
    if ($cmdType === 0x19 || $cmdType === 0x1A) {
        return 0;
    }

    $first = mysql_read_packet($upstream);
    if ($first === null) {
        fwrite(STDERR, "proxy: upstream empty response\n");

        return null;
    }
    $payload = mysql_payload($first);
    $hdr = ord($payload[0]);

    // ERR
    if ($hdr === 0xFF) {
        return $send($first) ? $lastUpSeq : null;
    }

    // COM_STMT_PREPARE OK (+ optional param/result column definitions).
    if ($cmdType === 0x16 && $hdr === 0x00) {
        if (strlen($payload) < 9) {
            return $send($first) ? $lastUpSeq : null;
        }
        $numColumns = unpack('v', substr($payload, 5, 2))[1];
        $numParams = unpack('v', substr($payload, 7, 2))[1];
        if (! $send($first)) {
            return null;
        }
        if ($numParams > 0 && ! forward_column_defs($upstream, $send, $numParams)) {
            return null;
        }
        if ($numColumns > 0 && ! forward_column_defs($upstream, $send, $numColumns)) {
            return null;
        }

        return $lastUpSeq;
    }

    // OK for non-result commands (COM_PING, SET, COM_STMT_EXECUTE without resultset, etc.)
    if ($hdr === 0x00) {
        return $send($first) ? $lastUpSeq : null;
    }

    // Text (COM_QUERY) or binary (COM_STMT_EXECUTE) resultset: length-encoded column count
    if ($cmdType === 0x03 || $cmdType === 0x10 || $cmdType === 0x04 || $cmdType === 0x17) {
        $offset = 0;
        $colCount = read_lenenc($payload, $offset);
        if (! $send($first)) {
            return null;
        }
        for ($i = 0; $i < $colCount; $i++) {
            $col = mysql_read_packet($upstream);
            if ($col === null || ! $send($col)) {
                return null;
            }
        }
        $eofSeen = 0;
        while (true) {
            $pkt = mysql_read_packet($upstream);
            if ($pkt === null) {
                return null;
            }
            $p = mysql_payload($pkt);
            $h = ord($p[0]);
            if (! $send($pkt)) {
                return null;
            }
            if ($h === 0xFF) {
                return $lastUpSeq;
            }
            if ($h === 0xFE && strlen($p) < 9) {
                $eofSeen++;
                // After columns EOF + after rows EOF (binary rows use 0x00 headers, not OK).
                if ($eofSeen >= 2) {
                    return $lastUpSeq;
                }
            }
        }
    }

    return $send($first) ? $lastUpSeq : null;
}

function handle_client(
    $client,
    string $upstreamHost,
    int $upstreamPort,
    string $caFile,
    string $certCn,
    string $user,
    string $pass,
    string $database
): void {
    stream_set_blocking($client, true);
    stream_set_timeout($client, 60);
    try {
        // Greet local PDO immediately so connect does not stall during upstream TLS.
        $okSeq = local_handshake_until_auth($client, $user, $pass);
        [$upstream, $upSeq] = upstream_connect($upstreamHost, $upstreamPort, $caFile, $certCn, $user, $pass, $database);

        $okPayload = chr(0x00).chr(0x00).chr(0x00).pack('v', 0x0002).pack('v', 0);
        if (! mysql_write($client, mysql_packet($okPayload, $okSeq))) {
            throw new RuntimeException('local OK write failed');
        }

        command_relay($client, $upstream, $upSeq);
        fclose($upstream);
    } catch (Throwable $e) {
        $msg = $e->getMessage();
        // Probes are expected; keep logs clear and non-alarming.
        if (str_contains($msg, 'probe/disconnect')) {
            fwrite(STDERR, "proxy: ignored non-MySQL probe on local port\n");
        } else {
            fwrite(STDERR, 'proxy: '.$msg."\n");
        }
    }
    fclose($client);
}

$canFork = function_exists('pcntl_fork') && getenv('RAILWAY_MYSQL_PROXY_NO_FORK') !== '1';

while (true) {
    $client = @stream_socket_accept($server, 0);
    if ($client === false) {
        usleep(50000);
        if ($canFork) {
            while (pcntl_waitpid(-1, $status, WNOHANG) > 0) {
                // reap
            }
        }
        continue;
    }
    if ($canFork) {
        $pid = pcntl_fork();
        if ($pid === -1) {
            handle_client($client, $upstreamHost, $upstreamPort, $caFile, $certCn, $user, $pass, $database);
        } elseif ($pid === 0) {
            fclose($server);
            handle_client($client, $upstreamHost, $upstreamPort, $caFile, $certCn, $user, $pass, $database);
            exit(0);
        } else {
            fclose($client);
        }
    } else {
        handle_client($client, $upstreamHost, $upstreamPort, $caFile, $certCn, $user, $pass, $database);
    }
}
