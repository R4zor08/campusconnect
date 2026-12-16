<?php

$path = $argv[1] ?? '';
$j = json_decode((string) file_get_contents($path), true);
$ok = ($j['success'] ?? false) ? '1' : '0';
$role = $j['data']['user']['role'] ?? '';
echo "ok={$ok} role={$role}\n";
file_put_contents(sys_get_temp_dir().DIRECTORY_SEPARATOR.'cc_sess_token.txt', $j['data']['token'] ?? '');
file_put_contents(sys_get_temp_dir().DIRECTORY_SEPARATOR.'cc_sess_user.json', json_encode($j['data']['user'] ?? []));
