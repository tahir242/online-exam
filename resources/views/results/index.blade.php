<x-layouts.app title="Results">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div><h1 class="page-title">Results</h1><p class="muted">Review, verify, approve and publish. Students only see published results.</p></div>
        <form method="GET"><input name="q" value="{{ request('q') }}" class="input" placeholder="Search examinations" aria-label="Search examinations"></form>
    </div>
    <div class="card overflow-hidden">
        <table class="table">
            <thead><tr><th>Examination</th><th>Date</th><th class="text-right">Submitted</th><th class="text-right">Marking</th><th class="text-right">To release</th><th class="text-right">Published</th><th class="text-right">Withheld</th></tr></thead>
            <tbody class="divide-y divide-line">
            @forelse ($exams as $e)
                <tr>
                    <td><a href="{{ route('results.exam', $e) }}" class="font-medium hover:text-brand">{{ $e->title }}</a><br><span class="text-xs text-slate-500">{{ $e->code }} · {{ \Illuminate\Support\Str::before(\App\Models\Exam::RESULT_POLICIES[$e->result_policy], ' –') }}</span></td>
                    <td>@date($e->starts_at)</td>
                    <td class="text-right">{{ $e->finished_count }}</td>
                    <td class="text-right">{!! $e->evaluating_count ? '<span class="badge-amber">'.$e->evaluating_count.'</span>' : '0' !!}</td>
                    <td class="text-right">{!! $e->review_count ? '<span class="badge-blue">'.$e->review_count.'</span>' : '0' !!}</td>
                    <td class="text-right">{{ $e->published_count }}</td>
                    <td class="text-right">{{ $e->withheld_count }}</td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty title="No results yet" icon="chart" /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $exams->links() }}</div>
</x-layouts.app>
