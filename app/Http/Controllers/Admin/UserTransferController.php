<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesImport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Format;
use App\Support\Permissions;
use App\Support\Spreadsheet;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class UserTransferController extends Controller
{
    use HandlesImport;

    protected function importType(): string
    {
        return 'users';
    }

    protected function importRoute(): string
    {
        return 'admin.users.import';
    }

    protected function importFormData(Request $request): array
    {
        $roles = UserRequest::assignableRoles($request->user());
        unset($roles[User::ROLE_SUPER_ADMIN]);

        return ['roles' => $roles];
    }

    /** Export the (filtered) user list. Passwords and secrets are never exported. */
    public function export(Request $request, AuditLogger $audit): BinaryFileResponse
    {
        $query = UserController::filtered($request)->with(['profile', 'enrollments' => fn ($q) => $q->active()->with(['course:id,code', 'academicSession:id,name', 'group:id,name'])])->orderBy('name');
        $audit->log('users.exported', null, [], ['filters' => $request->only(['q', 'role', 'type', 'status', 'course', 'group'])]);
        $labels = Permissions::roleLabels();

        return Spreadsheet::download('users-'.now()->format('Ymd-His').'.xlsx',
            ['Name', 'Username', 'Email', 'Role', 'Registration No', 'Phone', 'Gender', 'Date of Birth', 'Active enrollments', 'Active', 'Sign-in', 'Last login'],
            (function () use ($query) {
                foreach ($query->lazy(500) as $u) {
                    $role = $u->roles->first()?->name;
                    yield [$u->name, $u->username, $u->email, $role, $u->profile?->registration_no, $u->phone, $u->profile?->gender,
                        $u->profile?->date_of_birth?->toDateString(), $u->enrollments->map(fn ($e) => $e->label())->join('; '),
                        $u->is_active ? 'yes' : 'no', $u->oidc_subject ? 'SSO linked' : 'Local', $u->last_login_at ? Format::dateTime($u->last_login_at) : ''];
                }
            })(), [28, 22, 30, 14, 16, 16, 10, 14, 40, 8, 12, 20]);
    }
}
