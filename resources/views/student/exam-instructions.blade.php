<x-layouts.student :title="$exam->title">
    <a href="{{ route('student.dashboard') }}" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-600 hover:text-ink"><x-icon name="arrow-left" class="size-4" /> Back</a>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card lg:col-span-2">
            <div class="card-header"><h1 class="font-display text-lg font-semibold">{{ $exam->title }} – Instructions</h1></div>
            <div class="card-body space-y-5">
                <dl class="grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
                    <div><dt class="text-slate-500">Questions</dt><dd class="font-semibold text-ink">{{ $questionCount ?: '—' }}</dd></div>
                    <div><dt class="text-slate-500">Total time</dt><dd class="font-semibold text-ink">{{ \App\Support\Format::duration($exam->duration_minutes) }}</dd></div>
                    <div><dt class="text-slate-500">Negative marking</dt><dd class="font-semibold text-ink">{{ $exam->negative_marking ? 'Yes – wrong answers lose marks' : 'No' }}</dd></div>
                    <div><dt class="text-slate-500">Closes at</dt><dd class="font-semibold text-ink">{{ \App\Support\Format::dateTime($exam->ends_at) }}</dd></div>
                </dl>
                @if ($exam->timing_mode === 'fixed_window')
                    <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">All candidates finish at {{ \App\Support\Format::dateTime($exam->ends_at) }}. If you start late you will have less time.</p>
                @endif
                {{-- The paper's instructions are formatted (rich editor); the examination's own and the general ones are plain lines. --}}
                @if ($paperInstructions = \App\Support\RichText::clean($exam->paper?->instructions))
                    <div class="prose-exam prose-exam-sm text-slate-700">{!! $paperInstructions !!}</div>
                @endif
                <div class="prose-sm space-y-2 text-sm leading-relaxed text-slate-700">
                    @foreach (array_filter(array_map('trim', preg_split('/\r?\n/', trim($exam->instructions."\n".$defaultInstructions)))) as $line)
                        <p class="flex gap-2"><span class="text-brand">•</span><span>{{ $line }}</span></p>
                    @endforeach
                    @if ($exam->require_fullscreen)<p class="flex gap-2"><span class="text-brand">•</span><span>This examination runs in full-screen mode. Leaving full screen, switching tabs or windows is recorded.</span></p>
                    @else<p class="flex gap-2"><span class="text-brand">•</span><span>Switching to other tabs or windows is recorded and may be reviewed.</span></p>@endif
                </div>
                @if ($exam->camera_monitoring)
                    {{-- Camera monitoring: explain it and let the candidate test the camera before starting. Advisory only. --}}
                    @php($consequence = $exam->camera_counts_as_violation || $exam->camera_max_alerts)
                    @php($alerts = collect(['your face is not visible', 'more than one face is in view'])
                        ->when($exam->camera_detect_looking_away, fn ($c) => $c->push('you keep looking away from the screen'))
                        ->when($exam->camera_detect_objects, fn ($c) => $c->push('a phone, book or laptop is seen'))
                        ->when($consequence, fn ($c) => $c->push('your camera is off')))
                    <section class="rounded-lg border border-sky-200 bg-sky-50 p-4 text-sm text-sky-950" x-data="cameraCheck(@js(asset('vendor/mediapipe')), @js((bool) $exam->camera_detect_looking_away))" aria-labelledby="camera-heading">
                        <h2 id="camera-heading" class="flex items-center gap-2 font-semibold"><x-icon name="camera" class="size-5 shrink-0" /> This examination uses your camera</h2>
                        <dl class="mt-3 space-y-2.5">
                            <div><dt class="font-medium">Alerts</dt>
                                <dd class="text-sky-900">Raised when {{ $alerts->join(', ', ' or ') }}, for a few seconds.{{ $exam->camera_detect_looking_away ? ' Short glances and looking at the keyboard while you type are fine.' : '' }} The invigilator sees every alert.</dd></div>
                            <div><dt class="font-medium">Photos</dt>
                                <dd class="text-sky-900">@if ($exam->camera_evidence)<strong>One still photo is saved at each alert</strong>, as evidence. No video is recorded.@else Nothing is recorded: your camera is checked on this computer only.@endif</dd></div>
                            <div><dt class="font-medium">Effect on your examination</dt>
                                <dd @class(['text-sky-900' => ! $consequence, 'font-semibold text-amber-900' => $consequence])>
                                    @if ($consequence)
                                        {{ $exam->camera_counts_as_violation ? 'Each alert counts as a violation.' : '' }}
                                        {{ $exam->camera_max_alerts ? 'After '.$exam->camera_max_alerts.' '.\Illuminate\Support\Str::plural('alert', $exam->camera_max_alerts).' your examination is submitted automatically.' : '' }}
                                        You are warned on screen at each alert.
                                    @else
                                        None – alerts never submit or end your examination. Without a camera you can still start.
                                    @endif
                                </dd></div>
                        </dl>
                        @if ($exam->camera_evidence)
                            <details class="mt-3 rounded-md bg-white/60 px-3 py-2">
                                <summary class="cursor-pointer font-medium">Who sees the photos, and when they are deleted</summary>
                                <p class="mt-2 text-sky-900">Only the administrators and invigilators of this examination. A photo is deleted at once if the invigilator dismisses the alert as a mistake, and {{ config('examination.exam.camera_evidence_days') }} days after the examination ends unless it becomes part of an incident report.</p>
                            </details>
                        @endif
                        <div class="mt-4 rounded-md border border-sky-200 bg-white p-3">
                            <p class="font-medium">Before you start</p>
                            <p class="mt-0.5 text-sky-900">Sit facing the camera in good light, alone{{ $exam->camera_detect_objects ? ', with no phone or books in view' : '' }}. Check that the camera sees you:</p>
                            <div class="mt-2 flex flex-wrap items-center gap-3">
                                <button type="button" class="btn-secondary btn-sm" @click="toggle()" :disabled="starting" x-text="running ? 'Stop camera test' : 'Test my camera'">Test my camera</button>
                                <span role="status" aria-live="polite" class="font-medium" x-text="message"></span>
                            </div>
                            <video x-ref="video" x-show="running" x-cloak muted playsinline class="mt-3 aspect-video w-full max-w-sm rounded-lg bg-slate-900 object-cover" aria-label="Your camera preview"></video>
                        </div>
                    </section>
                @endif
            </div>
        </div>

        <div class="card h-fit">
            <div class="card-header"><h2 class="font-display font-semibold">Confirm and start</h2></div>
            <form method="POST" action="{{ route('student.exam.start', $exam) }}" class="card-body space-y-4" x-data="{ busy: false }" @submit="busy = true">
                @csrf
                <div class="flex items-center gap-4 rounded-lg bg-slate-50 p-3"><x-avatar :user="auth()->user()" size="lg" class="rounded-lg" />
                <dl class="space-y-1 text-sm">
                    <div><dt class="inline text-slate-500">Name:</dt> <dd class="inline font-semibold">{{ auth()->user()->name }}</dd></div>
                    <div><dt class="inline text-slate-500">Username:</dt> <dd class="inline font-semibold">{{ auth()->user()->username }}</dd></div>
                    @if (auth()->user()->profile?->registration_no)<div><dt class="inline text-slate-500">Registration no.:</dt> <dd class="inline font-semibold">{{ auth()->user()->profile->registration_no }}</dd></div>@endif
                    @if ($registration->seat_no)<div><dt class="inline text-slate-500">Seat:</dt> <dd class="inline font-semibold">{{ $registration->seat_no }}</dd></div>@endif
                </dl></div>
                @if ($check['ok'])
                    <x-checkbox name="confirm_identity" label="These are my details." value="yes" />
                    <x-checkbox name="agree" label="I have read the instructions and agree to start the examination." value="yes" />
                    <button class="btn-primary w-full py-3 text-base" :disabled="busy">{{ $check['attempt'] ? 'Continue examination' : 'Start examination' }}</button>
                @else
                    <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">{{ $check['reason'] }}</p>
                    @if ($exam->state() === 'upcoming')
                        <p class="text-sm text-slate-600" x-data x-init="setInterval(async () => { const r = await fetch('{{ route('student.exam.status', $exam) }}', {headers: {Accept: 'application/json'}}); if (r.ok && (await r.json()).state !== 'upcoming') location.reload(); }, 15000)">
                            Opens @dt($exam->starts_at). This page refreshes automatically.
                        </p>
                    @endif
                @endif
            </form>
        </div>
    </div>
</x-layouts.student>
