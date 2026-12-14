<x-layouts.app :title="'Marking – '.$exam->title">
    <a href="{{ route('evaluation.index') }}" class="mb-1 inline-flex items-center gap-1 text-sm text-slate-600 hover:text-ink"><x-icon name="arrow-left" class="size-4" /> Marking</a>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div><h1 class="page-title">{{ $exam->title }}</h1><p class="muted">{{ $totalPending }} answer(s) still need marks.</p></div>
        <div class="flex gap-1 rounded-lg bg-slate-100 p-1 text-sm">
            <a href="?show=pending" @class(['rounded-md px-3 py-1.5', 'bg-white shadow-sm font-medium' => $filter === 'pending'])>Needs marking</a>
            <a href="?show=all" @class(['rounded-md px-3 py-1.5', 'bg-white shadow-sm font-medium' => $filter !== 'pending'])>All submitted</a>
        </div>
    </div>
    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Candidate</th><th>Submitted</th><th class="text-right">Unmarked</th><th class="text-right">Score so far</th><th>Result</th><th></th></tr></thead>
            <tbody class="divide-y divide-line">
            @forelse ($attempts as $a)
                <tr>
                    <td class="min-w-40 font-medium">{{ $a->user->name }}<br><span class="text-xs whitespace-nowrap text-slate-500">{{ $a->user->username }}</span></td>
                    <td>@dt($a->submitted_at)</td>
                    <td class="text-right">{{ $a->pending_evaluation_count ?: '—' }}</td>
                    <td class="text-right">{{ \App\Support\Format::marks($a->score) }} / {{ \App\Support\Format::marks($a->max_score) }}</td>
                    <td><span class="badge-gray">{{ \App\Models\ExamAttempt::RESULT_STATUSES[$a->result_status] ?? $a->result_status }}</span></td>
                    <td class="text-right"><a href="{{ route('evaluation.attempt', $a) }}" class="btn-primary btn-sm">{{ $a->pending_evaluation_count ? 'Mark' : 'Review' }}</a></td>
                </tr>
            @empty
                <tr><td colspan="6"><x-empty title="{{ $filter === 'pending' ? 'All answers are marked' : 'No submissions' }}" icon="check-circle" /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $attempts->links() }}</div>
</x-layouts.app>
