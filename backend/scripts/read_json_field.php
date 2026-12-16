<?php

$path = $argv[1] ?? '';
$field = $argv[2] ?? 'data.id';
$j = json_decode((string) file_get_contents($path), true);
$cur = $j;
foreach (explode('.', $field) as $p) {
    $cur = is_array($cur) ? ($cur[$p] ?? null) : null;
}
echo (string) $cur;
