@php($F = \App\Support\Format::class)
<x-layouts.app :title="$exam->title">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('admin.exams.index') }}" class="mb-1 inline-flex items-center gap-1 text-sm text-slate-600 hover:text-ink"><x-icon name="arrow-left" class="size-4" /> Examinations</a>
            <h1 class="page-title">{{ $exam->title }}</h1>
            <p class="muted"><span class="font-mono">{{ $exam->code }}</span> · @include('admin.exams.state-badge') · @dt($exam->starts_at) – {{ $F::time($exam->ends_at) }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('monitor', $exam)<a href="{{ route('monitoring.exam', $exam) }}" class="btn-secondary"><x-icon name="signal" class="size-4" /> Monitor</a>@endcan
            @can('manageRegistrations', $exam)<a href="{{ route('admin.registrations.index', $exam) }}" class="btn-secondary"><x-icon name="users" class="size-4" /> Candidates</a>@endcan
            @can('results.view')<a href="{{ route('results.exam', $exam) }}" class="btn-secondary"><x-icon name="chart" class="size-4" /> Results</a>@endcan
            @can('update', $exam)<a href="{{ route('admin.exams.edit', $exam) }}" class="btn-primary"><x-icon name="pencil" class="size-4" /> Edit</a>@endcan
        </div>
    </div>

    @if ($exam->status === 'draft')
        <div class="mb-6 rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900">This examination is a draft and is not visible to candidates. Edit it and set the status to <strong>Scheduled</strong> when the paper is approved.</div>
    @endif

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat label="Registered" :value="($regs['approved'] ?? 0) + ($regs['pending'] ?? 0)" icon="users" :hint="($regs['pending'] ?? 0) ? ($regs['pending'].' awaiting approval') : null" :href="auth()->user()->can('registrations.manage') ? route('admin.registrations.index', $exam) : null" />
        <x-stat label="Writing now" :value="$attemptCounts['in_progress'] ?? 0" icon="clock" tone="amber" />
        <x-stat label="Submitted" :value="($attemptCounts['submitted'] ?? 0) + ($attemptCounts['auto_submitted'] ?? 0) + ($attemptCounts['terminated'] ?? 0)" icon="check-circle" tone="green" />
        <x-stat label="Results published" :value="$results['published'] ?? 0" icon="chart" tone="blue" :hint="($results['evaluating'] ?? 0) ? $results['evaluating'].' need marking' : null" />
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card">
            <div class="card-header"><h2 class="font-display font-semibold">Details</h2></div>
            <dl class="divide-y divide-line text-sm">
                @foreach ([
                    'Paper' => $exam->paper ? $exam->paper->code.' v'.$exam->paper->version.' – '.$exam->paper->title.' ('.\App\Models\Paper::STATUSES[$exam->paper->status].')' : '—',
                    'Course' => $exam->course?->label(), 'Session' => $exam->academicSession?->name, 'Mode' => $exam->mode === 'onsite' ? 'On-site' : 'Online',
                    'Centres' => $exam->centers->pluck('name')->join(', ') ?: null,
                    'Duration' => $F::duration($exam->duration_minutes), 'Timing' => $exam->timing_mode === 'fixed_window' ? 'Fixed window' : 'Per candidate',
                    'Attempts allowed' => $exam->max_attempts, 'Passing marks' => $exam->passing_marks !== null ? $F::marks($exam->passing_marks).' of '.$F::marks($exam->paper?->total_marks) : 'No pass mark',
                    'Negative marking' => $exam->negative_marking ? 'Yes' : 'No', 'Score floor at zero' => $exam->floor_score_at_zero ? 'Yes' : 'No',
                    'Results' => \Illuminate\Support\Str::before(\App\Models\Exam::RESULT_POLICIES[$exam->result_policy], ' –').($exam->result_publish_at ? ' · '.$F::dateTime($exam->result_publish_at) : ''),
                    'Answer review' => $exam->allow_answer_review ? 'Allowed after publication, once every sitting of the paper has closed' : 'Not allowed',
                    'Full screen' => $exam->require_fullscreen ? 'Required' : 'Not required',
                    'Camera monitoring' => $exam->camera_monitoring ? 'On (faces'.($exam->camera_detect_looking_away ? ', looking away' : '').($exam->camera_detect_objects ? ', phones, books and laptops' : '').')' : 'Off',
                    'Camera policy' => ! $exam->camera_monitoring ? null : collect([
                        $exam->camera_evidence ? 'evidence photos' : null,
                        $exam->camera_counts_as_violation ? 'alerts count as violations' : null,
                        $exam->camera_max_alerts ? 'submit after '.$exam->camera_max_alerts.' alerts' : null,
                    ])->filter()->whenEmpty(fn ($c) => $c->push('shown to invigilators only'))->implode(', '),
                    'Activity policy' => 'warn after '.$exam->violation_warning_threshold.($exam->max_violations ? ', '.strtolower(\App\Models\Exam::VIOLATION_ACTIONS[$exam->violation_action]).' after '.$exam->max_violations : ', no automatic action'),
                ] as $k => $v)
                    <div class="flex justify-between gap-3 px-5 py-2"><dt class="text-slate-500">{{ $k }}</dt><dd class="text-right font-medium">{{ $v ?: '—' }}</dd></div>
                @endforeach
            </dl>
            @can('update', $exam)
            <div class="space-y-2 border-t border-line p-4">
                @if (! in_array($exam->status, ['cancelled', 'archived']))
                <form method="POST" action="{{ route('admin.exams.cancel', $exam) }}" x-data="{ open: false }">
                    @csrf
                    <button type="button" class="btn-ghost text-red-700" @click="open = !open" x-show="!open">Cancel examination…</button>
                    <div x-show="open" x-cloak class="space-y-2">
                        <x-input name="reason" label="Reason for cancellation" :required="true" maxlength="500" />
                        <button class="btn-danger" x-confirm="Cancel this examination? Candidates will not be able to start it.">Confirm cancellation</button>
                    </div>
                </form>
                @endif
                @can('delete', $exam)
                <form method="POST" action="{{ route('admin.exams.destroy', $exam) }}" x-data x-confirm="Delete this examination and its registrations?">@csrf @method('DELETE')<button class="btn-ghost text-red-700">Delete examination</button></form>
                @endcan
            </div>
            @endcan
        </div>

        <div class="space-y-6 lg:col-span-2">
            <div class="card">
                <div class="card-header"><h2 class="font-display font-semibold">Invigilators and examiners</h2></div>
                <table class="table">
                    <tbody class="divide-y divide-line">
                    @forelse ($exam->staff as $s)
                        <tr>
                            <td class="font-medium">{{ $s->name }} <span class="text-xs text-slate-500">{{ $s->username }}</span></td>
                            <td><span class="{{ $s->pivot->role === 'invigilator' ? 'badge-blue' : 'badge-green' }}">{{ ucfirst($s->pivot->role) }}</span></td>
                            <td class="text-xs">{{ $s->pivot->exam_room_id ? \App\Models\ExamRoom::find($s->pivot->exam_room_id)?->name : '' }}</td>
                            <td class="text-right">@can('update', $exam)<form method="POST" action="{{ route('admin.exams.staff.remove', [$exam, $s, $s->pivot->role]) }}" x-data x-confirm="Remove {{ $s->name }}?">@csrf @method('DELETE')<button class="btn-ghost btn-sm text-red-700">Remove</button></form>@endcan</td>
                        </tr>
                    @empty
                        <tr><td class="text-slate-500">No staff assigned. Invigilators see only examinations they are assigned to; examiners mark assigned examinations.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                @can('update', $exam)
                <form method="POST" action="{{ route('admin.exams.staff.add', $exam) }}" class="grid gap-2 border-t border-line p-4 sm:grid-cols-4">
                    @csrf
                    <select name="user_id" class="input sm:col-span-2" required aria-label="Staff member"><option value="">Select staff member…</option>@foreach ($staffCandidates as $u)<option value="{{ $u->id }}">{{ $u->name }} ({{ $u->username }})</option>@endforeach</select>
                    <select name="role" class="input" aria-label="Duty"><option value="invigilator">Invigilator</option><option value="examiner">Examiner</option></select>
                    @if ($rooms->isNotEmpty())<select name="exam_room_id" class="input" aria-label="Room"><option value="">Any room</option>@foreach ($rooms as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>@endif
                    <button class="btn-secondary">Assign</button>
                </form>
                @endcan
            </div>

            <div class="card">
                <div class="card-header"><h2 class="font-display font-semibold">Incidents</h2>@can('monitor', $exam)<a href="{{ route('monitoring.exam', $exam) }}" class="text-sm text-brand hover:underline">Report from monitoring</a>@endcan</div>
                <ul class="divide-y divide-line text-sm">
                    @forelse ($incidents as $i)
                        <li class="px-5 py-3"><span class="{{ ['low' => 'badge-gray', 'medium' => 'badge-amber', 'high' => 'badge-red'][$i->severity] ?? 'badge-gray' }}">{{ ucfirst($i->severity) }}</span>
                            <span class="font-medium">{{ str_replace('_', ' ', ucfirst($i->category)) }}</span> – {{ $i->description }}
                            <span class="block text-xs text-slate-500">{{ $i->reporter?->name }} · @dt($i->created_at){{ $i->action_taken ? ' · action: '.$i->action_taken : '' }}</span></li>
                    @empty
                        <li class="px-5 py-3 text-slate-500">No incidents reported.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</x-layouts.app>
