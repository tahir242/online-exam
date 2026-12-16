@php($F = \App\Support\Format::class)
@php($labels = \App\Models\ExamAttempt::RESULT_STATUSES)
@php($tone = ['pending' => 'badge-gray', 'evaluating' => 'badge-amber', 'under_review' => 'badge-blue', 'verified' => 'badge-blue', 'approved' => 'badge-green', 'published' => 'badge-green', 'withheld' => 'badge-red'])
<x-layouts.app :title="'Results – '.$exam->title">
    <a href="{{ route('results.index') }}" class="mb-1 inline-flex items-center gap-1 text-sm text-slate-600 hover:text-ink"><x-icon name="arrow-left" class="size-4" /> Results</a>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">{{ $exam->title }}</h1>
            <p class="muted">{{ $exam->code }} · publication: {{ \Illuminate\Support\Str::before(\App\Models\Exam::RESULT_POLICIES[$exam->result_policy], ' –') }}{{ $exam->result_publish_at ? ' at '.$F::dateTime($exam->result_publish_at) : '' }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('results.export', [$exam] + request()->query()) }}" class="btn-secondary"><x-icon name="download" class="size-4" /> Excel</a>
            @can('update', $exam)
                <form method="POST" action="{{ route('results.recalculate', $exam) }}">@csrf<button class="btn-secondary" x-data x-confirm="Recalculate scores of all submitted attempts that are not approved or published?"><x-icon name="refresh" class="size-4" /> Recalculate</button></form>
            @endcan
            @can('evaluation.perform')<a href="{{ route('evaluation.exam', $exam) }}" class="btn-secondary"><x-icon name="pencil" class="size-4" /> Marking</a>@endcan
        </div>
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5">
        <x-stat label="Registered / submitted" :value="$registered.' / '.$stats->n" icon="users" :hint="$registered > $stats->n ? ($registered - $stats->n).' absent or not finished' : null" />
        <x-stat label="Average" :value="$F::marks(round((float) $stats->avg, 2))" icon="chart" tone="blue" :hint="'of '.$F::marks($exam->paper?->total_marks)" />
        <x-stat label="Highest / lowest" :value="$F::marks($stats->max).' / '.$F::marks($stats->min)" icon="chart" tone="gray" />
        <x-stat label="Passed" :value="$exam->passing_marks !== null ? (int) $stats->passed : '—'" icon="check-circle" tone="green" :hint="$exam->passing_marks !== null && $stats->n ? round($stats->passed / $stats->n * 100).'% pass rate' : 'no pass mark set'" />
        <x-stat label="Published" :value="$byStatus['published'] ?? 0" icon="megaphone" tone="green" />
    </div>

    <div class="mb-6 grid gap-6 lg:grid-cols-3">
        <div class="card lg:col-span-2">
            <div class="card-header"><h2 class="font-display font-semibold">Score distribution (%)</h2></div>
            <div class="card-body"><div data-chart="{{ json_encode(['type' => 'bar', 'height' => 220, 'series' => [['name' => 'Candidates', 'data' => $distribution]], 'categories' => ['0–9', '10–19', '20–29', '30–39', '40–49', '50–59', '60–69', '70–79', '80–89', '90–100']]) }}"></div></div>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="font-display font-semibold">Release</h2></div>
            <div class="card-body space-y-2 text-sm">
                @foreach ($labels as $k => $l)@if ($byStatus[$k] ?? 0)<div class="flex justify-between"><span class="{{ $tone[$k] }}">{{ $l }}</span><span class="font-semibold">{{ $byStatus[$k] }}</span></div>@endif @endforeach
                <form method="POST" action="{{ route('results.bulk', $exam) }}" class="space-y-2 border-t border-line pt-3">
                    @csrf <input type="hidden" name="scope" value="eligible">
                    <x-input name="note" label="Note (optional)" maxlength="500" />
                    <div class="flex flex-wrap gap-2">
                        @can('results.verify')<button name="action" value="verify" class="btn-secondary btn-sm" x-data x-confirm="Verify all results that are under review?">Verify all</button>@endcan
                        @can('results.approve')<button name="action" value="approve" class="btn-secondary btn-sm" x-data x-confirm="Approve all reviewed/verified results?">Approve all</button>@endcan
                        @can('results.publish')<button name="action" value="publish" class="btn-success btn-sm" x-data x-confirm="Publish all eligible results to candidates now? They will be notified by e-mail if configured.">Publish all eligible</button>@endcan
                    </div>
                    <p class="help">Results with unmarked answers are never published.</p>
                </form>
            </div>
        </div>
    </div>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input name="q" value="{{ request('q') }}" class="input max-w-xs" placeholder="Search candidates" aria-label="Search candidates">
        <select name="status" class="input w-auto" aria-label="Status"><option value="">All statuses</option>@foreach ($labels as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select>
        <select name="passed" class="input w-auto" aria-label="Pass/fail"><option value="">Pass and fail</option><option value="yes" @selected(request('passed') === 'yes')>Passed</option><option value="no" @selected(request('passed') === 'no')>Not passed</option></select>
        <select name="sort" class="input w-auto" aria-label="Sort"><option value="score">Sort by score</option><option value="name" @selected(request('sort') === 'name')>Sort by name</option><option value="submitted_at" @selected(request('sort') === 'submitted_at')>Sort by submission</option></select>
        <button class="btn-secondary">Apply</button>
    </form>

    <form method="POST" action="{{ route('results.bulk', $exam) }}" class="card overflow-hidden" x-data="{ ids: [] }">
        @csrf <input type="hidden" name="scope" value="selected">
        <div class="flex flex-wrap items-center gap-2 border-b border-line px-5 py-3 text-sm" x-show="ids.length" x-cloak>
            <span x-text="ids.length + ' selected'" class="font-medium"></span>
            @can('results.verify')<button name="action" value="verify" class="btn-secondary btn-sm">Verify</button>@endcan
            @can('results.approve')<button name="action" value="approve" class="btn-secondary btn-sm">Approve</button>@endcan
            @can('results.publish')<button name="action" value="publish" class="btn-success btn-sm" x-confirm="Publish the selected results?">Publish</button>
                <button name="action" value="withhold" class="btn-danger btn-sm" x-confirm="Withhold the selected results? Candidates will not see them.">Withhold</button>@endcan
            @can('results.verify')<button name="action" value="reopen" class="btn-ghost btn-sm">Re-open</button>@endcan
        </div>
        <table class="table text-sm">
            <thead><tr><th class="w-8"><input type="checkbox" class="checkbox" aria-label="Select all" @change="ids = $event.target.checked ? [...$root.querySelectorAll('[data-aid]')].map(e => e.value) : []"></th>
                <th>Candidate</th><th>Submitted</th><th class="text-right">Correct / wrong / blank</th><th class="text-right">Score</th><th class="text-right">%</th><th>Result</th><th>Status</th></tr></thead>
            <tbody class="divide-y divide-line">
            @forelse ($attempts as $a)
                <tr>
                    <td><input type="checkbox" name="ids[]" value="{{ $a->id }}" data-aid class="checkbox" x-model="ids" aria-label="Select {{ $a->user->name }}"></td>
                    <td><a href="{{ route('results.attempt', $a) }}" class="font-medium hover:text-brand">{{ $a->user->name }}</a><br><span class="text-xs text-slate-500">{{ $a->user->username }}</span>@if ($a->flagged)<span class="badge-red ml-1">flagged</span>@endif</td>
                    <td class="text-xs">@dt($a->submitted_at)<br>{{ \App\Models\ExamAttempt::SUBMIT_REASONS[$a->submit_reason] ?? str_replace('_', ' ', $a->submit_reason) }}</td>
                    <td class="text-right">{{ $a->correct_count }} / {{ $a->incorrect_count }} / {{ $a->unanswered_count }}</td>
                    <td class="num text-right font-semibold">{{ $F::marks($a->score) }}<span class="font-normal text-slate-500"> / {{ $F::marks($a->max_score) }}</span></td>
                    <td class="num text-right">{{ $F::marks($a->percentage) }}</td>
                    <td>@if ($a->passed !== null)<span class="{{ $a->passed ? 'badge-green' : 'badge-red' }}">{{ $a->passed ? 'Pass' : 'Fail' }}</span>@endif</td>
                    <td><span class="{{ $tone[$a->result_status] ?? 'badge-gray' }}">{{ $labels[$a->result_status] ?? $a->result_status }}</span>@if ($a->pending_evaluation_count)<span class="block text-xs text-amber-700">{{ $a->pending_evaluation_count }} unmarked</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="8"><x-empty title="No submitted attempts" icon="chart" /></td></tr>
            @endforelse
            </tbody>
        </table>
    </form>
    <div class="mt-4">{{ $attempts->links() }}</div>
    @vite('resources/js/charts.js')
</x-layouts.app>
