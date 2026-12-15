<?php

/**
 * MySQL-aware TLS proxy: local cleartext client <-> verified TLS upstream.
 * Verifies peer certificate against CA with peer_name = cert CN.
 */

declare(strict_types=1);

$listenHost = $argv[1] ?? '127.0.0.1';
$listenPort = (int) ($argv[2] ?? 3307);
$upstreamHost = $argv[3] ?? 'interchange.proxy.rlwy.net';
$upstreamPort = (int) ($argv[4] ?? 22639);
$caFile = $argv[5] ?? '/var/www/html/certs/railway-mysql-ca.pem';
$certCn = $argv[6] ?? 'MySQL_Server_9.7.4_Auto_Generated_Server_Certificate';

if (! is_readable($caFile)) {
    fwrite(STDERR, "proxy: CA not readable\n");
    exit(1);
}

$server = @stream_socket_server("tcp://{$listenHost}:{$listenPort}", $errno, $errstr);
if ($server === false) {
    fwrite(STDERR, "proxy: listen failed {$errstr}\n");
    exit(1);
}
stream_set_blocking($server, false);
fwrite(STDERR, "proxy: listening on {$listenHost}:{$listenPort} -> {$upstreamHost}:{$upstreamPort} (verify CN={$certCn})\n");

function mysql_read_packet($sock): ?string
{
    $hdr = '';
    while (strlen($hdr) < 4) {
        $chunk = fread($sock, 4 - strlen($hdr));
        if ($chunk === false || $chunk === '') {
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

function handle_client($client, string $upstreamHost, int $upstreamPort, string $caFile, string $certCn): void
{
    stream_set_blocking($client, true);
    stream_set_timeout($client, 60);

    $upstream = @stream_socket_client(
        "tcp://{$upstreamHost}:{$upstreamPort}",
        $errno,
        $errstr,
        20
    );
    if ($upstream === false) {
        fwrite(STDERR, "proxy: upstream connect failed {$errstr}\n");
        fclose($client);

        return;
    }
    stream_set_timeout($upstream, 60);

    $greeting = mysql_read_packet($upstream);
    if ($greeting === null) {
        fwrite(STDERR, "proxy: failed reading greeting\n");
        fclose($client);
        fclose($upstream);

        return;
    }

    $seq = ord($greeting[3]);
    $caps = 0x800 | 0x200 | 0x8000 | 0x80000 | 0x8 | 0x1000000;
    $body = pack('V', $caps).pack('V', 16777215).chr(45).str_repeat("\0", 23);
    $sslReq = substr(pack('V', strlen($body)), 0, 3).chr(($seq + 1) & 0xFF).$body;
    if (! mysql_write($upstream, $sslReq)) {
        fclose($client);
        fclose($upstream);

        return;
    }

    stream_context_set_option($upstream, 'ssl', 'cafile', $caFile);
    stream_context_set_option($upstream, 'ssl', 'verify_peer', true);
    stream_context_set_option($upstream, 'ssl', 'verify_peer_name', true);
    stream_context_set_option($upstream, 'ssl', 'peer_name', $certCn);
    stream_context_set_option($upstream, 'ssl', 'SNI_enabled', true);
    stream_context_set_option($upstream, 'ssl', 'allow_self_signed', false);

    if (! stream_socket_enable_crypto($upstream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
        fwrite(STDERR, "proxy: upstream TLS verify/handshake failed\n");
        fclose($client);
        fclose($upstream);

        return;
    }

    if (! mysql_write($client, $greeting)) {
        fclose($client);
        fclose($upstream);

        return;
    }

    stream_set_blocking($client, false);
    stream_set_blocking($upstream, false);
    while (true) {
        $read = [$client, $upstream];
        $write = null;
        $except = null;
        if (@stream_select($read, $write, $except, 30) === false) {
            break;
        }
        if ($read === []) {
            continue;
        }
        foreach ($read as $sock) {
            $dest = $sock === $client ? $upstream : $client;
            $data = fread($sock, 8192);
            if ($data === false || $data === '') {
                break 2;
            }
            if (fwrite($dest, $data) === false) {
                break 2;
            }
        }
    }
    fclose($client);
    fclose($upstream);
}

$canFork = function_exists('pcntl_fork');

while (true) {
    $client = @stream_socket_accept($server, 0);
    if ($client === false) {
        usleep(50000);
        continue;
    }
    if ($canFork) {
        $pid = pcntl_fork();
        if ($pid === -1) {
            handle_client($client, $upstreamHost, $upstreamPort, $caFile, $certCn);
        } elseif ($pid === 0) {
            fclose($server);
            handle_client($client, $upstreamHost, $upstreamPort, $caFile, $certCn);
            exit(0);
        } else {
            fclose($client);
            while (pcntl_waitpid(-1, $status, WNOHANG) > 0) {
                // reap
            }
        }
    } else {
        handle_client($client, $upstreamHost, $upstreamPort, $caFile, $certCn);
    }
}
