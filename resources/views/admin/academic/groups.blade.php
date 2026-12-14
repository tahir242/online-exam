<x-layouts.app title="Groups">
    <x-page-header title="Academic management" subtitle="The course catalogue, academic sessions, student groups and enrollments." />
    @include('admin.academic.tabs')

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="space-y-4">
            <form method="GET" class="flex flex-wrap items-end gap-3">
                <x-select name="course" label="Course" :options="$courses" :value="request('course')" placeholder="All courses" class="min-w-56" />
                <x-select name="session" label="Session" :options="$sessions" :value="request('session')" placeholder="All sessions" />
                <button class="btn-secondary"><x-icon name="search" class="size-4" /> Filter</button>
            </form>
            <div class="card overflow-hidden">
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Group</th><th>Course</th><th>Session</th><th class="text-right">Students</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($groups as $g)
                            <tr class="{{ $editing->id === $g->id ? 'bg-brand-tint/50' : '' }}">
                                <td class="font-medium">{{ $g->name }} @if ($g->code)<span class="font-mono text-xs text-slate-500">{{ $g->code }}</span>@endif @unless ($g->is_active)<span class="badge-slate">Inactive</span>@endunless</td>
                                <td class="text-sm">{{ $g->course?->code ?? 'Any' }}</td>
                                <td class="text-sm">{{ $g->academicSession?->name ?? 'Any' }}</td>
                                <td class="num text-right">
                                    <a class="link" href="{{ route('admin.enrollments.index', ['group' => $g->id]) }}">{{ $g->enrollments_count }}</a>@if ($g->capacity)<span class="text-slate-400"> / {{ $g->capacity }}</span>@endif
                                </td>
                                <td class="text-right"><a href="{{ route('admin.groups.index', ['edit' => $g->id] + request()->query()) }}" class="btn-icon" aria-label="Edit {{ $g->name }}"><x-icon name="pencil" class="size-4" /></a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-empty title="No groups found" icon="user-group">Groups are batches or sections of students within a course and session.</x-empty></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            {{ $groups->links() }}
        </div>

        <form method="POST" action="{{ $editing->exists ? route('admin.groups.update', $editing) : route('admin.groups.store') }}" class="card h-fit">
            @csrf @if ($editing->exists) @method('PUT') @endif
            <div class="card-header"><h2 class="card-title">{{ $editing->exists ? 'Edit '.$editing->name : 'Add a group' }}</h2>@if ($editing->exists)<a href="{{ route('admin.groups.index') }}" class="link text-sm">New</a>@endif</div>
            <div class="card-body space-y-4">
                <div class="grid grid-cols-3 gap-3">
                    <x-input name="name" label="Name" :value="$editing->name" required maxlength="150" class="col-span-2" placeholder="Batch A" />
                    <x-input name="code" label="Code" :value="$editing->code" maxlength="30" />
                </div>
                <x-select name="course_id" label="Course" :options="$courses" :value="$editing->course_id" placeholder="Any course" />
                <x-select name="academic_session_id" label="Session" :options="$sessions" :value="$editing->academic_session_id" placeholder="Any session" />
                <x-input name="capacity" label="Capacity" type="number" min="1" :value="$editing->capacity" help="Optional. Shown as a guide when enrolling." />
                <x-checkbox name="is_active" label="Active" :checked="$editing->is_active" />
            </div>
            <div class="flex items-center justify-between gap-2 border-t border-line px-5 py-4">
                @if ($editing->exists)<button form="delete-group" class="btn-ghost text-red-700">Delete</button>@else<span></span>@endif
                <button class="btn-primary"><x-icon name="check" class="size-4" /> {{ $editing->exists ? 'Save' : 'Add group' }}</button>
            </div>
        </form>
        @if ($editing->exists)
            <form id="delete-group" method="POST" action="{{ route('admin.groups.destroy', $editing) }}" x-data x-confirm="Delete group {{ $editing->name }}?">@csrf @method('DELETE')</form>
        @endif
    </div>
</x-layouts.app>
