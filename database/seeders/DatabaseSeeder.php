<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Production-safe seeding: roles and permissions only. Create the first administrator with
 * `php artisan app:create-admin`. Demo data: `php artisan db:seed --class=DemoDataSeeder` (non-production).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);
    }
}
