<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$rows = DB::select(
    'SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
     FROM information_schema.KEY_COLUMN_USAGE
     WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL
     ORDER BY TABLE_NAME, COLUMN_NAME'
);

foreach ($rows as $r) {
    echo $r->TABLE_NAME . '.' . $r->COLUMN_NAME
        . ' -> ' . $r->REFERENCED_TABLE_NAME . '.' . $r->REFERENCED_COLUMN_NAME
        . ' (' . $r->CONSTRAINT_NAME . ')' . PHP_EOL;
}

echo 'fk_count=' . count($rows) . PHP_EOL;
