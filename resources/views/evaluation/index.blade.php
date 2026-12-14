<x-layouts.app title="Marking">
    <h1 class="page-title mb-1">Marking</h1>
    <p class="muted mb-6">Answers that need an examiner: written answers, and multiple-choice answers to questions without an answer key.</p>
    <div class="card overflow-hidden">
        <table class="table">
            <thead><tr><th>Examination</th><th>Date</th><th class="text-right">Submitted</th><th class="text-right">Need marking</th><th></th></tr></thead>
            <tbody class="divide-y divide-line">
            @forelse ($exams as $e)
                <tr>
                    <td class="font-medium">{{ $e->title }}<br><span class="text-xs text-slate-500">{{ $e->code }}</span></td>
                    <td>@date($e->starts_at)</td>
                    <td class="text-right">{{ $e->finished_count }}</td>
                    <td class="text-right">@if ($e->pending_count)<span class="badge-amber">{{ $e->pending_count }} attempt(s)</span>@else<span class="badge-green">Done</span>@endif</td>
                    <td class="text-right"><a href="{{ route('evaluation.exam', $e) }}" class="btn-secondary btn-sm">Open</a></td>
                </tr>
            @empty
                <tr><td colspan="5"><x-empty title="Nothing to mark" icon="pencil">Examinations you are assigned to as examiner appear here once candidates have submitted.</x-empty></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $exams->links() }}</div>
</x-layouts.app>
