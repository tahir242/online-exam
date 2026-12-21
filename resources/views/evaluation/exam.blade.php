<x-layouts.app :title="'Marking – '.$exam->title">
    <a href="{{ route('evaluation.index') }}" class="mb-1 inline-flex items-center gap-1 text-sm text-slate-600 hover:text-ink"><x-icon name="arrow-left" class="size-4" /> Marking</a>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div><h1 class="page-title">{{ $exam->title }}</h1><p class="muted">{{ $totalPending }} answer(s) still need marks.</p></div>
        <div class="flex flex-wrap items-center gap-3">
        @if ($aiProvider && $suggestable)
            <form method="POST" action="{{ route('evaluation.suggest.exam', $exam) }}" x-data x-confirm="Send {{ $suggestable }} written {{ Str::plural('answer', $suggestable) }} to {{ $aiProvider->name }} for suggested marks? This can take a while. You still decide and save every mark.">
                @csrf<button class="btn-secondary"><x-icon name="sparkles" class="size-4" /> Suggest marks for all</button>
            </form>
        @endif
        <div class="flex gap-1 rounded-lg bg-slate-100 p-1 text-sm">
            <a href="?show=pending" @class(['rounded-md px-3 py-1.5', 'bg-white shadow-sm font-medium' => $filter === 'pending'])>Needs marking</a>
            <a href="?show=all" @class(['rounded-md px-3 py-1.5', 'bg-white shadow-sm font-medium' => $filter !== 'pending'])>All submitted</a>
        </div>
        </div>
    </div>
    <div id="marking-list" class="card overflow-x-auto" x-data="liveRefresh" data-live @if ($attempts->contains(fn ($a) => $a->suggesting_count > 0)) data-running @endif>
        <table class="table">
            <thead><tr><th>Candidate</th><th>Submitted</th><th class="text-right">Unmarked</th><th class="text-right">Score so far</th><th>Result</th><th></th></tr></thead>
            <tbody class="divide-y divide-line">
            @forelse ($attempts as $a)
                <tr>
                    <td class="min-w-40 font-medium">{{ $a->user->name }}<br><span class="text-xs whitespace-nowrap text-slate-500">{{ $a->user->username }}</span></td>
                    <td>@dt($a->submitted_at)</td>
                    <td class="text-right">{{ $a->pending_evaluation_count ?: '—' }}@if ($a->suggested_count)<span class="block text-xs whitespace-nowrap text-sky-800">{{ $a->suggested_count }} AI {{ Str::plural('suggestion', $a->suggested_count) }}</span>@endif @if ($a->suggesting_count)<span class="block text-xs whitespace-nowrap text-slate-500">{{ $a->suggesting_count }} in progress</span>@endif</td>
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
