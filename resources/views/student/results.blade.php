<x-layouts.student title="Results">
    <h1 class="page-title mb-6">My results</h1>
    <div class="card overflow-hidden">
        <table class="table">
            <thead><tr><th>Examination</th><th>Submitted</th><th class="text-right">Score</th><th>Status</th><th></th></tr></thead>
            <tbody class="divide-y divide-line">
            @forelse ($attempts as $a)
                @php($visible = \App\Services\Exam\ResultService::visibleToStudent($a))
                <tr>
                    <td class="font-medium text-ink">{{ $a->exam->title }}</td>
                    <td>@dt($a->submitted_at)</td>
                    <td class="text-right">{{ $visible ? \App\Support\Format::marks($a->score).' / '.\App\Support\Format::marks($a->max_score) : '—' }}</td>
                    <td>@if ($visible)<span class="{{ $a->passed === false ? 'badge-red' : 'badge-green' }}">{{ $a->passed === null ? 'Published' : ($a->passed ? 'Passed' : 'Not passed') }}</span>@else<span class="badge-gray">Not yet published</span>@endif</td>
                    <td class="text-right">@if ($visible)<a href="{{ route('student.results.show', $a) }}" class="btn-secondary btn-sm">View</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5"><x-empty title="No results yet" icon="check-circle" /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.student>
