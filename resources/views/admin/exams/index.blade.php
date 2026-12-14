<x-layouts.app title="Examinations">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div><h1 class="page-title">Examinations</h1><p class="muted">Schedules, candidates and staff.</p></div>
        @can('create', App\Models\Exam::class)<a href="{{ route('admin.exams.create') }}" class="btn-primary"><x-icon name="plus" class="size-4" /> Schedule examination</a>@endcan
    </div>
    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-4">
        <x-input name="q" label="Search" :value="request('q')" placeholder="Title or code" />
        <x-select name="state" label="State" :options="['upcoming' => 'Upcoming', 'running' => 'Running now', 'completed' => 'Completed', 'draft' => 'Draft', 'cancelled' => 'Cancelled']" :value="request('state')" placeholder="All" />
        <x-select name="course" label="Course" :options="$courses" :value="request('course')" placeholder="All" />
        <div class="flex items-end"><button class="btn-primary w-full"><x-icon name="search" class="size-4" /> Filter</button></div>
    </form>
    <div class="card overflow-hidden">
        <table class="table">
            <thead><tr><th>Examination</th><th>When</th><th>Mode</th><th>Paper</th><th class="text-right">Candidates</th><th class="text-right">Attempts</th><th>State</th></tr></thead>
            <tbody class="divide-y divide-line">
            @forelse ($exams as $e)
                <tr>
                    <td><a href="{{ route('admin.exams.show', $e) }}" class="font-medium text-ink hover:text-brand">{{ $e->title }}</a><br><span class="font-mono text-xs text-slate-500">{{ $e->code }}</span>{{ $e->course ? ' · '.$e->course->name : '' }}</td>
                    <td class="whitespace-nowrap">@dt($e->starts_at)<br><span class="text-xs text-slate-500">{{ \App\Support\Format::duration($e->duration_minutes) }}{{ $e->timing_mode === 'per_candidate' ? ' · window to '.\App\Support\Format::moment($e->ends_at, $e->starts_at) : '' }}</span></td>
                    <td>{{ $e->mode === 'onsite' ? 'On-site' : 'Online' }}@if ($e->centers->isNotEmpty())<br><span class="text-xs text-slate-500">{{ $e->centers->pluck('name')->join(', ') }}</span>@endif</td>
                    <td class="text-xs">{{ $e->paper?->title }} v{{ $e->paper?->version }}</td>
                    <td class="text-right">{{ $e->registered_count }}</td>
                    <td class="text-right">{{ $e->attempts_count }}</td>
                    <td>@include('admin.exams.state-badge', ['exam' => $e])</td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty title="No examinations found" icon="calendar" /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $exams->links() }}</div>
</x-layouts.app>
