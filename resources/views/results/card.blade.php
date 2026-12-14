{{--
    Printable statement of result. Rendered only for published results (the controller authorises
    through ExamAttemptPolicy::viewResult), so it never shows provisional marks.
--}}
@php
    use App\Support\Format;
    $exam = $attempt->exam;
    $organization = app(\App\Services\SettingsService::class)->get('general.organization');
    $verifyUrl = $attempt->verification_code ? route('results.verify', ['code' => $attempt->verification_code]) : null;
@endphp
<article class="card result-card mx-auto max-w-3xl overflow-hidden animate-pop print:max-w-none print:border-slate-300">
    <header class="flex items-center justify-between gap-4 border-b border-line bg-gradient-to-r from-brand-tint/70 to-white px-6 py-5">
        <div class="flex items-center gap-3">
            <x-logo class="h-11" />
            <div>
                <p class="font-display text-lg leading-tight font-semibold">{{ $organization ?: config('app.name') }}</p>
                <p class="text-xs tracking-wider text-slate-500 uppercase">Statement of examination result</p>
            </div>
        </div>
        @if ($attempt->passed !== null)
            <span class="{{ $attempt->passed ? 'badge-green' : 'badge-red' }} px-4 py-1 text-sm tracking-wide">{{ $attempt->passed ? 'PASSED' : 'NOT PASSED' }}</span>
        @endif
    </header>

    <div class="card-body space-y-6">
        <section class="flex flex-col gap-5 sm:flex-row sm:items-start">
            <x-avatar :user="$attempt->user" size="xl" class="rounded-xl" />
            <dl class="grid flex-1 grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">Candidate</dt><dd class="font-semibold">{{ $attempt->user->name }}</dd></div>
                <div><dt class="text-slate-500">Registration no.</dt><dd class="font-mono font-semibold">{{ $attempt->user->profile?->registration_no ?? $attempt->user->username }}</dd></div>
                <div><dt class="text-slate-500">Examination</dt><dd class="font-semibold">{{ $exam->title }}</dd></div>
                <div><dt class="text-slate-500">Code</dt><dd class="font-mono font-semibold">{{ $exam->code }}</dd></div>
                @if ($exam->course)<div><dt class="text-slate-500">Course</dt><dd class="font-semibold">{{ $exam->course->label() }}</dd></div>@endif
                <div><dt class="text-slate-500">Date of examination</dt><dd class="font-semibold">@date($attempt->started_at ?? $exam->starts_at)</dd></div>
            </dl>
        </section>

        <section class="grid grid-cols-2 gap-3 sm:grid-cols-4" aria-label="Score summary">
            <div class="rounded-xl bg-brand-tint p-4 text-center"><p class="text-xs text-brand-dark">Score</p><p class="num font-display text-2xl font-bold text-brand-dark">{{ Format::marks($attempt->score) }}<span class="text-base font-medium"> / {{ Format::marks($attempt->max_score) }}</span></p></div>
            <div class="rounded-xl bg-slate-50 p-4 text-center"><p class="text-xs text-slate-500">Percentage</p><p class="num font-display text-2xl font-bold">{{ Format::marks($attempt->percentage) }}%</p></div>
            <div class="rounded-xl bg-emerald-50 p-4 text-center"><p class="text-xs text-emerald-800">Correct</p><p class="num font-display text-2xl font-bold text-emerald-800">{{ $attempt->correct_count ?? 0 }}</p></div>
            <div class="rounded-xl bg-red-50 p-4 text-center"><p class="text-xs text-red-800">Incorrect</p><p class="num font-display text-2xl font-bold text-red-800">{{ $attempt->incorrect_count ?? 0 }}</p></div>
        </section>

        <table class="table">
            <tbody class="divide-y divide-line">
                <tr><td>Questions</td><td class="text-right">{{ $attempt->question_count }}</td></tr>
                <tr><td>Answered</td><td class="text-right">{{ $attempt->answered_count }}</td></tr>
                <tr><td>Not answered</td><td class="text-right">{{ $attempt->unanswered_count }}</td></tr>
                @if ($exam->passing_marks !== null)<tr><td>Passing marks</td><td class="text-right">{{ Format::marks($exam->passing_marks) }}</td></tr>@endif
                <tr><td>Negative marking</td><td class="text-right">{{ $exam->negative_marking ? 'Applied' : 'Not applied' }}</td></tr>
                <tr><td>Result published</td><td class="text-right">@dt($attempt->published_at)</td></tr>
            </tbody>
        </table>
    </div>

    @if ($verifyUrl)
        <footer class="flex flex-col gap-2 border-t border-dashed border-line bg-slate-50/70 px-6 py-4 text-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs tracking-wider text-slate-500 uppercase">Verification code</p>
                <p class="font-mono text-lg font-semibold tracking-[0.2em]">{{ $attempt->verification_code }}</p>
            </div>
            <p class="max-w-sm text-xs text-slate-500 sm:text-right">Anyone can confirm this result is genuine at<br><a href="{{ $verifyUrl }}" class="link break-all">{{ route('results.verify') }}</a></p>
        </footer>
    @endif
</article>
<p class="mx-auto mt-3 hidden max-w-3xl text-center text-[10px] text-slate-400 print:block">Printed @dt(now()) · This statement is valid only if the verification code matches a published result.</p>
