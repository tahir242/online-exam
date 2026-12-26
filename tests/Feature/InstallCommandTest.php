<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstallCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_installs_on_an_empty_database_and_can_be_run_again(): void
    {
        $install = fn () => $this->artisan('app:install', ['--username' => 'admin', '--name' => 'Administrator', '--email' => 'admin@example.test', '--no-interaction' => true])->assertSuccessful()->run();
        $install();
        $install();

        $this->assertSame(['admin'], User::role(User::ROLE_SUPER_ADMIN)->pluck('username')->all());
    }
}
