@php($F = \App\Support\Format::class)
<x-layouts.app :title="$exam->exists ? 'Edit examination' : 'Schedule examination'">
    <h1 class="page-title mb-1">{{ $exam->exists ? 'Edit '.$exam->title : 'Schedule examination' }}</h1>
    <p class="muted mb-6">Times are in {{ $F::tz() }}.</p>
    @if ($hasAttempts)<div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Candidates have already started this examination. The paper and timing mode can no longer be changed; other changes apply immediately.</div>@endif
    <form method="POST" action="{{ $exam->exists ? route('admin.exams.update', $exam) : route('admin.exams.store') }}"
          x-data="{ mode: @js(old('mode', $exam->mode)), timing: @js(old('timing_mode', $exam->timing_mode)), policy: @js(old('result_policy', $exam->result_policy)),
                    papers: @js($papers->keyBy('id')->map(fn ($p) => ['d' => $p->duration_minutes, 's' => $p->status, 'c' => $p->course_id])), paper: @js((string) old('paper_id', $exam->paper_id)), duration: @js((int) old('duration_minutes', $exam->duration_minutes)) }"
          class="space-y-6">
        @csrf @if ($exam->exists) @method('PUT') @endif
        <div class="card">
            <div class="card-header"><h2 class="font-display font-semibold">Examination</h2></div>
            <div class="card-body grid gap-5 md:grid-cols-2">
                <x-input name="title" label="Title" :value="$exam->title" :required="true" maxlength="255" />
                <x-input name="code" label="Code" :value="$exam->code" :required="true" maxlength="40" />
                <x-field name="paper_id" label="Paper" :required="true" help="Only approved papers can be used once the examination is scheduled.">
                    <select name="paper_id" id="paper_id" class="input" required x-model="paper" @change="if (papers[paper] && !{{ $exam->exists ? 'true' : 'false' }}) { duration = papers[paper].d; if (papers[paper].c) $refs.course.value = papers[paper].c }">
                        <option value="">Select…</option>
                        @foreach ($papers as $p)<option value="{{ $p->id }}" @selected(old('paper_id', $exam->paper_id) == $p->id)>{{ $p->code }} v{{ $p->version }} – {{ $p->title }} ({{ \App\Models\Paper::STATUSES[$p->status] }}, {{ $F::marks($p->total_marks) }} marks)</option>@endforeach
                    </select>
                </x-field>
                <div class="grid grid-cols-2 gap-3">
                    <x-select name="course_id" label="Course" :options="$courses" :value="$exam->course_id" placeholder="—" x-ref="course" />
                    <x-select name="academic_session_id" label="Session" :options="$sessions" :value="$exam->academic_session_id" placeholder="—" />
                </div>
                <x-textarea name="instructions" label="Instructions (in addition to the paper's)" :value="$exam->instructions" rows="3" class="md:col-span-2" />
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-display font-semibold">Schedule and venue</h2></div>
            <div class="card-body grid gap-5 md:grid-cols-3">
                <x-select name="timing_mode" label="Timing" :options="['fixed_window' => 'Fixed – everyone ends together', 'per_candidate' => 'Per candidate – full duration from each start']" :value="$exam->timing_mode" :required="true" x-model="timing" class="md:col-span-3" />
                <x-input name="starts_at" type="datetime-local" label="Starts" :value="$F::inputDateTime($exam->starts_at)" :required="true" />
                <x-field name="duration_minutes" label="Duration (minutes)" :required="true">
                    <input type="number" name="duration_minutes" id="duration_minutes" min="1" max="1440" class="input" required x-model.number="duration">
                </x-field>
                <div x-show="timing === 'per_candidate'" x-cloak><x-input name="ends_at" type="datetime-local" label="Window closes" :value="$F::inputDateTime($exam->ends_at)" help="Nobody can start or continue after this time." /></div>
                <p class="help md:col-span-3" x-show="timing === 'fixed_window'">Ends at start + duration. Candidates who start late get less time.</p>
                <x-select name="mode" label="Mode" :options="['onsite' => 'On-site (supervised centre)', 'online' => 'Online']" :value="$exam->mode" :required="true" x-model="mode" />
                <div x-show="mode === 'onsite'" class="md:col-span-2">
                    <x-field name="centers" label="Centres" help="Candidates are seated at these centres. Rooms and seats are assigned on the registrations page.">
                        @if ($centers->isEmpty())
                            <p class="text-sm text-slate-500">No active centres. <a href="{{ route('admin.centers.index') }}" class="link">Add a centre</a> first, or choose Online.</p>
                        @else
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach ($centers as $c)
                                    <label class="flex cursor-pointer items-center gap-2 rounded-control border border-line px-3 py-2 text-sm has-checked:border-brand has-checked:bg-brand-tint">
                                        <input type="checkbox" name="centers[]" value="{{ $c->id }}" class="checkbox" @checked(in_array($c->id, array_map('intval', $selectedCenters), true))>
                                        <span class="min-w-0 flex-1 truncate">{{ $c->name }}</span><span class="num text-xs text-slate-500">{{ (int) $c->rooms_sum_capacity }} seats</span>
                                    </label>
                                @endforeach
                            </div>
                        @endif
                    </x-field>
                </div>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <div class="card">
                <div class="card-header"><h2 class="font-display font-semibold">Rules and scoring</h2></div>
                <div class="card-body grid gap-5 sm:grid-cols-2">
                    <x-input name="max_attempts" type="number" min="1" max="10" label="Attempts allowed" :value="$exam->max_attempts" :required="true" />
                    <x-input name="passing_marks" type="number" step="0.01" min="0" label="Passing marks" :value="$exam->passing_marks" help="Leave blank for no pass/fail." />
                    <x-checkbox name="negative_marking" label="Apply negative marking for wrong answers" :checked="$exam->negative_marking" class="sm:col-span-2" />
                    <x-checkbox name="floor_score_at_zero" label="Never let a total score go below zero" :checked="$exam->floor_score_at_zero" class="sm:col-span-2" />
                    <x-checkbox name="registration_requires_approval" label="New registrations need approval" :checked="$exam->registration_requires_approval" class="sm:col-span-2" />
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h2 class="font-display font-semibold">Results</h2></div>
                <div class="card-body space-y-5">
                    <x-select name="result_policy" label="Publication" :options="App\Models\Exam::RESULT_POLICIES" :value="$exam->result_policy" :required="true" x-model="policy" />
                    <div x-show="policy === 'scheduled'" x-cloak><x-input name="result_publish_at" type="datetime-local" label="Publish at" :value="$F::inputDateTime($exam->result_publish_at)" /></div>
                    <x-checkbox name="allow_answer_review" label="Let candidates see their answer sheet with correct answers after publication (only once every sitting of this paper has closed)" :checked="$exam->allow_answer_review" />
                </div>
            </div>
        </div>

        {{-- Monitoring: what is watched (browser activity, camera), then what happens (warnings, actions, camera limits) in one place. --}}
        <div class="card" x-data="{ camera: @js((bool) old('camera_monitoring', $exam->camera_monitoring)) }">
            <div class="card-header"><h2 class="font-display font-semibold">Monitoring</h2><span class="text-xs text-slate-500">Tab switches, window changes and leaving full screen are always recorded. A web page cannot lock the computer.</span></div>
            <div class="card-body space-y-6">
                <section class="grid gap-4" aria-labelledby="watch-heading">
                    <h3 id="watch-heading" class="text-sm font-semibold text-ink">What is watched</h3>
                    <x-checkbox name="require_fullscreen" label="Require full screen" :checked="$exam->require_fullscreen" />
                    <x-checkbox name="camera_monitoring" label="Use the candidate's camera" :checked="$exam->camera_monitoring" x-model="camera"
                                help="Detection runs in the candidate's browser; video is never sent or stored. Invigilators see when no face or more than one face is in view for a few seconds, and when the camera is off." />
                    <div x-show="camera" x-cloak class="grid gap-4 border-l-2 border-slate-200 pl-4">
                        <x-checkbox name="camera_detect_objects" label="Also report a phone, book or laptop seen by the camera"
                                    :checked="$exam->camera_detect_objects" help="Approximate; uses more processing power on the candidate's computer." />
                        <x-checkbox name="camera_detect_looking_away" label="Also report looking away from the screen" :checked="$exam->camera_detect_looking_away"
                                    help="Head turned to the side, down or up for about 8 seconds, compared with the candidate's usual position. Short glances and looking at the keyboard while typing are ignored. Approximate (glasses, a low camera), so review before acting." />
                        <x-checkbox name="camera_evidence" label="Save a photo as evidence at each camera alert" :checked="$exam->camera_evidence"
                                    help="At most {{ config('examination.exam.camera_evidence_max') }} per candidate, stored privately and seen only by administrators and this examination's invigilators. Deleted when an invigilator dismisses the alert, and {{ config('examination.exam.camera_evidence_days') }} days after the examination ends unless confirmed into an incident." />
                    </div>
                </section>

                <section class="grid gap-5 border-t border-line pt-5 md:grid-cols-4" aria-labelledby="rules-heading">
                    <h3 id="rules-heading" class="text-sm font-semibold text-ink md:col-span-4">What happens</h3>
                    <x-input name="violation_warning_threshold" type="number" min="1" label="Warn candidate after (events)" :value="$exam->violation_warning_threshold" :required="true" />
                    <x-input name="max_violations" type="number" min="0" label="Action after (events, 0 = never)" :value="$exam->max_violations" :required="true" />
                    <x-select name="violation_action" label="Action" :options="App\Models\Exam::VIOLATION_ACTIONS" :value="$exam->violation_action" :required="true" class="md:col-span-2"
                              help="No candidate is disqualified automatically; auto-submission ends the attempt and is shown to invigilators." />
                    <div x-show="camera" x-cloak class="grid gap-5 md:col-span-4 md:grid-cols-4">
                        <x-checkbox name="camera_counts_as_violation" label="Count camera alerts as events" :checked="$exam->camera_counts_as_violation" class="md:col-span-2"
                                    help="No face, more than one face, looking away and objects add to the events above." />
                        <x-input name="camera_max_alerts" type="number" min="0" max="100" label="Submit after camera alerts (0 = never)" :value="$exam->camera_max_alerts ?? 0" class="md:col-span-2"
                                 help="Separate from the events above. Detection can be wrong, so allow for mistakes." />
                        <p class="rounded-lg bg-sky-50 px-3 py-2 text-xs text-sky-900 md:col-span-4">With either camera rule, the camera is required: candidates start only after the camera test sees them, and if the camera goes off the examination screen is covered until it is back. Camera off itself is never counted. Candidates are warned at each alert and told in the examination's help panel.</p>
                    </div>
                </section>
            </div>
        </div>
        </div>

        <div class="card">
            <div class="card-body flex flex-wrap items-center justify-between gap-4">
                <x-select name="status" label="Status" :options="['draft' => 'Draft – not visible to candidates', 'scheduled' => 'Scheduled – candidates can start in the window']" :value="in_array($exam->status, ['draft', 'scheduled']) ? $exam->status : 'draft'" :required="true" class="min-w-80" />
                <div class="flex gap-2">
                    <a href="{{ $exam->exists ? route('admin.exams.show', $exam) : route('admin.exams.index') }}" class="btn-ghost">Cancel</a>
                    <button class="btn-primary">Save examination</button>
                </div>
            </div>
        </div>
    </form>
</x-layouts.app>
