<x-layouts.student title="Result">
    <div class="no-print mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('student.results') }}" class="inline-flex items-center gap-1 text-sm text-slate-600 hover:text-ink"><x-icon name="arrow-left" class="size-4" /> All results</a>
        <div class="flex gap-2">
            @can('viewAnswerScript', $attempt)<a href="{{ route('student.results.script', $attempt) }}" class="btn-secondary">Answer sheet</a>@endcan
            <button type="button" onclick="window.print()" class="btn-primary"><x-icon name="download" class="size-4" /> Print / save as PDF</button>
        </div>
    </div>
    @if ($attempt->exam->allow_answer_review && auth()->user()->cannot('viewAnswerScript', $attempt))
        <p class="no-print mb-4 rounded-lg bg-sky-50 px-4 py-3 text-sm text-sky-900" role="status">
            Your answer sheet with the correct answers will be available here once the examination has closed for every candidate.
        </p>
    @endif
    @include('results.card', ['attempt' => $attempt])
</x-layouts.student>
