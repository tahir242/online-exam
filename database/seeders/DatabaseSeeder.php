<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Production-safe seeding: roles, permissions and the (disabled) AI providers. Create the first administrator with
 * `php artisan app:create-admin`. Demo data: `php artisan db:seed --class=DemoDataSeeder` (non-production).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RolesAndPermissionsSeeder::class, AiProviderSeeder::class]);
    }
}
