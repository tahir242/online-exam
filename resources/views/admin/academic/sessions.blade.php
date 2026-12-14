<x-layouts.app title="Academic sessions">
    <x-page-header title="Academic management" subtitle="The course catalogue, academic sessions, student groups and enrollments." />
    @include('admin.academic.tabs')

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="card overflow-hidden">
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Session</th><th>Dates</th><th>Status</th><th class="text-right">Enrollments</th><th class="text-right">Groups</th><th class="text-right">Exams</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($sessions as $s)
                        <tr class="{{ $editing->id === $s->id ? 'bg-brand-tint/50' : '' }}">
                            <td class="font-medium">{{ $s->name }} @if ($s->code)<span class="font-mono text-xs text-slate-500">{{ $s->code }}</span>@endif @if ($s->is_current)<span class="badge-brand">Current</span>@endif</td>
                            <td class="text-xs whitespace-nowrap text-slate-600">{{ \App\Support\Format::date($s->starts_on) ?: '—' }} – {{ \App\Support\Format::date($s->ends_on) ?: '—' }}</td>
                            <td><span class="{{ ['active' => 'badge-green', 'planned' => 'badge-blue', 'closed' => 'badge-slate'][$s->status] ?? 'badge-gray' }}">{{ App\Models\AcademicSession::STATUSES[$s->status] ?? $s->status }}</span></td>
                            <td class="num text-right"><a class="link" href="{{ route('admin.enrollments.index', ['session' => $s->id, 'status' => 'all']) }}">{{ $s->enrollments_count }}</a></td>
                            <td class="num text-right">{{ $s->groups_count }}</td>
                            <td class="num text-right">{{ $s->exams_count }}</td>
                            <td class="text-right whitespace-nowrap">
                                @unless ($s->is_current)
                                    <form method="POST" action="{{ route('admin.sessions.current', $s) }}" class="inline">@csrf<button class="btn-ghost btn-sm">Make current</button></form>
                                @endunless
                                <a href="{{ route('admin.sessions.index', ['edit' => $s->id]) }}" class="btn-icon" aria-label="Edit {{ $s->name }}"><x-icon name="pencil" class="size-4" /></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-empty title="No academic sessions yet" icon="calendar">Create a session such as “2026–27” or “Spring 2027”, then mark it as current.</x-empty></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <form method="POST" action="{{ $editing->exists ? route('admin.sessions.update', $editing) : route('admin.sessions.store') }}" class="card h-fit">
            @csrf @if ($editing->exists) @method('PUT') @endif
            <div class="card-header"><h2 class="card-title">{{ $editing->exists ? 'Edit '.$editing->name : 'Add a session' }}</h2>@if ($editing->exists)<a href="{{ route('admin.sessions.index') }}" class="link text-sm">New</a>@endif</div>
            <div class="card-body space-y-4">
                <div class="grid grid-cols-3 gap-3">
                    <x-input name="name" label="Name" :value="$editing->name" required maxlength="100" class="col-span-2" placeholder="2026–27" />
                    <x-input name="code" label="Code" :value="$editing->code" maxlength="30" />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <x-input name="starts_on" label="Starts" type="date" :value="$editing->starts_on?->toDateString()" />
                    <x-input name="ends_on" label="Ends" type="date" :value="$editing->ends_on?->toDateString()" />
                </div>
                <x-select name="status" label="Status" :options="App\Models\AcademicSession::STATUSES" :value="$editing->status" required />
            </div>
            <div class="flex items-center justify-between gap-2 border-t border-line px-5 py-4">
                @if ($editing->exists)<button form="delete-session" class="btn-ghost text-red-700">Delete</button>@else<span></span>@endif
                <button class="btn-primary"><x-icon name="check" class="size-4" /> {{ $editing->exists ? 'Save' : 'Add session' }}</button>
            </div>
        </form>
        @if ($editing->exists)
            <form id="delete-session" method="POST" action="{{ route('admin.sessions.destroy', $editing) }}" x-data x-confirm="Delete {{ $editing->name }}?">@csrf @method('DELETE')</form>
        @endif
    </div>
</x-layouts.app>
