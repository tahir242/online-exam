<x-dynamic-component :component="'layouts.'.$layout" title="My profile">
    <h1 class="page-title mb-6">My profile</h1>
    <div class="grid max-w-5xl gap-6 lg:grid-cols-2">
        <div class="card">
            <div class="card-header"><h2 class="font-display font-semibold">Account</h2></div>
            <dl class="divide-y divide-line text-sm">
                @foreach (['Name' => $user->name, 'Username' => $user->username, 'Role' => \App\Support\Permissions::roleLabels()[$user->roles->first()?->name] ?? '—', 'Registration no.' => $user->profile?->registration_no, 'Enrolled in' => $user->activeEnrollments()->with('course:id,code,name')->get()->map(fn ($e) => $e->course?->label())->join(', '), 'Last sign-in' => $user->last_login_at ? \App\Support\Format::dateTime($user->last_login_at) : '—'] as $k => $v)
                    <div class="flex justify-between gap-3 px-5 py-2.5"><dt class="text-slate-500">{{ $k }}</dt><dd class="font-medium">{{ $v ?: '—' }}</dd></div>
                @endforeach
            </dl>
            <form method="POST" action="{{ route('profile.update') }}" class="space-y-4 border-t border-line p-5">
                @csrf @method('PUT')
                <x-input name="email" type="email" label="E-mail" :value="$user->email" :disabled="(bool) $user->oidc_subject" help="{{ $user->oidc_subject ? 'Managed by single sign-on.' : 'Used for password reset e-mails.' }}" />
                <x-input name="phone" label="Phone" :value="$user->phone" maxlength="30" />
                <div class="flex justify-end"><button class="btn-primary">Save</button></div>
            </form>
        </div>
        <form method="POST" action="{{ route('profile.password') }}" class="card h-fit">
            @csrf @method('PUT')
            <div class="card-header"><h2 class="font-display font-semibold">Change password</h2></div>
            <div class="card-body space-y-4">
                @if ($user->must_change_password)<p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">You were given a temporary password. Choose your own password to continue.</p>
                @else<x-input name="current_password" type="password" label="Current password" :required="true" autocomplete="current-password" />@endif
                <x-input name="password" type="password" label="New password" :required="true" autocomplete="new-password" help="At least 8 characters, with letters and numbers." />
                <x-input name="password_confirmation" type="password" label="Confirm new password" :required="true" autocomplete="new-password" />
                <p class="help">Changing your password signs you out on other devices.</p>
            </div>
            <div class="flex justify-end border-t border-line px-5 py-4"><button class="btn-primary">Change password</button></div>
        </form>
    </div>
</x-dynamic-component>
