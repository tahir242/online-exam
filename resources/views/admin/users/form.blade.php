<x-layouts.app :title="$user->exists ? 'Edit user' : 'New user'">
    <x-page-header :title="$user->exists ? 'Edit '.$user->name : 'New user'"
                   :subtitle="$user->exists ? null : 'Create the sign-in account. Student details and course enrollments are added on the next page.'"
                   :back="$user->exists ? route('admin.users.show', $user) : route('admin.users.index')" :back-label="$user->exists ? 'Back to user' : 'Users'" />

    @php($defaultRole = $user->roles->first()?->name ?? ($user->user_type === 'staff' ? 'examiner' : 'student'))
    <form method="POST" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}" class="max-w-3xl space-y-6"
          x-data="{ role: @js(old('role', $defaultRole)) }">
        @csrf @if ($user->exists) @method('PUT') @endif
        <div class="card card-body grid gap-5 md:grid-cols-2">
            <x-input name="name" label="Full name" :value="$user->name" required maxlength="150" autofocus class="md:col-span-2" />
            <x-input name="username" label="Username" :value="$user->username" required maxlength="100" help="Used to sign in. Letters, numbers, . _ - @" />
            <x-select name="role" label="Role" :options="$roles" :value="$defaultRole" required x-model="role" />
            <x-input name="email" type="email" label="Email" :value="$user->email" help="Needed for password-reset emails and single sign-on." />
            <x-input name="phone" label="Phone" :value="$user->phone" maxlength="30" />
            @unless ($user->exists)
                <div x-show="role === 'student'" class="md:col-span-2">
                    <x-input name="registration_no" label="Registration number" maxlength="50" help="Optional. The institution's student number; can also be set later in the student profile." />
                </div>
            @endunless
        </div>

        <div class="card card-body grid gap-5 md:grid-cols-2">
            <x-input name="password" type="password" :label="$user->exists ? 'New password' : 'Password'" autocomplete="new-password"
                     :help="$user->exists ? 'Leave blank to keep the current password.' : 'At least 8 characters with letters and numbers. Leave blank to let the user set it through the emailed link.'" />
            <x-input name="password_confirmation" type="password" label="Confirm password" autocomplete="new-password" />
            <x-checkbox name="must_change_password" label="Require a new password at next sign-in" :checked="$user->must_change_password" class="md:col-span-2" />
            @if (! $user->exists || $user->id !== auth()->id())
                <x-checkbox name="is_active" label="Account is active" :checked="$user->is_active" class="md:col-span-2" />
            @endif
            @unless ($user->exists)
                <x-checkbox name="send_welcome" label="Email the username and a set-password link" :checked="true" help="Needs an email address and configured mail settings." class="md:col-span-2" />
            @endunless
        </div>

        <div class="flex justify-end gap-2">
            <a href="{{ $user->exists ? route('admin.users.show', $user) : route('admin.users.index') }}" class="btn-secondary">Cancel</a>
            <button class="btn-primary"><x-icon name="check" class="size-4" /> {{ $user->exists ? 'Save changes' : 'Create user' }}</button>
        </div>
    </form>
</x-layouts.app>
