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
                    {{-- Camera consent, then the camera test. The test (and so the start button) unlocks only after
                         consent; the server checks both. The notice states what the examination's settings really do. --}}
                    @php($alerts = collect(['your face is not visible', 'more than one face is in view'])
                        ->when($exam->camera_detect_looking_away, fn ($c) => $c->push('you keep looking away from the screen'))
                        ->when($exam->camera_detect_objects, fn ($c) => $c->push('a phone, book or laptop is seen')))
                    <section class="rounded-lg border border-line text-sm" x-data="cameraCheck(@js(asset('vendor/mediapipe')), @js((bool) $exam->camera_detect_looking_away))" aria-labelledby="camera-heading">
                        <div class="p-4">
                            <h2 id="camera-heading" class="flex items-center gap-2 font-semibold"><x-icon name="camera" class="size-5 shrink-0 text-slate-500" /> Camera monitoring</h2>
                            <p class="mt-1 text-slate-600">This examination uses your camera. Please read how, and agree before you test it.</p>
                            <ul class="mt-3 space-y-1.5 text-slate-700">
                                <li class="flex gap-2"><x-icon name="check" class="mt-0.5 size-4 shrink-0 text-emerald-600" /><span>Your camera picture is checked <strong>on this computer only</strong>, while you sit the examination.</span></li>
                                <li class="flex gap-2"><x-icon name="check" class="mt-0.5 size-4 shrink-0 text-emerald-600" /><span><strong>No video is recorded, sent or stored.</strong> No face recognition is used.</span></li>
                                <li class="flex gap-2"><x-icon name="check" class="mt-0.5 size-4 shrink-0 text-emerald-600" /><span>
                                    @if ($exam->camera_evidence)
                                        At each camera alert, <strong>one still photo is saved as evidence</strong>. Only this examination's invigilators and administrators can see it. It is deleted if the alert was a mistake, and otherwise {{ config('examination.exam.camera_evidence_days') }} days after the examination, unless it is part of a recorded incident.
                                    @else
                                        <strong>No photos are taken or saved.</strong> Only the alert itself (its type and time) is recorded.
                                    @endif
                                </span></li>
                                <li class="flex gap-2"><x-icon name="eye" class="mt-0.5 size-4 shrink-0 text-slate-500" /><span>An alert is raised when {{ $alerts->join(', ', ' or ') }} for a few seconds. Alerts are shown to the invigilator and count like leaving the examination screen.</span></li>
                                <li class="flex gap-2"><x-icon name="eye" class="mt-0.5 size-4 shrink-0 text-slate-500" /><span>A working camera is needed: if it goes off, the examination screen is covered until it is back, and the time keeps running.</span></li>
                            </ul>
                            <label class="mt-4 flex items-start gap-2 rounded-lg bg-slate-50 p-3 font-medium text-ink">
                                <input type="checkbox" name="camera_consent" value="yes" form="start-form" class="mt-0.5 size-4 rounded border-slate-300 text-brand"
                                       x-model="consent" x-init="consent = @js((bool) old('camera_consent'))" @change="if (!consent && running) toggle()">
                                <span>I agree to camera monitoring for this examination as described above.</span>
                            </label>
                            @error('camera_consent')<p class="field-error mt-1">{{ $message }}</p>@enderror
                        </div>
                        <div class="border-t border-line p-4" :class="!consent && 'opacity-60'">
                            <h3 class="font-semibold">Camera test</h3>
                            <p class="mt-1 text-slate-600">Sit facing the camera in good light{{ $exam->camera_detect_objects ? ', with no phone or books in view' : '' }}, and check that it sees you. You can start once the test sees you.</p>
                            <div class="mt-3 flex flex-wrap items-center gap-3">
                                <button type="button" class="btn-secondary btn-sm" @click="toggle()" :disabled="starting || !consent" x-text="running ? 'Stop camera test' : 'Test my camera'">Test my camera</button>
                                <span role="status" aria-live="polite" class="font-medium" x-text="consent ? message : 'Agree to camera monitoring first.'"></span>
                            </div>
                            <video x-ref="video" x-show="running" x-cloak muted playsinline class="mt-3 aspect-video w-full max-w-sm rounded-lg bg-slate-900 object-cover" aria-label="Your camera preview"></video>
                        </div>
                    </section>
                @endif
            </div>
        </div>

        <div class="card h-fit">
            <div class="card-header"><h2 class="font-display font-semibold">Confirm and start</h2></div>
            <form method="POST" action="{{ route('student.exam.start', $exam) }}" id="start-form" class="card-body space-y-4" x-data="{ busy: false, cameraReady: false }" @camera-ready.window="cameraReady = true" @submit="busy = true">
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
                    @if ($exam->cameraRequired())
                        <input type="hidden" name="camera_ready" :value="cameraReady ? 1 : ''">
                        <button class="btn-primary w-full py-3 text-base" :disabled="busy || !cameraReady">{{ $check['attempt'] ? 'Continue examination' : 'Start examination' }}</button>
                        <p class="text-center text-xs text-slate-500" x-show="!cameraReady">Agree to camera monitoring and run the camera test first.</p>
                        @error('camera_ready')<p class="field-error">{{ $message }}</p>@enderror
                    @else
                        <button class="btn-primary w-full py-3 text-base" :disabled="busy">{{ $check['attempt'] ? 'Continue examination' : 'Start examination' }}</button>
                    @endif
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
