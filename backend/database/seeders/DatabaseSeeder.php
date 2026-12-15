<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            AnnouncementSeeder::class,
            EventSeeder::class,
            ScheduleSeeder::class,
            NotificationSeeder::class,
            StudentSeeder::class,
        ]);
    }
}
