<?php

namespace Tests\Feature;

use App\Models\DataTransfer;
use App\Models\User;
use App\Support\Spreadsheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\BuildsExams;
use Tests\TestCase;

/** Staff can only manage accounts, and give roles, below their own rank. */
class UserRoleHierarchyTest extends TestCase
{
    use BuildsExams, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function payload(User $user, string $role): array
    {
        return ['name' => $user->name, 'username' => $user->username, 'email' => $user->email, 'role' => $role, 'is_active' => 1];
    }

    public function test_coordinator_cannot_promote_themselves(): void
    {
        $coordinator = $this->makeUser(User::ROLE_COORDINATOR);

        $this->actingAs($coordinator)->put(route('admin.users.update', $coordinator), $this->payload($coordinator, User::ROLE_ADMIN))
            ->assertSessionHasErrors('role');
        $this->assertTrue($coordinator->fresh()->hasRole(User::ROLE_COORDINATOR));
        $this->assertFalse($coordinator->fresh()->hasRole(User::ROLE_ADMIN));

        // Their own details can still be edited when the role is left unchanged.
        $this->actingAs($coordinator)->put(route('admin.users.update', $coordinator), ['name' => 'Renamed'] + $this->payload($coordinator, User::ROLE_COORDINATOR))
            ->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $coordinator->fresh()->name);
    }

    public function test_coordinator_cannot_create_or_promote_to_senior_roles(): void
    {
        $coordinator = $this->makeUser(User::ROLE_COORDINATOR);
        $examiner = $this->makeUser(User::ROLE_EXAMINER);

        foreach ([User::ROLE_ADMIN, User::ROLE_COORDINATOR] as $role) {
            $this->actingAs($coordinator)->put(route('admin.users.update', $examiner), $this->payload($examiner, $role))->assertSessionHasErrors('role');
            $this->actingAs($coordinator)->post(route('admin.users.store'), ['name' => 'New', 'username' => 'new.'.$role, 'role' => $role, 'is_active' => 1])
                ->assertSessionHasErrors('role');
        }
        $this->assertTrue($examiner->fresh()->hasRole(User::ROLE_EXAMINER));

        // Junior roles are still fine.
        $this->actingAs($coordinator)->put(route('admin.users.update', $examiner), $this->payload($examiner, User::ROLE_INVIGILATOR))->assertSessionHasNoErrors();
        $this->assertTrue($examiner->fresh()->hasRole(User::ROLE_INVIGILATOR));
    }

    public function test_coordinator_cannot_reset_deactivate_or_edit_an_administrator(): void
    {
        $coordinator = $this->makeUser(User::ROLE_COORDINATOR);
        $admin = $this->makeUser(User::ROLE_ADMIN, ['email' => null]);
        $hash = $admin->password;

        $this->actingAs($coordinator)->post(route('admin.users.reset-password', $admin))->assertForbidden();
        $this->actingAs($coordinator)->post(route('admin.users.toggle', $admin))->assertForbidden();
        $this->actingAs($coordinator)->get(route('admin.users.edit', $admin))->assertForbidden();
        $this->actingAs($coordinator)->put(route('admin.users.update', $admin), $this->payload($admin, User::ROLE_STUDENT))->assertForbidden();
        $this->actingAs($coordinator)->post(route('admin.users.bulk'), ['action' => 'deactivate', 'ids' => [$admin->id]]);

        $admin->refresh();
        $this->assertSame($hash, $admin->password);
        $this->assertTrue($admin->is_active);
        $this->assertTrue($admin->hasRole(User::ROLE_ADMIN));
        $this->actingAs($coordinator)->get(route('admin.users.show', $admin))->assertOk()->assertDontSee('Reset password');
    }

    public function test_coordinator_cannot_manage_another_coordinator_but_admin_can(): void
    {
        $coordinator = $this->makeUser(User::ROLE_COORDINATOR);
        $peer = $this->makeUser(User::ROLE_COORDINATOR, ['email' => null]);
        $admin = $this->makeUser(User::ROLE_ADMIN);
        $otherAdmin = $this->makeUser(User::ROLE_ADMIN, ['email' => null]);

        $this->actingAs($coordinator)->post(route('admin.users.reset-password', $peer))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.users.reset-password', $peer))->assertSessionHas('temporary_password');
        // Administrators hold roles.manage, so they may manage fellow administrators.
        $this->actingAs($admin)->post(route('admin.users.toggle', $otherAdmin))->assertRedirect();
        $this->assertFalse($otherAdmin->fresh()->is_active);
    }

    public function test_admin_cannot_change_own_role_or_create_super_admins(): void
    {
        $admin = $this->makeUser(User::ROLE_ADMIN);
        $this->actingAs($admin)->put(route('admin.users.update', $admin), $this->payload($admin, User::ROLE_COORDINATOR))->assertSessionHasErrors('role');
        $this->actingAs($admin)->post(route('admin.users.store'), ['name' => 'X', 'username' => 'x.super', 'role' => User::ROLE_SUPER_ADMIN, 'is_active' => 1])
            ->assertSessionHasErrors('role');
        $this->assertTrue($admin->fresh()->hasRole(User::ROLE_ADMIN));
    }

    public function test_edit_form_only_offers_assignable_roles(): void
    {
        $coordinator = $this->makeUser(User::ROLE_COORDINATOR);
        $student = $this->makeUser(User::ROLE_STUDENT);

        $this->actingAs($coordinator)->get(route('admin.users.edit', $student))->assertOk()
            ->assertDontSee('value="admin"', false)->assertDontSee('value="coordinator"', false)->assertSee('value="examiner"', false);
        $this->actingAs($coordinator)->get(route('admin.users.edit', $coordinator))->assertOk()
            ->assertDontSee('value="admin"', false)->assertSee('value="coordinator"', false);
    }

    public function test_import_cannot_grant_senior_roles_or_overwrite_senior_accounts(): void
    {
        $coordinator = $this->makeUser(User::ROLE_COORDINATOR);
        $admin = $this->makeUser(User::ROLE_ADMIN, ['username' => 'the.admin']);
        $email = $admin->email;
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        Spreadsheet::write($path, ['Name', 'Username', 'Email', 'Role'], [
            ['Fresh Admin', 'fresh.admin', '', 'admin'],
            ['Taken Over', 'the.admin', 'attacker@example.test', 'admin'],
            ['Self Promote', $coordinator->username, '', 'admin'],
            ['Okay Student', 'okay.student', '', 'student'],
        ]);
        $file = new UploadedFile($path, 'users.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        // The default role is checked as well.
        $this->actingAs($coordinator)->post(route('admin.users.import.upload'), [
            'file' => $file, 'options' => ['existing' => 'update', 'default_role' => 'admin', 'send_welcome' => 0],
        ])->assertSessionHasErrors('options.default_role');

        $this->actingAs($coordinator)->post(route('admin.users.import.upload'), [
            'file' => $file, 'options' => ['existing' => 'update', 'default_role' => 'student', 'send_welcome' => 0],
        ])->assertRedirect();
        $transfer = DataTransfer::latest('id')->firstOrFail();
        $this->actingAs($coordinator)->post(route('admin.users.import.process', $transfer), ['action' => 'import'])->assertRedirect();

        $this->assertNull(User::where('username', 'fresh.admin')->first());
        $this->assertSame($email, $admin->fresh()->email);
        $this->assertTrue($coordinator->fresh()->hasRole(User::ROLE_COORDINATOR));
        $this->assertFalse($coordinator->fresh()->hasRole(User::ROLE_ADMIN));
        $this->assertTrue(User::where('username', 'okay.student')->firstOrFail()->hasRole(User::ROLE_STUDENT));
    }
}
