@php($exam = $attempt->exam)
@php($total = count($payload['questions']))
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    @include('partials.head', ['title' => $exam->title])
    @vite('resources/js/exam.js')
    <style>.no-select { user-select: none; -webkit-user-select: none; }</style>
</head>
{{--
    Candidate examination screen.
    Layout: title bar · question pane (header strip, question, options, action bar) · side panel
    (timer rings, question grid, summary). On small screens the side panel becomes a drawer and a
    compact timer stays in the title bar. No animations (body.exam-mode).
--}}
<body class="exam-mode h-full overflow-hidden bg-slate-100">
<div x-data="examApp(@js([
        'attempt' => $attempt->id,
        'heartbeat' => max(10, $heartbeat),
        'requireFullscreen' => (bool) $exam->require_fullscreen,
        'maxViolations' => (int) $exam->max_violations,
        'camera' => $exam->camera_monitoring ? ['base' => asset('vendor/mediapipe'), 'objects' => (bool) $exam->camera_detect_objects, 'lookingAway' => (bool) $exam->camera_detect_looking_away, 'required' => $exam->cameraRequired(), 'evidence' => (bool) $exam->camera_evidence] : null,
        'finishedUrl' => route('attempt.finished', $attempt),
        'urls' => [
            'state' => route('attempt.state', $attempt), 'save' => route('attempt.save', $attempt),
            'event' => route('attempt.event', $attempt), 'heartbeat' => route('attempt.heartbeat', $attempt),
            'submit' => route('attempt.submit', $attempt), 'snapshot' => route('attempt.snapshot', $attempt),
        ],
    ]))" x-cloak @keydown.window="keydown($event)" class="flex h-dvh flex-col">

    {{-- Title bar --}}
    <header class="z-30 flex h-14 shrink-0 items-center gap-3 bg-brand px-3 text-white shadow-md sm:px-5">
        <p class="min-w-0 flex-1 truncate font-display text-sm font-semibold tracking-wide uppercase sm:text-base">{{ $exam->title }}</p>

        <span class="hidden items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-1 text-xs font-medium md:inline-flex" aria-live="polite">
            <span class="size-2 rounded-full" :class="{ 'bg-emerald-300': saveState === 'saved', 'bg-sky-300': saveState === 'saving', 'bg-amber-300': saveState === 'retrying', 'bg-red-400': saveState === 'error' }"></span>
            <span x-text="{ saved: 'All answers saved', saving: 'Saving…', retrying: 'Connection problem – retrying', error: 'Not saved – check connection' }[saveState]"></span>
        </span>

        {{-- Compact timer: always on small screens, and on large screens while the side panel is hidden --}}
        <span class="rounded-md px-2.5 py-1 font-mono text-base font-bold tabular-nums" :class="[remaining <= 300 ? 'bg-red-600' : 'bg-white/15', panelOpen ? 'lg:hidden' : '']"
              role="timer" aria-label="Time remaining" x-text="clock"></span>

        {{-- Camera monitoring indicator: candidates always see when the camera is in use and what it reports,
             on every screen size (the label is shortened on phones). When the camera is off it retries on click. --}}
        <button type="button" x-show="camera" x-cloak class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-1 text-xs font-medium enabled:hover:bg-white/25 disabled:cursor-default"
                :disabled="camera !== 'off'" @click="startCamera()" :title="camera === 'off' ? 'Turn the camera on' : ''" aria-live="polite">
            <span class="size-2 rounded-full" :class="{ 'bg-emerald-300': camera === 'ok', 'bg-sky-300': camera === 'starting', 'bg-amber-300': camera === 'no_face' || camera === 'multiple_faces' || camera === 'looking_away', 'bg-slate-300': camera === 'off' }"></span>
            <span class="hidden md:inline" x-text="{ starting: 'Starting camera…', ok: 'Camera on', no_face: 'Camera: face not visible', multiple_faces: 'Camera: more than one face', looking_away: 'Camera: looking away', off: 'Camera off – turn on' }[camera]"></span>
            <span class="md:hidden" x-text="{ starting: 'Camera…', ok: 'Camera on', no_face: 'No face', multiple_faces: '2+ faces', looking_away: 'Looking away', off: 'Camera off' }[camera]"></span>
        </button>

        <div class="hidden items-center gap-2.5 sm:flex">
            <span class="max-w-48 truncate text-sm font-medium">{{ auth()->user()->name }}</span>
            <x-avatar :user="auth()->user()" size="sm" class="ring-2 ring-white/70" />
        </div>
        <button type="button" class="grid size-9 shrink-0 place-items-center rounded-full bg-white/15 hover:bg-white/25 focus-visible:outline-2 focus-visible:outline-white" @click="showHelp = true; helpTab = 'instructions'"
                aria-haspopup="dialog" aria-label="How to use this screen and examination instructions" title="How to use this screen (?)">
            <x-icon name="information" class="size-5" />
        </button>
        {{-- Small screens: open the drawer. Large screens use the edge handle beside the panel. --}}
        <button type="button" class="inline-flex items-center gap-1.5 rounded-md bg-white/15 px-2.5 py-1.5 text-sm font-medium hover:bg-white/25 lg:hidden" @click="paletteOpen = true" aria-controls="exam-panel" :aria-expanded="paletteOpen">
            <x-icon name="squares" class="size-4" /><span class="hidden sm:inline">Questions</span>
        </button>
    </header>
    <div x-show="!online" class="shrink-0 bg-amber-100 px-4 py-1.5 text-center text-sm font-medium text-amber-900" role="status">
        You appear to be offline. Keep working – your answers will be sent when the connection returns.
    </div>
    <div x-show="status === 'in_progress' && remaining > 0 && remaining <= 300" class="shrink-0 bg-red-50 px-4 py-1.5 text-center text-sm font-medium text-red-800" role="status" aria-live="polite">
        Less than <span x-text="remaining > 60 ? Math.ceil(remaining / 60) + ' minutes' : 'a minute'"></span> left. Your answers are submitted automatically when the time ends.
    </div>
    <div x-show="multiWindow && status === 'in_progress'" x-cloak class="shrink-0 bg-amber-100 px-4 py-1.5 text-center text-sm font-medium text-amber-900" role="alert" data-testid="multi-window-warning">
        This examination is also open in another tab, window or device. Please use only one: answers are saved from wherever you changed them last.
    </div>

    <div class="relative flex min-h-0 flex-1">
        {{-- Question pane --}}
        <main class="flex min-w-0 flex-1 flex-col">
            <template x-if="q">
                <div class="flex min-h-0 flex-1 flex-col">
                    <div class="mx-auto flex min-h-0 w-full max-w-6xl flex-1 flex-col gap-3 p-2 sm:p-4">
                        {{-- The question takes 30% of the height and the answer 70%; each scrolls inside itself when its content is long --}}
                        <section class="flex min-h-0 flex-[3_1_0%] flex-col overflow-hidden rounded-xl border border-line bg-white shadow-xs" aria-labelledby="question-heading">
                            <div class="flex shrink-0 flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-line bg-brand-tint px-4 py-2 text-sm font-semibold text-ink">
                                <h1 id="question-heading" tabindex="-1" class="focus:outline-none">Question No : <span x-text="q.n"></span> of {{ $total }}</h1>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span x-show="q.section" class="rounded bg-white/70 px-2 py-0.5 text-xs font-medium text-slate-600" x-text="q.section"></span>
                                    <span x-show="q.negative > 0" class="rounded bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800">−<span x-text="q.negative"></span> if wrong</span>
                                    <span>Mark(s) : <span x-text="q.marks"></span></span>
                                </div>
                            </div>
                            <div class="exam-scroll min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-3 sm:px-5 sm:py-4" x-ref="questionScroll" tabindex="0" aria-label="Question text">
                                <div class="prose-exam no-select max-w-none text-lg leading-relaxed font-semibold break-words text-ink sm:text-xl" x-html="q.body"
                                     x-effect="q.id; $nextTick(() => window.renderMath && window.renderMath($el))" dir="auto"></div>
                                <template x-if="q.attachment && q.attachment_is_image">
                                    <img :src="q.attachment" alt="Question figure" class="mt-3 max-h-72 max-w-full rounded-lg border border-line" loading="lazy">
                                </template>
                                <template x-if="q.attachment && !q.attachment_is_image">
                                    <a :href="q.attachment" target="_blank" rel="noopener" class="btn-secondary btn-sm mt-3">Open attached file</a>
                                </template>
                            </div>
                        </section>

                        
                        <section class="flex min-h-0 flex-[7_1_0%] flex-col overflow-hidden rounded-xl border border-line bg-white shadow-xs" aria-label="Answer">
                            <div class="flex shrink-0 items-center justify-between gap-3 border-b border-line bg-brand-tint/60 px-4 py-2 text-sm font-semibold text-ink">
                                <span x-text="q.type === 'mcq_multiple' ? 'Select all correct options:' : (q.type === 'mcq_single' ? 'Select an option:' : 'Write your answer:')"></span>
                                <span x-show="isAnswered(q)" class="text-xs font-medium" :class="q.review ? 'text-sky-700' : 'text-emerald-700'"
                                      x-text="q.review ? 'Marked for review' : 'Saved'"></span>
                            </div>
                            <div class="exam-scroll flex min-h-0 flex-1 flex-col overflow-y-auto overscroll-contain" x-ref="scroller">
                                {{-- MCQ options --}}
                                <template x-if="q.type === 'mcq_single' || q.type === 'mcq_multiple'">
                                    <fieldset class="grid gap-2 p-3 sm:p-4" aria-labelledby="question-heading">
                                        <template x-for="(opt, i) in q.options" :key="opt.id">
                                            <label class="flex min-h-12 cursor-pointer items-stretch gap-3 rounded-lg border-2 bg-white"
                                                   :class="q.selected.includes(opt.id) ? (q.review ? 'border-sky-600 bg-sky-50' : 'border-emerald-600 bg-emerald-50') : 'border-line hover:border-slate-400'">
                                                <span class="flex items-center pl-3">
                                                    <input :type="q.type === 'mcq_multiple' ? 'checkbox' : 'radio'" :name="'q' + q.id" class="size-5 accent-[var(--brand)]"
                                                           :checked="q.selected.includes(opt.id)" @change="choose(opt.id)" :disabled="status !== 'in_progress'"
                                                           :aria-label="'Option ' + opt.label">
                                                </span>
                                                <span class="w-6 shrink-0 self-center text-sm font-bold text-slate-500" x-text="opt.label + '.'"></span>
                                                <span class="prose-exam no-select min-w-0 flex-1 self-center py-2.5 pr-3 text-base leading-relaxed font-semibold break-words text-ink sm:text-lg" x-html="opt.body"
                                                      x-effect="opt.id; $nextTick(() => window.renderMath && window.renderMath($el))" dir="auto"></span>
                                            </label>
                                        </template>
                                    </fieldset>
                                </template>

                                {{-- Short / long answer: rich answer editor, with a plain box if it cannot load --}}
                                <template x-if="q.type === 'short' || q.type === 'long'">
                                    <div class="flex min-h-0 flex-1 flex-col p-3 sm:p-4">
                                        <div x-show="!answerFallback" class="rich-editor answer-editor flex min-h-32 flex-1 flex-col" :class="status !== 'in_progress' && 'pointer-events-none opacity-70'">
                                            <div x-show="answerLoading" class="space-y-2 p-3" aria-hidden="true"><div class="skeleton h-7 w-1/2"></div><div class="skeleton h-24"></div></div>
                                            <div class="flex min-h-0 flex-1 flex-col" x-init="mountAnswer($el)" x-effect="q.id; syncAnswer()" aria-label="Your answer"></div>
                                        </div>
                                        <template x-if="answerFallback">
                                            <textarea :id="'answer' + q.id" class="input min-h-32 flex-1 resize-none text-base leading-relaxed" dir="auto" aria-label="Your answer"
                                                      x-model="q.text" @input="typed(q)" :disabled="status !== 'in_progress'" spellcheck="false"></textarea>
                                        </template>
                                        <p class="help">Your answer is saved as you type. Press <strong>Save &amp; Next</strong> when it is final.</p>
                                    </div>
                                </template>
                            </div>
                            <div class="flex shrink-0 items-center gap-2 border-t border-line px-4 py-1.5 text-xs" x-show="isAnswered(q)">
                                <span class="text-slate-500" x-text="q.review ? 'Not scored until saved – press Save & Next.' : 'This answer is saved.'"></span>
                                <button type="button" class="ml-auto font-medium text-slate-500 underline hover:text-red-700" @click="clearAnswer()" :disabled="status !== 'in_progress'">Clear answer</button>
                            </div>
                        </section>
                    </div>

                    {{-- Action bar --}}
                    <nav class="shrink-0 border-t border-line bg-white" aria-label="Question actions">
                        <div class="mx-auto grid max-w-6xl grid-cols-2 gap-2 p-2 sm:flex sm:items-center sm:px-4">
                            <div class="flex overflow-hidden rounded-md shadow-xs">
                                <button type="button" class="inline-flex flex-1 items-center justify-center gap-1 bg-amber-500 px-3 py-2 text-sm font-semibold text-white hover:bg-amber-600 disabled:opacity-50" @click="prev()" :disabled="index === 0">
                                    <x-icon name="arrow-left" class="size-4" /> Previous</button>
                                <button type="button" class="inline-flex flex-1 items-center justify-center gap-1 border-l border-amber-600/40 bg-amber-500 px-3 py-2 text-sm font-semibold text-white hover:bg-amber-600 disabled:opacity-50" @click="next()" :disabled="index === questions.length - 1">
                                    Next <x-icon name="arrow-right" class="size-4" /></button>
                            </div>
                            <button type="button" class="inline-flex items-center justify-center gap-1.5 rounded-md bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                                    @click="saveNext()" :disabled="!isAnswered(q) || status !== 'in_progress'">
                                <x-icon name="check" class="size-4" /> Save &amp; Next</button>
                            <div class="hidden flex-1 sm:block"></div>
                            <button type="button" class="inline-flex items-center justify-center gap-1.5 rounded-md bg-brand px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-brand-dark disabled:opacity-50"
                                    @click="saveAllReviewed()" :disabled="!reviewCount || status !== 'in_progress'">
                                <x-icon name="check" class="size-4" /> <span class="sm:hidden">Save reviewed</span><span class="hidden sm:inline">Save All Reviewed</span></button>
                            <button type="button" class="inline-flex items-center justify-center gap-1.5 rounded-md bg-red-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-red-700"
                                    @click="showSubmit = true" :disabled="status !== 'in_progress'">
                                <x-icon name="arrow-right" class="size-4" /> Submit Exam</button>
                        </div>
                    </nav>
                </div>
            </template>
        </main>

        {{-- Edge handle to show/hide the side panel on large screens --}}
        <button type="button" class="exam-motion absolute top-1/2 z-20 hidden h-16 w-5 -translate-y-1/2 place-items-center rounded-l-md border border-r-0 border-line bg-white text-slate-500 shadow-sm transition-[right] duration-300 ease-out hover:bg-brand-tint hover:text-brand lg:grid"
                :class="panelOpen ? 'right-80 xl:right-[22rem]' : 'right-0'" @click="togglePanel()"
                :aria-label="panelOpen ? 'Hide the side panel' : 'Show the side panel'" aria-controls="exam-panel" :aria-expanded="panelOpen">
            <svg viewBox="0 0 24 24" class="exam-motion size-4 transition-transform duration-300" :class="panelOpen ? '' : 'rotate-180'" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
        </button>

        {{-- Side panel: timer, question grid, summary. A sliding drawer below the lg breakpoint; collapsible on large screens. --}}
        <div x-show="paletteOpen" x-transition.opacity.duration.200ms class="exam-motion fixed inset-0 z-40 bg-black/40 lg:hidden" @click="paletteOpen = false" aria-hidden="true"></div>
        <aside id="exam-panel"
               class="exam-motion fixed inset-y-0 right-0 z-50 w-80 max-w-[90vw] overflow-hidden border-l border-line bg-white shadow-xl transition-[transform,width] duration-300 ease-out lg:static lg:z-auto lg:max-w-none lg:translate-x-0 lg:shadow-none"
               :class="[paletteOpen ? 'translate-x-0' : 'translate-x-full', panelOpen ? 'lg:w-80 xl:w-[22rem]' : 'lg:w-0 lg:border-l-0']"
               aria-label="Timer and questions" :aria-hidden="!panelOpen && window.innerWidth >= 1024" @keydown.escape="paletteOpen = false">
            <div class="flex h-full w-80 max-w-[90vw] flex-col lg:max-w-none xl:w-[22rem]">
            <div class="flex items-center justify-between border-b border-line px-4 py-2 lg:hidden">
                <p class="font-display text-sm font-semibold">Questions</p>
                <button type="button" class="btn-icon" @click="paletteOpen = false" aria-label="Close"><x-icon name="x" class="size-5" /></button>
            </div>

            {{-- Timer rings --}}
            <div class="flex justify-around gap-2 border-b border-line px-3 py-3" role="timer" :aria-label="'Time remaining ' + clock">
                <template x-for="part in timeParts" :key="part.label">
                    <div class="relative size-20">
                        <svg viewBox="0 0 64 64" class="size-full -rotate-90" aria-hidden="true">
                            <circle cx="32" cy="32" r="29" fill="none" stroke="#E2E8F0" stroke-width="4" />
                            <circle cx="32" cy="32" r="29" fill="none" stroke-width="4" stroke-linecap="round" :stroke="remaining <= 300 ? '#DC2626' : part.color"
                                    stroke-dasharray="182.21" :stroke-dashoffset="182.21 * (1 - part.fraction)" />
                        </svg>
                        <div class="absolute inset-0 flex flex-col items-center justify-center leading-none">
                            <span class="text-[8px] font-semibold tracking-wide text-slate-500 uppercase" x-text="part.label"></span>
                            <span class="mt-0.5 font-mono text-xl font-bold tabular-nums" :class="remaining <= 300 ? 'text-red-700' : 'text-ink'" x-text="part.value"></span>
                        </div>
                    </div>
                </template>
            </div>

            {{-- Question grid --}}
            <div class="min-h-0 flex-1 overflow-y-auto p-3">
                <template x-for="section in sections" :key="section.name">
                    <div class="mb-3">
                        <p x-show="section.name" class="mb-1.5 text-xs font-semibold tracking-wide text-slate-500 uppercase" x-text="section.name"></p>
                        <div class="grid grid-cols-6 gap-1.5">
                            <template x-for="i in section.items" :key="i">
                                <button type="button" class="h-8 rounded text-xs font-bold tabular-nums text-white" :class="paletteClass(i)"
                                        @click="go(i)" x-text="questions[i].n" :aria-current="i === index ? 'true' : null"
                                        :aria-label="'Question ' + questions[i].n + ', ' + stateLabel(questions[i])"></button>
                            </template>
                        </div>
                    </div>
                </template>
            </div>

            {{-- Summary --}}
            <div class="border-t border-line p-3">
                <p class="mx-auto mb-3 w-fit rounded-full bg-brand px-6 py-1.5 text-sm font-semibold text-white shadow-sm">Overall Summary</p>
                <ul class="space-y-1.5 text-sm">
                    <li class="flex items-center gap-3"><span class="grid h-6 min-w-7 place-items-center rounded bg-amber-500 px-1 text-xs font-bold text-white" x-text="unansweredCount"></span> Not Attempted <span class="ml-auto text-slate-500" x-text="percent(unansweredCount)"></span></li>
                    <li class="flex items-center gap-3"><span class="grid h-6 min-w-7 place-items-center rounded bg-sky-600 px-1 text-xs font-bold text-white" x-text="reviewCount"></span> Marked for Review <span class="ml-auto text-slate-500" x-text="percent(reviewCount)"></span></li>
                    <li class="flex items-center gap-3"><span class="grid h-6 min-w-7 place-items-center rounded bg-emerald-600 px-1 text-xs font-bold text-white" x-text="savedCount"></span> Saved <span class="ml-auto text-slate-500" x-text="percent(savedCount)"></span></li>
                </ul>
                <p class="mt-3 hidden text-[11px] text-slate-400 lg:block">Keys: ← → move · 1–9 choose · Enter save &amp; next · ? help</p>
            </div>
            </div>
        </aside>
    </div>

    {{-- How to use this screen --}}
    @include('student.partials.exam-help')

    {{-- Submit confirmation --}}
    <div x-show="showSubmit" class="fixed inset-0 z-50 grid place-items-center bg-black/50 p-4" role="dialog" aria-modal="true" aria-labelledby="submit-title" @keydown.escape.window="!submitting && (showSubmit = false)">
        <div class="card w-full max-w-md" @click.outside="!submitting && (showSubmit = false)" x-trap.noscroll="showSubmit">
            <div class="card-body space-y-4">
                <h2 id="submit-title" class="font-display text-lg font-semibold">Submit your examination?</h2>
                <dl class="grid grid-cols-3 gap-2 text-center text-sm">
                    <div class="rounded-lg p-3" :class="unansweredCount ? 'bg-amber-50 text-amber-900' : 'bg-slate-50'"><dt>Not attempted</dt><dd class="text-xl font-semibold" x-text="unansweredCount"></dd></div>
                    <div class="rounded-lg bg-sky-50 p-3 text-sky-900"><dt>For review</dt><dd class="text-xl font-semibold" x-text="reviewCount"></dd></div>
                    <div class="rounded-lg bg-emerald-50 p-3 text-emerald-900"><dt>Saved</dt><dd class="text-xl font-semibold" x-text="savedCount"></dd></div>
                </dl>
                <div x-show="reviewCount" class="space-y-2 rounded-lg border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900" role="alert">
                    <p><strong x-text="reviewCount + (reviewCount === 1 ? ' answer is' : ' answers are')"></strong> still marked for review and <strong>will not be scored</strong> unless you save <span x-text="reviewCount === 1 ? 'it' : 'them'"></span>.</p>
                    <button type="button" class="btn-primary btn-sm" @click="saveAllReviewed()" :disabled="submitting"><x-icon name="check" class="size-4" /> Save all reviewed answers</button>
                </div>
                <p class="text-sm text-slate-600">After submitting you cannot change any answer.</p>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-secondary" @click="showSubmit = false" :disabled="submitting">Go back</button>
                    <button type="button" class="btn-danger" @click="submit()" :disabled="submitting">
                        <span x-show="!submitting">Yes, submit now</span><span x-show="submitting">Submitting…</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Camera required but off: the examination is covered until the camera is back (the timer keeps running).
         Camera off is never counted or submitted; the invigilator sees it. --}}
    <div x-show="cameraBlocked" x-cloak class="fixed inset-0 z-50 grid place-items-center bg-slate-900/80 p-4" role="alertdialog" aria-modal="true" aria-labelledby="camera-off-title">
        <div class="card w-full max-w-md">
            <div class="card-body space-y-3 text-center">
                <x-icon name="camera" class="mx-auto size-10 text-amber-600" />
                <p id="camera-off-title" class="font-display text-lg font-semibold">Turn your camera on to continue</p>
                <p class="text-sm text-slate-700">This examination needs your camera. Your answers are saved, but the time keeps running.</p>
                <p class="rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-900">If your browser asks, choose <strong>Allow</strong>. If it does not ask, allow the camera for this site in the browser's address bar or settings, then try again.</p>
                <button type="button" class="btn-primary" @click="startCamera()" :disabled="camera === 'starting'" x-text="camera === 'starting' ? 'Starting camera…' : 'Turn camera on'">Turn camera on</button>
            </div>
        </div>
    </div>

    {{-- Activity warning --}}
    <div x-show="warning" class="fixed inset-0 z-50 grid place-items-center bg-black/60 p-4" role="alertdialog" aria-modal="true">
        <div class="card w-full max-w-md border-amber-300">
            <div class="card-body space-y-3 text-center">
                <x-icon name="warning" class="mx-auto size-10 text-amber-600" x-show="warning?.kind !== 'camera'" />
                <x-icon name="camera" class="mx-auto size-10 text-amber-600" x-show="warning?.kind === 'camera'" x-cloak />
                <p class="font-display text-lg font-semibold" x-text="warning?.kind === 'camera' ? 'Camera alert' : 'Please stay on the examination screen'">Please stay on the examination screen</p>
                <p class="text-sm text-slate-700" x-text="warning?.message"></p>
                <p class="rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-900" x-show="warning?.tip" x-text="warning?.tip" x-cloak></p>
                <p class="text-xs text-slate-500" x-show="warning?.max && warning?.limit !== 'camera'">Recorded: <span x-text="warning?.count"></span> of <span x-text="warning?.max"></span> allowed.</p>
                <p class="text-sm font-medium text-amber-900" x-show="warning?.max && warning?.limit === 'camera'" x-cloak>Camera alerts: <span x-text="warning?.count"></span> of <span x-text="warning?.max"></span>. At <span x-text="warning?.max"></span> your examination is submitted automatically.</p>
                <button type="button" class="btn-primary" @click="warning = null; event('warning_shown')">I understand – continue</button>
            </div>
        </div>
    </div>

    {{-- Full screen required --}}
    <div x-show="fullscreenNeeded && status === 'in_progress'" class="fixed inset-0 z-50 grid place-items-center bg-ink/90 p-4">
        <div class="card card-body max-w-md space-y-3 text-center">
            <p class="font-display text-lg font-semibold">Full-screen mode is required</p>
            <p class="text-sm text-slate-600">This examination must be taken in full-screen mode. Leaving full screen is recorded.</p>
            <button type="button" class="btn-primary" @click="enterFullscreen()">Enter full screen</button>
        </div>
    </div>

    {{-- Notices (time up, errors) --}}
    <div x-show="notice" class="fixed bottom-20 left-1/2 z-50 w-[min(36rem,calc(100%-2rem))] -translate-x-1/2 rounded-xl bg-ink px-5 py-3 text-sm text-white shadow-lg" role="status">
        <div class="flex items-start gap-3"><span class="flex-1" x-text="notice"></span><button type="button" @click="notice = null" class="opacity-70 hover:opacity-100" aria-label="Dismiss">&times;</button></div>
    </div>
</div>

<script type="application/json" id="exam-payload">@json($payload)</script>
@livewireScripts
</body>
</html>
