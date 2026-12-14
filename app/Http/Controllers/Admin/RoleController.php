<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Roles and the permissions each role grants. The super administrator always has every permission. */
class RoleController extends Controller
{
    /** Permissions grouped for display, by the part before the dot. */
    public const GROUPS = [
        'users' => 'Users and roles', 'roles' => 'Users and roles', 'academic' => 'Academic', 'enrollments' => 'Academic',
        'centers' => 'Venues', 'papers' => 'Papers', 'exams' => 'Examinations', 'registrations' => 'Examinations',
        'monitoring' => 'Monitoring', 'incidents' => 'Monitoring', 'evaluation' => 'Evaluation and results', 'results' => 'Evaluation and results',
        'reports' => 'Evaluation and results', 'announcements' => 'System', 'settings' => 'System', 'system' => 'System', 'audit' => 'System',
    ];

    public function index(): View
    {
        $roles = Role::with('permissions:id,name')->withCount('users')->get()->keyBy('name');
        $grouped = collect(Permissions::ALL)->groupBy(fn ($label, $name) => self::GROUPS[strtok($name, '.')] ?? 'Other', true);

        return view('admin.users.roles', [
            'roles' => collect(Permissions::roleLabels())->filter(fn ($l, $name) => $roles->has($name))
                ->map(fn ($label, $name) => (object) ['name' => $name, 'label' => $label, 'users' => $roles[$name]->users_count,
                    'permissions' => $roles[$name]->permissions->pluck('name')->all(), 'id' => $roles[$name]->id]),
            'grouped' => $grouped,
        ]);
    }

    public function update(Request $request, Role $role, AuditLogger $audit): RedirectResponse
    {
        abort_if($role->name === User::ROLE_SUPER_ADMIN, 403, 'The super administrator always has every permission.');
        $data = $request->validate(['permissions' => ['array'], 'permissions.*' => [Rule::in(array_keys(Permissions::ALL))]]);
        if ($role->name === User::ROLE_STUDENT && ! empty($data['permissions'])) {
            return back()->with('error', 'Students cannot be given staff permissions. Give the person a staff role instead.');
        }
        $old = $role->permissions->pluck('name')->sort()->values()->all();
        $role->syncPermissions($data['permissions'] ?? []);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $new = collect($data['permissions'] ?? [])->sort()->values()->all();
        $audit->log('role.permissions_updated', null, ['role' => $role->name, 'removed' => array_values(array_diff($old, $new))],
            ['role' => $role->name, 'added' => array_values(array_diff($new, $old))]);

        return back()->with('success', (Permissions::roleLabels()[$role->name] ?? $role->name).' permissions saved.');
    }
}
