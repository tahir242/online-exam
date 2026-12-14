@php($mixLabels = \App\Models\ExamAttempt::RESULT_STATUSES)
<x-layouts.app title="Dashboard">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div><h1 class="page-title">Dashboard</h1><p class="muted">Welcome, {{ auth()->user()->name }}. Figures refresh every minute.</p></div>
        @can('exams.manage')<a href="{{ route('admin.exams.create') }}" class="btn-primary"><x-icon name="plus" class="size-4" /> Schedule examination</a>@endcan
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Active students" :value="number_format($stats['students'])" icon="users" :href="auth()->user()->can('users.view') ? route('admin.users.index', ['role' => 'student']) : null" />
        <x-stat label="Upcoming examinations" :value="$stats['upcoming']" icon="calendar" tone="blue" :href="route('admin.exams.index', ['state' => 'upcoming'])" />
        <x-stat label="Answers awaiting marking" :value="$stats['toMark']" icon="pencil" tone="amber" :href="auth()->user()->can('evaluation.perform') ? route('evaluation.index') : null" hint="attempts with unmarked answers" />
        <x-stat label="Results awaiting release" :value="$stats['toReview']" icon="check-circle" tone="green" :href="auth()->user()->can('results.view') ? route('results.index') : null" />
    </div>

    @if ($stats['pendingPapers'] && auth()->user()->can('papers.approve'))
        <a href="{{ route('admin.papers.index', ['status' => 'under_review']) }}" class="mb-6 block rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"><strong>{{ $stats['pendingPapers'] }}</strong> paper(s) awaiting review.</a>
    @endif

    <div class="mb-6 grid gap-6 lg:grid-cols-2">
        <div class="card">
            <div class="card-header"><h2 class="font-display font-semibold">Running now</h2>@can('monitoring.all')<a href="{{ route('monitoring.index') }}" class="text-sm font-medium text-brand hover:underline">Live monitoring</a>@endcan</div>
            <ul class="divide-y divide-line">
                @forelse ($running as $e)
                    <li class="flex items-center justify-between gap-3 px-5 py-3">
                        <div><a href="{{ route('monitoring.exam', $e) }}" class="font-medium hover:text-brand">{{ $e->title }}</a><p class="text-xs text-slate-500">ends {{ \App\Support\Format::moment($e->ends_at) }} · {{ $e->writing_count }} writing · {{ $e->finished_count }} submitted · {{ $e->registered_count }} registered</p></div>
                        <span class="badge-green">Live</span>
                    </li>
                @empty
                    <li><x-empty title="No examination is running" icon="clock" /></li>
                @endforelse
            </ul>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="font-display font-semibold">Next 24 hours</h2></div>
            <ul class="divide-y divide-line">
                @forelse ($today as $e)
                    <li class="flex items-center justify-between gap-3 px-5 py-3">
                        <div><a href="{{ route('admin.exams.show', $e) }}" class="font-medium hover:text-brand">{{ $e->title }}</a><p class="text-xs text-slate-500">@dt($e->starts_at) · {{ $e->registered_count }} candidates</p></div>
                    </li>
                @empty
                    <li><x-empty title="Nothing scheduled" icon="calendar" /></li>
                @endforelse
            </ul>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card lg:col-span-2">
            <div class="card-header"><h2 class="font-display font-semibold">Attempts started per day (30 days)</h2></div>
            <div class="card-body"><div data-chart="{{ json_encode(['type' => 'bar', 'series' => [['name' => 'Attempts', 'data' => array_values($stats['attemptsPerDay'])]], 'categories' => array_map(fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d M'), array_keys($stats['attemptsPerDay']))]) }}"></div></div>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="font-display font-semibold">Result status (90 days)</h2></div>
            <div class="card-body"><div data-chart="{{ json_encode(['type' => 'donut', 'series' => array_values($stats['resultMix']), 'labels' => array_map(fn ($k) => $mixLabels[$k] ?? $k, array_keys($stats['resultMix']))]) }}"></div></div>
        </div>
    </div>
    <div class="mt-6 grid gap-4 sm:grid-cols-3">
        <x-stat label="Active questions" :value="number_format($stats['questions'])" icon="question" tone="gray" />
        <x-stat label="Active staff" :value="$stats['staff']" icon="shield" tone="gray" />
        <x-stat label="Failed sign-ins (24 h)" :value="$stats['failedLogins']" icon="lock" :tone="$stats['failedLogins'] > 50 ? 'red' : 'gray'" :href="auth()->user()->can('audit.view') ? route('admin.audit.index', ['event' => 'auth']) : null" />
    </div>
    @vite('resources/js/charts.js')
</x-layouts.app>
