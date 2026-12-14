<x-layouts.app title="Users">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div><h1 class="page-title">Users</h1><p class="muted">{{ number_format($users->total()) }} account(s). Course enrollments are managed under <a href="{{ route('admin.enrollments.index') }}" class="link">Academic management</a>.</p></div>
        <div class="flex flex-wrap gap-2">
            @can('users.export')<a href="{{ route('admin.users.export', request()->query()) }}" class="btn-secondary"><x-icon name="download" class="size-4" /> Export</a>@endcan
            @can('users.import')<a href="{{ route('admin.users.import') }}" class="btn-secondary"><x-icon name="upload" class="size-4" /> Import</a>@endcan
            @can('create', App\Models\User::class)<a href="{{ route('admin.users.create') }}" class="btn-primary"><x-icon name="plus" class="size-4" /> New user</a>@endcan
        </div>
    </div>

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
        <x-input name="q" label="Search" :value="request('q')" placeholder="Name, username, email, reg. no." class="lg:col-span-2" />
        <x-select name="role" label="Role" :options="$roles" :value="request('role')" placeholder="All roles" />
        <x-select name="status" label="Status" :options="['active' => 'Active', 'inactive' => 'Inactive']" :value="request('status')" placeholder="Any" />
        <x-select name="course" label="Enrolled in" :options="$courses" :value="request('course')" placeholder="Any course" />
        <div class="flex items-end gap-2"><button class="btn-primary flex-1"><x-icon name="search" class="size-4" /> Filter</button>@if (request()->hasAny(['q', 'role', 'status', 'course', 'group']))<a href="{{ route('admin.users.index') }}" class="btn-ghost">Clear</a>@endif</div>
    </form>

    <form method="POST" action="{{ route('admin.users.bulk') }}" x-data="{ ids: [], all: false }" class="card overflow-hidden">
        @csrf
        @can('users.manage')
        <div class="flex flex-wrap items-center gap-2 border-b border-line px-5 py-3 text-sm" x-show="ids.length" x-cloak>
            <span class="font-medium" x-text="ids.length + ' selected'"></span>
            <button name="action" value="activate" class="btn-secondary btn-sm">Activate</button>
            <button name="action" value="deactivate" class="btn-secondary btn-sm" x-confirm="Deactivate the selected accounts?">Deactivate</button>
            <button name="action" value="welcome" class="btn-secondary btn-sm">Send welcome email</button>
        </div>
        @endcan
        <table class="table">
            <thead><tr>
                @can('users.manage')<th class="w-8"><input type="checkbox" class="checkbox" aria-label="Select all" @change="ids = $event.target.checked ? [...document.querySelectorAll('[data-uid]')].map(e => e.value) : []"></th>@endcan
                <th>Name</th><th>Username</th><th>Role</th><th class="text-right">Enrollments</th><th>Status</th><th>Last sign-in</th><th></th>
            </tr></thead>
            <tbody class="divide-y divide-line">
            @forelse ($users as $u)
                <tr>
                    @can('users.manage')<td><input type="checkbox" name="ids[]" value="{{ $u->id }}" data-uid class="checkbox" x-model="ids" aria-label="Select {{ $u->name }}"></td>@endcan
                    <td><div class="flex items-center gap-3"><x-avatar :user="$u" size="sm" /><div><a href="{{ route('admin.users.show', $u) }}" class="font-medium text-ink hover:text-brand">{{ $u->name }}</a><br><span class="text-xs text-slate-500">{{ $u->email }}</span></div></div></td>
                    <td>{{ $u->username }}@if ($u->profile?->registration_no)<br><span class="text-xs text-slate-500">{{ $u->profile->registration_no }}</span>@endif</td>
                    <td>{{ $roles[$u->roles->first()?->name] ?? '—' }}</td>
                    <td class="num text-right">{{ $u->user_type === 'student' ? $u->enrollments_count : '—' }}</td>
                    <td>{!! $u->is_active ? '<span class="badge-green">Active</span>' : '<span class="badge-gray">Inactive</span>' !!}</td>
                    <td class="whitespace-nowrap text-xs">{{ $u->last_login_at ? \App\Support\Format::dateTime($u->last_login_at) : 'Never' }}</td>
                    <td class="text-right">@can('update', $u)<a href="{{ route('admin.users.edit', $u) }}" class="btn-ghost btn-sm">Edit</a>@endcan</td>
                </tr>
            @empty
                <tr><td colspan="8"><x-empty title="No users match these filters" icon="users" /></td></tr>
            @endforelse
            </tbody>
        </table>
    </form>
    <div class="mt-4">{{ $users->links() }}</div>
</x-layouts.app>
