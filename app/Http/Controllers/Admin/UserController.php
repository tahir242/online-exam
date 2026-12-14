<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserRequest;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\ExamAttempt;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\UserService;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(private UserService $users) {}

    public static function filtered(Request $request)
    {
        return User::query()->with(['roles:id,name', 'profile:id,user_id,registration_no'])
            ->search($request->input('q'))
            ->when($request->input('role'), fn ($q, $r) => $q->role($r))
            ->when($request->input('type'), fn ($q, $t) => $q->where('user_type', $t))
            ->when($request->input('status') === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->input('status') === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($request->integer('course'), fn ($q, $c) => $q->whereHas('enrollments', fn ($e) => $e->active()->where('course_id', $c)))
            ->when($request->integer('group'), fn ($q, $g) => $q->whereHas('enrollments', fn ($e) => $e->active()->where('student_group_id', $g)));
    }

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);

        return view('admin.users.index', [
            'users' => self::filtered($request)->withCount(['enrollments' => fn ($q) => $q->active()])->orderBy('name')->paginate(25)->withQueryString(),
            'roles' => Permissions::roleLabels(),
            'courses' => Course::orderBy('code')->get(['id', 'code', 'name'])->mapWithKeys(fn ($c) => [$c->id => $c->label()]),
        ]);
    }

    private function formData(Request $request, User $user): array
    {
        return [
            'user' => $user,
            'roles' => UserRequest::assignableRoles($request->user(), $user),
        ];
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', User::class);

        return view('admin.users.form', $this->formData($request, new User(['is_active' => true, 'user_type' => $request->input('type') === 'staff' ? 'staff' : 'student'])));
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $user = $this->users->create($request->userData(), $request->validated('role'), $request->user(), $request->boolean('send_welcome'), $request->validated('registration_no'));

        return redirect()->route('admin.users.show', $user)->with('success', 'User created.');
    }

    public function show(User $user): View
    {
        Gate::authorize('view', $user);

        return view('admin.users.show', [
            'user' => $user->load(['roles', 'profile']),
            'enrollments' => $user->enrollments()->with(['course:id,code,name', 'academicSession:id,name', 'group:id,name'])->orderByRaw("status = 'active' desc")->latest('enrolled_on')->get(),
            'centers' => $user->centers()->get(),
            'registrations' => $user->registrations()->with('exam')->latest()->take(20)->get(),
            'attempts' => ExamAttempt::with('exam')->where('user_id', $user->id)->latest('started_at')->take(20)->get(),
            'activity' => AuditLog::where(fn ($q) => $q->where('user_id', $user->id)->orWhere(fn ($w) => $w->where('auditable_type', User::class)->where('auditable_id', $user->id)))
                ->latest('id')->take(15)->get(),
        ]);
    }

    public function edit(Request $request, User $user): View
    {
        Gate::authorize('update', $user);

        return view('admin.users.form', $this->formData($request, $user));
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $this->users->update($user, $request->userData(), $request->validated('role'), $request->user());

        return redirect()->route('admin.users.show', $user)->with('success', 'User updated.');
    }

    public function toggle(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('toggle', $user);
        $user->forceFill(['is_active' => ! $user->is_active])->save();
        $audit->log($user->is_active ? 'user.activated' : 'user.deactivated', $user);

        return back()->with('success', $user->is_active ? 'Account activated.' : 'Account deactivated. The user is signed out on their next request.');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);
        $result = $this->users->adminReset($user, $request->user());
        if ($result['method'] === 'email') {
            return back()->with('success', 'A password reset link has been e-mailed to the user.');
        }

        return back()->with('temporary_password', $result['password'])
            ->with('warning', 'E-mail is not available for this user, so a temporary password was issued. Give it to the user privately; they must change it at next sign-in.');
    }

    public function bulk(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:activate,deactivate,welcome'],
            'ids' => ['required', 'array', 'max:1000'],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'Select at least one user.']);
        $done = 0;
        foreach (User::whereIn('id', $data['ids'])->get() as $u) {
            if ($data['action'] === 'welcome') {
                // The welcome mail carries a set-password link, so it needs the same right as a reset.
                if (! $request->user()->can('update', $u)) {
                    continue;
                }
                $done += (int) $this->users->sendWelcome($u);

                continue;
            }
            if (! $request->user()->can('toggle', $u)) {
                continue;
            }
            $active = $data['action'] === 'activate';
            if ($u->is_active !== $active) {
                $u->forceFill(['is_active' => $active])->save();
                $audit->log($active ? 'user.activated' : 'user.deactivated', $u);
                $done++;
            }
        }

        return back()->with('success', match ($data['action']) {
            'welcome' => "{$done} welcome e-mail(s) queued.".($done === 0 ? ' Check that e-mail is configured and the users have e-mail addresses.' : ''),
            default => "{$done} account(s) updated.",
        });
    }
}
