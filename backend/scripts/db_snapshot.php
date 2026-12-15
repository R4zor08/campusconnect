<?php

/**
 * Read-only row-count snapshot. Does not mutate data.
 */

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$tables = [
    'users',
    'students',
    'announcements',
    'events',
    'event_rsvps',
    'schedules',
    'notifications',
    'chatbot_messages',
    'personal_access_tokens',
    'jobs',
    'cache',
    'sessions',
];

echo 'connection=' . config('database.default') . PHP_EOL;
echo 'database=' . config('database.connections.' . config('database.default') . '.database') . PHP_EOL;

foreach ($tables as $table) {
    try {
        if (! Schema::hasTable($table)) {
            echo $table . '=MISSING' . PHP_EOL;
            continue;
        }
        echo $table . '=' . DB::table($table)->count() . PHP_EOL;
    } catch (Throwable $e) {
        echo $table . '=ERR:' . $e->getMessage() . PHP_EOL;
    }
}
