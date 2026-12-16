{{--
    "How to use this screen" dialog for the candidate examination screen.
    Opened from the information button in the title bar (or the ? key). The countdown keeps running.
    Expects: $exam, $attempt, $total, $payload, $defaultInstructions, $violationText.
--}}
@php
    $totalMarks = collect($payload['questions'])->sum('marks');
    $hasWritten = collect($payload['questions'])->contains(fn ($q) => in_array($q['type'], ['short', 'long'], true));
    $hasMultiple = collect($payload['questions'])->contains(fn ($q) => $q['type'] === 'mcq_multiple');
    // The paper's instructions are formatted text (rich editor); the examination's own are plain lines added to them.
    $paperInstructions = \App\Support\RichText::clean($exam->paper?->instructions);
    $examLines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $exam->instructions))));
    $generalLines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $defaultInstructions))));
    $maxViolations = (int) $exam->max_violations;
    $img = fn ($name) => asset('images/exam-help/'.$name.'.png');
    $violationRule = ($exam->require_fullscreen ? 'This examination runs in full-screen mode. Leaving full screen or switching' : 'Switching')
        .' to another tab, window or program is recorded and may be reviewed by the invigilator.';
    if ($maxViolations > 0) {
        $violationRule .= ' After '.$maxViolations.' '.\Illuminate\Support\Str::plural('time', $maxViolations).', '.match ($exam->violation_action) {
            'auto_submit' => 'your examination is <strong>submitted automatically</strong>.',
            'flag' => 'the invigilator is <strong>notified</strong>.',
            default => 'it stays on record.',
        };
    }
    $resultRule = match (true) {
        $exam->result_policy === 'instant' => 'Your result appears as soon as it is ready'.($hasWritten ? ' (written answers are marked by an examiner first).' : '.'),
        $exam->result_policy === 'scheduled' && $exam->result_publish_at => 'Results are published on '.\App\Support\Format::dateTime($exam->result_publish_at).'.',
        default => 'Results are shown only after they have been checked and published.',
    };
@endphp
<div x-show="showHelp" class="fixed inset-0 z-50 flex items-end justify-center bg-black/50 sm:items-center sm:p-4" role="dialog" aria-modal="true" aria-labelledby="help-title"
     @keydown.escape.window="showHelp && (showHelp = false)" style="display: none">
    <div class="flex max-h-[92dvh] w-full max-w-4xl flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl" x-trap.noscroll="showHelp" @click.outside="showHelp = false">
        {{-- Header --}}
        <div class="flex shrink-0 items-start gap-3 border-b border-line px-4 py-3 sm:px-6">
            <span class="mt-0.5 grid size-9 shrink-0 place-items-center rounded-full bg-brand-tint text-brand"><x-icon name="information" class="size-5" /></span>
            <div class="min-w-0 flex-1">
                <h2 id="help-title" class="font-display text-base font-semibold text-ink sm:text-lg">How to use the examination screen</h2>
                <p class="text-xs text-slate-500 sm:hidden">The timer keeps running.</p>
                <p class="hidden text-sm text-slate-500 sm:block">The timer keeps running while this guide is open. Close it with <kbd class="kbd">Esc</kbd> or the button below.</p>
            </div>
            <button type="button" class="rounded-md p-1.5 text-slate-500 hover:bg-slate-100 hover:text-ink" @click="showHelp = false" aria-label="Close the guide"><x-icon name="x" class="size-5" /></button>
        </div>

        {{-- Tabs --}}
        <div class="flex shrink-0 gap-1 overflow-x-auto border-b border-line px-3 sm:px-5" role="tablist" aria-label="Guide sections">
            @foreach (['instructions' => 'Instructions', 'screen' => 'Screen guide', 'steps' => 'Step by step', 'shortcuts' => 'Keyboard shortcuts', 'rules' => 'Rules'] as $key => $label)
                <button type="button" role="tab" id="help-tab-{{ $key }}" aria-controls="help-panel-{{ $key }}" :aria-selected="helpTab === '{{ $key }}'" :tabindex="helpTab === '{{ $key }}' ? 0 : -1"
                        class="shrink-0 border-b-2 px-3 py-2.5 text-sm font-semibold whitespace-nowrap"
                        :class="helpTab === '{{ $key }}' ? 'border-brand text-brand' : 'border-transparent text-slate-500 hover:text-ink'"
                        @click="helpTab = '{{ $key }}'; $refs.helpBody.scrollTop = 0">{{ $label }}</button>
            @endforeach
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-5 text-sm leading-relaxed text-slate-700 sm:px-6" x-ref="helpBody">

            {{-- 1. Instructions --}}
            <section x-show="helpTab === 'instructions'" id="help-panel-instructions" role="tabpanel" aria-labelledby="help-tab-instructions" class="space-y-5">
                <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="rounded-lg bg-slate-50 p-3"><dt class="text-xs text-slate-500">Questions</dt><dd class="text-base font-semibold text-ink">{{ $total }}</dd></div>
                    <div class="rounded-lg bg-slate-50 p-3"><dt class="text-xs text-slate-500">Total marks</dt><dd class="text-base font-semibold text-ink">{{ rtrim(rtrim(number_format((float) $totalMarks, 2), '0'), '.') }}</dd></div>
                    <div class="rounded-lg bg-slate-50 p-3"><dt class="text-xs text-slate-500">Time allowed</dt><dd class="text-base font-semibold text-ink">{{ \App\Support\Format::duration($exam->duration_minutes) }}</dd></div>
                    <div class="rounded-lg bg-slate-50 p-3"><dt class="text-xs text-slate-500">Negative marking</dt><dd class="text-base font-semibold text-ink">{{ $exam->negative_marking ? 'Yes' : 'No' }}</dd></div>
                    <div class="col-span-2 rounded-lg bg-slate-50 p-3"><dt class="text-xs text-slate-500">You started at</dt><dd class="font-semibold text-ink">@dt($attempt->started_at)</dd></div>
                    <div class="col-span-2 rounded-lg bg-red-50 p-3"><dt class="text-xs text-red-700">Your examination ends at</dt><dd class="font-semibold text-red-800">@dt($attempt->deadline_at)</dd></div>
                </dl>

                <ol class="list-decimal space-y-2 pl-5 marker:font-semibold marker:text-brand">
                    <li>Your examination ends at <strong>@dt($attempt->deadline_at)</strong>. The timer on the right shows the time left in hours, minutes and seconds.
                        @if ($exam->timing_mode === 'fixed_window') All candidates finish at the same time, so starting late leaves you less time. @endif</li>
                    <li>You can go to any question at any time by clicking its number in the question panel on the right (on a phone, tap <strong>Questions</strong> in the title bar), whether it is saved, marked for review or not attempted.</li>
                    <li>When you choose an answer, the question is <strong class="text-sky-700">marked for review</strong> (blue) until you press <strong>Save &amp; Next</strong>.</li>
                    <li><strong>Save &amp; Next</strong> confirms your answer (the question turns <strong class="text-emerald-700">green</strong>) and shows the next question.</li>
                    <li>If no answer is chosen or written, <strong>Save &amp; Next</strong> stays disabled.</li>
                    <li class="font-semibold text-sky-900">A question still <span class="text-sky-700">marked for review</span> (blue) when the examination is submitted is <span class="underline">not scored</span>. Press <strong>Save &amp; Next</strong> or <strong>Save All Reviewed</strong> to save it (green) before you submit or the time runs out.</li>
                    <li>Question colours: <span class="font-semibold text-amber-600">orange</span> = not attempted, <span class="font-semibold text-sky-700">blue</span> = marked for review, <span class="font-semibold text-emerald-700">green</span> = saved.</li>
                    @if ($exam->negative_marking)
                        <li>Wrong saved answers lose marks. The amount is shown on each question (for example <span class="rounded bg-red-100 px-1.5 py-0.5 text-xs font-medium text-red-800">−0.25 if wrong</span>). A question you leave unanswered, or still marked for review, loses nothing.</li>
                    @endif
                    <li>Your examination is <strong>submitted automatically</strong> when the time ends. Only answers saved by then are scored.</li>
                </ol>

                @if ($paperInstructions || $examLines)
                    <div class="rounded-lg border border-line p-4">
                        <h3 class="mb-2 font-semibold text-ink">Instructions for this examination</h3>
                        @if ($paperInstructions)<div class="prose-exam prose-exam-sm mb-2">{!! $paperInstructions !!}</div>@endif
                        <ul class="space-y-1.5">
                            @foreach ($examLines as $line)<li class="flex gap-2"><span class="text-brand">•</span><span>{{ $line }}</span></li>@endforeach
                        </ul>
                    </div>
                @endif
                @if ($generalLines)
                    <div class="rounded-lg border border-line p-4">
                        <h3 class="mb-2 font-semibold text-ink">General instructions</h3>
                        <ul class="space-y-1.5">
                            @foreach ($generalLines as $line)<li class="flex gap-2"><span class="text-brand">•</span><span>{{ $line }}</span></li>@endforeach
                        </ul>
                    </div>
                @endif
            </section>

            {{-- 2. Screen guide with screenshots --}}
            <section x-show="helpTab === 'screen'" id="help-panel-screen" role="tabpanel" aria-labelledby="help-tab-screen" class="space-y-6">
                <figure class="space-y-2">
                    <img src="{{ $img('overview') }}" alt="The whole examination screen: question at the top left, answer below it, buttons at the bottom and the timer with the question panel on the right." class="w-full rounded-lg border border-line" loading="lazy">
                    <figcaption class="text-slate-600">The whole screen. The <strong>question</strong> is at the top left and your <strong>answer</strong> below it. The <strong>buttons</strong> are along the bottom. The <strong>timer, question numbers and summary</strong> are on the right. On a phone the right-hand panel opens from the <strong>Questions</strong> button in the title bar.</figcaption>
                </figure>

                @foreach ([
                    ['question', '1. Question area', 'Shows the question number (for example "Question No : 6 of 10"), its section, the marks it carries and, when negative marking applies, how much a wrong answer costs. A long question scrolls inside this area.'],
                    ['options', '2. Options area', 'Click an option (or the round button next to it) to choose it. '.($hasMultiple ? 'When the strip says "Select all correct options", tick every correct option; click again to untick. ' : '').'The chosen option is outlined in blue while it is marked for review and in green once saved. "Clear answer" at the bottom removes your answer. Long options scroll inside this area.'],
                    ...($hasWritten ? [['written-answer', '3. Written answers', 'For written questions, type in the answer box. The toolbar gives bold, italic, underline, subscript, superscript, lists, formulas (Σ) and special symbols (Ω), plus undo and redo. Your text is saved automatically a moment after you stop typing. Press Save & Next when the answer is final.']] : []),
                    ['timer', 'Timer', 'Hours, minutes and seconds left. The rings turn red in the last five minutes and a red notice appears below the title bar. When the panel is hidden, or on a phone, a compact timer is shown in the title bar.'],
                    ['navigation', 'Question navigation and status', 'Every question number, grouped by section. Click a number to open that question. Orange = not attempted, blue = marked for review, green = saved. The question you are on has a dark outline.'],
                    ['summary', 'Overall summary', 'How many questions are not attempted, marked for review and saved, with percentages.'],
                    ['actions', 'Control buttons', 'Previous / Next move between questions without changing anything. Save & Next confirms the current answer and moves on. Save All Reviewed saves every blue answer at once – only saved answers are scored. Submit Exam ends the examination after you confirm.'],
                    ['submit', 'Submitting', 'Before submitting you see how many questions are not attempted, marked for review and saved. If any answers are still marked for review you are warned that they will not be scored, with a button to save them all. Press "Go back" to keep working, or "Yes, submit now" to finish. After submitting you cannot change any answer.'],
                ] as [$file, $title, $text])
                    <figure class="grid items-start gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] sm:gap-5">
                        <img src="{{ $img($file) }}" alt="Screenshot: {{ $title }}" class="w-full rounded-lg border border-line" loading="lazy">
                        <figcaption class="order-first sm:order-none"><h3 class="mb-1 font-semibold text-ink">{{ $title }}</h3><p>{{ $text }}</p></figcaption>
                    </figure>
                @endforeach

                <div class="rounded-lg bg-slate-50 p-4">
                    <h3 class="mb-1 font-semibold text-ink">Title bar</h3>
                    <ul class="space-y-1.5">
                        <li class="flex gap-2"><span class="text-brand">•</span><span><strong>Save status</strong>: "All answers saved", "Saving…" or "Connection problem – retrying". If you see a connection problem, keep working; your answers are kept and sent when the connection returns.</span></li>
                        <li class="flex gap-2"><span class="text-brand">•</span><span>The <x-icon name="information" class="inline size-4 align-text-bottom" /> button opens this guide.</span></li>
                        <li class="flex gap-2"><span class="text-brand">•</span><span>On large screens the small arrow on the edge of the right-hand panel hides or shows the panel to give the question more room.</span></li>
                    </ul>
                </div>
            </section>

            {{-- 3. Step by step --}}
            <section x-show="helpTab === 'steps'" id="help-panel-steps" role="tabpanel" aria-labelledby="help-tab-steps" class="space-y-4">
                <ol class="space-y-3">
                    @foreach ([
                        ['Read the question', 'Read the question at the top. If it is long, scroll inside the question area.'],
                        ['Answer it', 'Click an option'.($hasWritten ? ', or type in the answer box for a written question' : '').'. The question turns blue: "Marked for review".'],
                        ['Confirm it', 'Press Save & Next (or Enter). The question turns green and the next question opens.'],
                        ['Not sure yet?', 'Leave it blue and move on with Next. Come back later by clicking its number in the question panel. Remember: a blue answer is not scored until you save it.'],
                        ['Change an answer', 'Open the question, choose a different option or edit your text, then press Save & Next again. "Clear answer" removes the answer completely.'],
                        ['Check your progress', 'Look at the question panel and the overall summary. Orange questions have no answer yet.'],
                        ['Save the rest', 'Press Save All Reviewed to save every blue answer in one go. Blue answers that are not saved are not scored.'],
                        ['Submit', 'Press Submit Exam, check the counts, then press "Yes, submit now". If the time runs out first, your examination is submitted for you.'],
                    ] as $i => [$title, $text])
                        <li class="flex gap-3">
                            <span class="grid size-7 shrink-0 place-items-center rounded-full bg-brand text-xs font-bold text-white">{{ $i + 1 }}</span>
                            <div><p class="font-semibold text-ink">{{ $title }}</p><p>{{ $text }}</p></div>
                        </li>
                    @endforeach
                </ol>
            </section>

            {{-- 4. Keyboard shortcuts --}}
            <section x-show="helpTab === 'shortcuts'" id="help-panel-shortcuts" role="tabpanel" aria-labelledby="help-tab-shortcuts" class="space-y-4">
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b border-line text-xs text-slate-500 uppercase"><th class="py-2 pr-4 font-semibold">Key</th><th class="py-2 font-semibold">What it does</th></tr></thead>
                    <tbody class="divide-y divide-line">
                        <tr><td class="py-2 pr-4"><kbd class="kbd">→</kbd></td><td class="py-2">Next question</td></tr>
                        <tr><td class="py-2 pr-4"><kbd class="kbd">←</kbd></td><td class="py-2">Previous question</td></tr>
                        <tr><td class="py-2 pr-4"><kbd class="kbd">1</kbd> – <kbd class="kbd">9</kbd></td><td class="py-2">Choose option A, B, C… (on a "select all" question, press again to untick)</td></tr>
                        <tr><td class="py-2 pr-4"><kbd class="kbd">Enter</kbd></td><td class="py-2">Save &amp; Next (only when the question has an answer)</td></tr>
                        <tr><td class="py-2 pr-4"><kbd class="kbd">Esc</kbd></td><td class="py-2">Close this guide, the submit dialog or the question drawer</td></tr>
                        <tr><td class="py-2 pr-4"><kbd class="kbd">?</kbd></td><td class="py-2">Open this guide</td></tr>
                        <tr><td class="py-2 pr-4"><kbd class="kbd">Tab</kbd></td><td class="py-2">Move between buttons and options; <kbd class="kbd">Space</kbd> presses the focused button</td></tr>
                    </tbody>
                </table>
                <p class="rounded-lg bg-amber-50 p-3 text-amber-900">While you are typing in a written answer, the keys above type normally (arrows move the cursor, Enter starts a new line). Click outside the answer box to use the shortcuts again.</p>
                @if ($hasWritten)
                    <div>
                        <h3 class="mb-2 font-semibold text-ink">In the written-answer box</h3>
                        <table class="w-full text-left text-sm"><tbody class="divide-y divide-line">
                            <tr><td class="py-2 pr-4"><kbd class="kbd">Ctrl</kbd> + <kbd class="kbd">B</kbd> / <kbd class="kbd">I</kbd> / <kbd class="kbd">U</kbd></td><td class="py-2">Bold / italic / underline</td></tr>
                            <tr><td class="py-2 pr-4"><kbd class="kbd">Ctrl</kbd> + <kbd class="kbd">Z</kbd> / <kbd class="kbd">Y</kbd></td><td class="py-2">Undo / redo</td></tr>
                        </tbody></table>
                    </div>
                @endif
            </section>

            {{-- 5. Rules --}}
            <section x-show="helpTab === 'rules'" id="help-panel-rules" role="tabpanel" aria-labelledby="help-tab-rules" class="space-y-4">
                <ul class="space-y-3">
                    <li class="flex gap-3"><x-icon name="clock" class="mt-0.5 size-5 shrink-0 text-brand" /><span><strong>Time.</strong> The time limit is set by the server, not by your computer. Changing your computer's clock or reloading the page does not give you more time. When the time ends, your examination is submitted automatically and only saved answers are scored.</span></li>
                    <li class="flex gap-3"><x-icon name="check-circle" class="mt-0.5 size-5 shrink-0 text-brand" /><span><strong>Scoring.</strong> Only <strong>saved (green)</strong> answers are scored. Answers still <strong>marked for review (blue)</strong> when the examination is submitted, and unanswered (orange) questions, score nothing. {{ $exam->negative_marking ? 'A wrong saved answer loses the marks shown on the question, so guessing can lower your score.' : '' }}</span></li>
                    <li class="flex gap-3"><x-icon name="refresh" class="mt-0.5 size-5 shrink-0 text-brand" /><span><strong>Saving and connection problems.</strong> Every change is saved automatically. If the connection drops, keep working: your answers are kept on this computer and sent when the connection returns. Do not close the browser while the title bar says "Saving…" or "Connection problem".</span></li>
                    <li class="flex gap-3"><x-icon name="arrow-right" class="mt-0.5 size-5 shrink-0 text-brand" /><span><strong>If you are disconnected or the browser closes,</strong> sign in again and open the examination: you continue where you left off with your saved answers. The timer does not stop while you are away.</span></li>
                    <li class="flex gap-3"><x-icon name="eye" class="mt-0.5 size-5 shrink-0 text-brand" /><span><strong>Stay on this screen.</strong> {!! $violationRule !!}</span></li>
                    @if ($exam->camera_monitoring)
                        <li class="flex gap-3"><x-icon name="eye" class="mt-0.5 size-5 shrink-0 text-brand" /><span><strong>Camera monitoring is on.</strong> Your camera is checked on this computer; no video is sent or stored{{ $exam->camera_evidence ? ', but one still photo is saved as evidence at each camera alert' : '' }}. An alert is raised when your face is not visible or more than one face is in view for a few seconds{{ $exam->camera_detect_looking_away ? ', when you keep looking away from the screen (looking at the keyboard while typing is fine)' : '' }}{{ $exam->camera_detect_objects ? ', or when a phone, book or laptop is seen' : '' }}.
                            @if ($exam->camera_counts_as_violation || $exam->camera_max_alerts)
                                {{ $exam->camera_counts_as_violation ? 'Each alert counts as a violation.' : '' }} {{ $exam->camera_max_alerts ? 'After '.$exam->camera_max_alerts.' alerts your examination is submitted automatically.' : '' }}
                                Keep your camera on: while it is off, the examination screen is covered until it is back, and the time keeps running.
                            @else
                                Alerts never submit your examination.
                            @endif</span></li>
                    @endif
                    <li class="flex gap-3"><x-icon name="lock" class="mt-0.5 size-5 shrink-0 text-brand" /><span><strong>Question text</strong> cannot be selected or copied.</span></li>
                    <li class="flex gap-3"><x-icon name="warning" class="mt-0.5 size-5 shrink-0 text-red-600" /><span><strong>Submitting is final.</strong> After you submit, or the time runs out, you cannot change any answer. {{ $resultRule }}</span></li>
                </ul>
            </section>
        </div>

        <div class="flex shrink-0 items-center justify-between gap-3 border-t border-line px-4 py-3 sm:px-6">
            <p class="hidden text-xs text-slate-500 sm:block">Press <kbd class="kbd">?</kbd> at any time to open this guide again.</p>
            <button type="button" class="btn-primary ml-auto" @click="showHelp = false">Back to the examination</button>
        </div>
    </div>
</div>
