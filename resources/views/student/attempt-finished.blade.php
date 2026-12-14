<x-layouts.student title="Examination submitted">
    <div class="mx-auto max-w-lg">
        <div class="card card-body text-center">
            <x-icon name="check-circle" class="mx-auto size-14 text-emerald-600" />
            <h1 class="mt-3 font-display text-2xl font-semibold">Examination submitted</h1>
            <p class="mt-1 text-slate-600">{{ $attempt->exam->title }}</p>
            <p class="text-sm text-slate-500">Submitted @dt($attempt->submitted_at){{ $attempt->submit_reason === 'timeout' ? ' (time ended)' : '' }}</p>
            <dl class="mt-6 grid {{ $review ? 'grid-cols-2 sm:grid-cols-4' : 'grid-cols-3' }} gap-3 text-center" data-testid="finished-counts">
                <div class="rounded-lg bg-slate-50 p-3"><dt class="text-xs text-slate-500">Questions</dt><dd class="text-xl font-semibold">{{ $total }}</dd></div>
                <div class="rounded-lg bg-emerald-50 p-3"><dt class="text-xs text-emerald-800">Saved</dt><dd class="text-xl font-semibold">{{ $saved }}</dd></div>
                @if ($review)<div class="rounded-lg bg-sky-50 p-3"><dt class="text-xs text-sky-800">Marked for review</dt><dd class="text-xl font-semibold">{{ $review }}</dd></div>@endif
                <div class="rounded-lg bg-slate-50 p-3"><dt class="text-xs text-slate-500">Not answered</dt><dd class="text-xl font-semibold">{{ $unanswered }}</dd></div>
            </dl>
            @if ($review)
                <p class="mt-3 rounded-lg bg-sky-50 p-3 text-left text-sm text-sky-900">{{ $review }} {{ \Illuminate\Support\Str::plural('answer', $review) }} {{ $review === 1 ? 'was' : 'were' }} still marked for review when the examination was submitted and {{ $review === 1 ? 'is' : 'are' }} not scored.</p>
            @endif
            <p class="mt-6 text-sm text-slate-600">
                @if ($attempt->result_status === 'published')
                    Your result is available.
                @else
                    Your result will be shown here once it has been published by the examination office.
                @endif
            </p>
            <div class="mt-6 flex justify-center gap-2">
                @if ($attempt->result_status === 'published')<a href="{{ route('student.results.show', $attempt) }}" class="btn-primary">View result</a>@endif
                <a href="{{ route('student.dashboard') }}" class="btn-secondary">Back to home</a>
            </div>
        </div>
    </div>
</x-layouts.student>
