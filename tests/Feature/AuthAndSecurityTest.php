<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsExams;
use Tests\TestCase;

class AuthAndSecurityTest extends TestCase
{
    use BuildsExams, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_login_with_username_or_email_and_role_home(): void
    {
        $student = $this->makeUser(User::ROLE_STUDENT, ['username' => 'stud1', 'email' => 'stud1@example.test', 'password' => 'Secret-123']);
        $this->post('/login', ['login' => 'stud1', 'password' => 'Secret-123'])->assertRedirect(route('student.dashboard'));
        $this->assertAuthenticatedAs($student);
        $this->post('/logout');

        $this->post('/login', ['login' => 'STUD1@example.test', 'password' => 'Secret-123'])->assertRedirect(route('student.dashboard'));
        $this->post('/logout');

        $this->post('/login', ['login' => 'stud1', 'password' => 'wrong'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_inactive_users_cannot_sign_in(): void
    {
        $this->makeUser(User::ROLE_STUDENT, ['username' => 'off', 'password' => 'Secret-123', 'is_active' => false]);
        $this->post('/login', ['login' => 'off', 'password' => 'Secret-123'])->assertSessionHasErrors();
        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        $this->makeUser(User::ROLE_STUDENT, ['username' => 'victim', 'password' => 'Secret-123']);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['login' => 'victim', 'password' => 'nope']);
        }
        $this->post('/login', ['login' => 'victim', 'password' => 'Secret-123'])->assertStatus(429);
    }

    public function test_there_is_no_self_registration(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'x'])->assertNotFound();
    }

    public function test_must_change_password_blocks_other_pages(): void
    {
        $user = $this->makeUser(User::ROLE_ADMIN, ['must_change_password' => true]);
        $this->actingAs($user)->get(route('admin.users.index'))->assertRedirect(route('profile.edit'));
    }

    public function test_role_boundaries(): void
    {
        $student = $this->makeUser(User::ROLE_STUDENT);
        $invigilator = $this->makeUser(User::ROLE_INVIGILATOR);
        $admin = $this->makeUser(User::ROLE_ADMIN);

        foreach (['admin.users.index', 'admin.papers.index', 'results.index', 'admin.settings.edit', 'monitoring.index'] as $route) {
            $url = $route === 'admin.settings.edit' ? route($route, 'general') : route($route);
            $this->actingAs($student)->get($url)->assertForbidden();
        }
        $this->actingAs($invigilator)->get(route('admin.settings.edit', 'general'))->assertForbidden();
        $this->actingAs($invigilator)->get(route('admin.papers.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('student.dashboard'))->assertForbidden();

        // Only the super administrator may run maintenance commands.
        $this->actingAs($admin)->get(route('admin.system.commands'))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.system.commands.run'), ['command' => 'cache-clear', 'confirm' => 'cache-clear'])->assertForbidden();
    }

    public function test_web_console_only_runs_allow_listed_commands(): void
    {
        $super = $this->makeUser(User::ROLE_SUPER_ADMIN);
        $this->actingAs($super)->post(route('admin.system.commands.run'), ['command' => 'migrate:fresh', 'confirm' => 'migrate:fresh'])
            ->assertSessionHasErrors('command');
        $this->actingAs($super)->post(route('admin.system.commands.run'), ['command' => 'cache-clear', 'confirm' => 'wrong'])
            ->assertSessionHas('error');
        $this->actingAs($super)->post(route('admin.system.commands.run'), ['command' => 'cache-clear', 'confirm' => 'cache-clear'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('audit_logs', ['event' => 'system.command', 'user_id' => $super->id]);
    }

    public function test_secrets_are_write_only_in_settings(): void
    {
        $settings = app(SettingsService::class);
        $settings->setMany('oidc', ['client_secret' => 'top-secret-value', 'client_id' => 'abc'], null);
        $settings->setMany('mail', ['password' => 'smtp-secret-value'], null);
        $this->assertNotSame('top-secret-value', \DB::table('settings')->where('key', 'oidc.client_secret')->value('value'), 'Stored encrypted.');

        $super = $this->makeUser(User::ROLE_SUPER_ADMIN);
        $this->actingAs($super)->get(route('admin.settings.edit', 'oidc'))->assertOk()->assertDontSee('top-secret-value');
        $this->actingAs($super)->get(route('admin.settings.edit', 'mail'))->assertOk()->assertDontSee('smtp-secret-value');
        $this->assertSame('top-secret-value', $settings->get('oidc.client_secret'));
    }

    public function test_oidc_auto_create_is_disabled_by_default(): void
    {
        $this->assertFalse((bool) app(SettingsService::class)->get('oidc.auto_create'));
        $this->assertFalse((bool) app(SettingsService::class)->get('oidc.enabled'));
        $this->get(route('auth.oidc.redirect'))->assertNotFound(); // SSO entry point does not exist while disabled
    }
}
