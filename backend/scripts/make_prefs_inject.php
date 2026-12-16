<?php

$t = trim((string) file_get_contents(sys_get_temp_dir().DIRECTORY_SEPARATOR.'cc_sess_token.txt'));
$u = trim((string) file_get_contents(sys_get_temp_dir().DIRECTORY_SEPARATOR.'cc_sess_user.json'));
// shared_preferences_web stores json_encode($stringValue) into localStorage.
$js = 'localStorage.setItem("flutter.auth_token",'.json_encode(json_encode($t)).');';
$js .= 'localStorage.setItem("flutter.user_data",'.json_encode(json_encode($u)).');';
$js .= "location.hash='#/home';location.reload();";
file_put_contents(sys_get_temp_dir().DIRECTORY_SEPARATOR.'cc_inject.js', $js);
echo 'wrote='.strlen($js).PHP_EOL;
