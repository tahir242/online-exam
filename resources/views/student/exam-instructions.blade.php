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
                    {{-- Camera test before starting (camera-monitored examinations). Advisory only: candidates can start without a camera. --}}
                    <section class="rounded-lg border border-line p-4 text-sm" x-data="cameraCheck(@js(asset('vendor/mediapipe')), @js((bool) $exam->camera_detect_looking_away))" aria-labelledby="camera-heading">
                        <h2 id="camera-heading" class="flex items-center gap-2 font-semibold"><x-icon name="camera" class="size-5 shrink-0 text-slate-500" /> Camera test</h2>
                        <p class="mt-1 text-slate-600">Sit facing the camera in good light{{ $exam->camera_detect_objects ? ', with no phone or books in view' : '' }}, and check that it sees you.@if ($exam->cameraRequired()) <strong class="text-ink">This examination needs a working camera: you can start once the test sees you.</strong>@endif</p>
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <button type="button" class="btn-secondary btn-sm" @click="toggle()" :disabled="starting" x-text="running ? 'Stop camera test' : 'Test my camera'">Test my camera</button>
                            <span role="status" aria-live="polite" class="font-medium" x-text="message"></span>
                        </div>
                        <video x-ref="video" x-show="running" x-cloak muted playsinline class="mt-3 aspect-video w-full max-w-sm rounded-lg bg-slate-900 object-cover" aria-label="Your camera preview"></video>
                    </section>
                @endif
            </div>
        </div>

        <div class="card h-fit">
            <div class="card-header"><h2 class="font-display font-semibold">Confirm and start</h2></div>
            <form method="POST" action="{{ route('student.exam.start', $exam) }}" class="card-body space-y-4" x-data="{ busy: false, cameraReady: false }" @camera-ready.window="cameraReady = true" @submit="busy = true">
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
                        <p class="text-center text-xs text-slate-500" x-show="!cameraReady">Run the camera test first – this examination needs a working camera.</p>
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
