<x-layouts.student title="My exams">
    <h1 class="page-title mb-6">My examinations</h1>
    <div class="card overflow-hidden">
        <table class="table">
            <thead><tr><th>Examination</th><th>Date &amp; time</th><th>Registration</th><th>Status</th><th></th></tr></thead>
            <tbody class="divide-y divide-line">
            @forelse ($registrations as $reg)
                @php($exam = $reg->exam)
                @php($attempt = ($attempts[$exam->id] ?? collect())->sortByDesc('attempt_no')->first())
                <tr>
                    <td><span class="font-medium text-ink">{{ $exam->title }}</span><br><span class="text-xs text-slate-500">{{ $exam->code }}{{ $exam->course ? ' · '.$exam->course->name : '' }}</span></td>
                    <td class="whitespace-nowrap">@dt($exam->starts_at)<br><span class="text-xs text-slate-500">{{ \App\Support\Format::duration($exam->duration_minutes) }}</span></td>
                    <td><span class="{{ $reg->status === 'approved' ? 'badge-green' : ($reg->status === 'pending' ? 'badge-amber' : 'badge-gray') }}">{{ \App\Models\ExamRegistration::STATUSES[$reg->status] }}</span></td>
                    <td>
                        @if ($attempt && $attempt->isInProgress())<span class="badge-amber">In progress</span>
                        @elseif ($attempt)<span class="badge-gray">Submitted</span>
                        @elseif ($exam->state() === 'completed' && $reg->status !== 'cancelled')<span class="badge-red">Missed</span>
                        @else<span class="badge-blue">{{ \Illuminate\Support\Str::headline($exam->state() === 'running' ? 'Open now' : $exam->state()) }}</span>@endif
                    </td>
                    <td class="text-right whitespace-nowrap">
                        @if ($attempt && $attempt->isInProgress())
                            <a class="btn-primary btn-sm" href="{{ route('attempt.take', $attempt) }}">Continue</a>
                        @elseif ($attempt && $attempt->result_status === 'published')
                            <a class="btn-secondary btn-sm" href="{{ route('student.results.show', $attempt) }}">Result</a>
                        @elseif (! $attempt && $reg->status !== 'cancelled' && $exam->status === 'scheduled' && $exam->ends_at->isFuture())
                            <a class="btn-secondary btn-sm" href="{{ route('student.exam.show', $exam) }}">Open</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><x-empty title="You are not registered for any examination" icon="calendar" /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.student>
