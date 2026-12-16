@php($F = \App\Support\Format::class)
<x-layouts.app :title="$attempt->user->name.' – '.$attempt->exam->title">
    <a href="{{ route('monitoring.exam', $attempt->exam) }}" class="mb-1 inline-flex items-center gap-1 text-sm text-slate-600 hover:text-ink"><x-icon name="arrow-left" class="size-4" /> {{ $attempt->exam->title }}</a>
    <div class="flex items-center gap-4"><x-avatar :user="$attempt->user" size="lg" />
    <h1 class="page-title">{{ $attempt->user->name }} <span class="text-base font-normal text-slate-500">{{ $attempt->user->username }}</span></h1></div>
    <p class="muted mb-6">Attempt {{ $attempt->attempt_no }} · {{ str_replace('_', ' ', ucfirst($attempt->status)) }} @if ($attempt->flagged)<span class="badge-red">Flagged</span>@endif</p>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6">
            <div class="card">
                <dl class="divide-y divide-line text-sm">
                    @foreach (['Started' => $F::dateTime($attempt->started_at), 'Deadline' => $F::dateTime($attempt->deadline_at), 'Submitted' => $attempt->submitted_at ? $F::dateTime($attempt->submitted_at).' ('.(\App\Models\ExamAttempt::SUBMIT_REASONS[$attempt->submit_reason] ?? $attempt->submit_reason).')' : null,
                        'Answered' => $answered.' of '.$attempt->question_count, 'Marked for review' => $review, 'Violations' => $attempt->violation_count,
                        'Last signal' => $lastSeen ? \Illuminate\Support\Carbon::createFromTimestamp($lastSeen)->diffForHumans() : null,
                        'Seat / room' => trim(($attempt->registration?->seat_no ?? '').' '.($attempt->registration?->room?->name ?? '')), 'IP address' => $attempt->ip_address,
                        'Browser' => \Illuminate\Support\Str::limit((string) $attempt->user_agent, 80)] as $k => $v)
                        <div class="flex justify-between gap-3 px-5 py-2.5"><dt class="text-slate-500">{{ $k }}</dt><dd class="text-right font-medium">{{ $v ?: '—' }}</dd></div>
                    @endforeach
                </dl>
            </div>
            @if ($attempt->isInProgress() && auth()->user()->can('incidents.manage'))
                <form method="POST" action="{{ route('monitoring.extend', $attempt) }}" class="card card-body space-y-3">
                    @csrf
                    <p class="font-display font-semibold">Give extra time</p>
                    <x-input name="minutes" type="number" min="1" max="120" label="Minutes" value="10" :required="true" />
                    <x-input name="reason" label="Reason" :required="true" placeholder="e.g. power failure at seat 12" />
                    <button class="btn-secondary w-full" x-data x-confirm="Add extra time for this candidate?">Add time</button>
                </form>
                <form method="POST" action="{{ route('monitoring.terminate', $attempt) }}" class="card card-body space-y-3 border-red-200">
                    @csrf
                    <p class="font-display font-semibold text-red-800">End this attempt</p>
                    <p class="text-xs text-slate-600">Submits the attempt now; answers saved so far are evaluated. An incident is recorded.</p>
                    <x-textarea name="reason" label="Reason" rows="2" :required="true" />
                    <button class="btn-danger w-full" x-data x-confirm="End this candidate's examination now? This cannot be undone.">End attempt</button>
                </form>
            @endif
            @if (in_array($attempt->status, ['submitted', 'auto_submitted'], true) && auth()->user()->can('incidents.manage'))
                @php($blocker = app(\App\Services\Monitoring\MonitoringService::class)->reopenBlocker($attempt))
                @php($timeLeft = $attempt->deadline_at->isFuture() ? (int) ceil(now()->diffInMinutes($attempt->deadline_at)) : 0)
                <form method="POST" action="{{ route('monitoring.reopen', $attempt) }}" class="card card-body space-y-3">
                    @csrf
                    <p class="font-display font-semibold">Reopen this attempt</p>
                    @if ($blocker)
                        <p class="text-xs text-slate-600">{{ $blocker }}</p>
                    @else
                        <p class="text-xs text-slate-600">For an attempt submitted by mistake. The candidate continues with their saved answers{{ $timeLeft ? ' and '.$timeLeft.' minute(s) left' : '' }}. Activity and camera alert counts are kept. An incident is recorded.</p>
                        <x-input name="minutes" type="number" min="0" max="120" label="Extra minutes" :value="$timeLeft ? 0 : 10" :required="! $timeLeft"
                                 :help="$timeLeft ? 'Optional.' : 'The time is over: give the candidate time to continue.'" />
                        <x-input name="reason" label="Reason" :required="true" placeholder="e.g. submitted by mistake, confirmed by invigilator" />
                        <button class="btn-secondary w-full" x-data x-confirm="Reopen this candidate's examination?">Reopen attempt</button>
                    @endif
                </form>
            @endif
            @can('incidents.manage')
            <form method="POST" action="{{ route('monitoring.incident', $attempt->exam) }}" class="card card-body space-y-3">
                @csrf <input type="hidden" name="exam_attempt_id" value="{{ $attempt->id }}">
                <p class="font-display font-semibold">Record an incident</p>
                <x-select name="category" label="Category" :options="['misconduct' => 'Misconduct', 'technical' => 'Technical problem', 'identity' => 'Identity', 'health' => 'Health', 'disturbance' => 'Disturbance', 'other' => 'Other']" :required="true" />
                <x-select name="severity" label="Severity" :options="['low' => 'Low', 'medium' => 'Medium', 'high' => 'High']" :required="true" />
                <x-select name="action_taken" label="Action" :options="['none' => 'None', 'warning' => 'Verbal warning given']" placeholder="—" />
                <x-textarea name="description" label="Details" rows="2" :required="true" />
                <button class="btn-secondary w-full">Record</button>
            </form>
            @endcan
        </div>
        <div class="space-y-6 lg:col-span-2">
            @if ($snapshots->isNotEmpty())
                {{-- Evidence photos of camera alerts (camera_evidence examinations): a compact list; a photo is only
                     loaded (and its view audit-logged) when opened in the viewer, where it is confirmed or dismissed. --}}
                @php($pending = $snapshots->where('review', 'pending')->count())
                @php($items = $snapshots->values()->map(fn ($s) => [
                    'id' => $s->id, 'label' => $s->event->label(), 'time' => $F::dateTime($s->event->created_at), 'sha' => $s->sha256,
                    'review' => $s->review, 'by' => $s->reviewer?->name, 'at' => $s->reviewed_at ? $F::dateTime($s->reviewed_at) : null,
                    'url' => $s->hasImage() ? route('monitoring.snapshot', $s) : null, 'action' => route('monitoring.snapshot.review', $s),
                ]))
                <div class="card scroll-mt-20" id="camera-evidence" x-data="evidenceReview(@js($items), @js(request()->boolean('review')))" @keydown.window="key($event)">
                    <div class="card-header flex-wrap gap-2">
                        <h2 class="flex items-center gap-2 font-display font-semibold"><x-icon name="camera" class="size-5 text-slate-500" /> Camera evidence</h2>
                        @if ($pending)<span class="badge-amber">{{ $pending }} to review</span>@else<span class="badge-gray">All reviewed</span>@endif
                        @if ($pending && auth()->user()->can('incidents.manage'))
                            <button type="button" class="btn-primary btn-sm ml-auto" @click="openNext()">Review{{ $pending > 1 ? ' next' : '' }}</button>
                        @endif
                    </div>
                    <p class="border-b border-line px-5 py-2 text-xs text-slate-500">Detection can be wrong – look at each photo before deciding. Opening a photo is recorded in the audit log.</p>
                    <ul class="max-h-80 divide-y divide-line overflow-y-auto text-sm">
                        <template x-for="(item, i) in items" :key="item.id">
                            <li class="flex items-center gap-3 px-5 py-2.5" :class="item.review !== 'pending' && 'text-slate-500'" :data-testid="'snapshot-' + item.id">
                                <x-icon name="camera" class="size-4 shrink-0 text-slate-400" />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-medium" :class="item.review === 'pending' && 'text-sky-900'" x-text="item.label"></p>
                                    <p class="text-xs text-slate-500" x-text="item.time + (item.by ? ' · ' + statusText(item) + ' by ' + item.by : '')"></p>
                                </div>
                                <span class="shrink-0" :class="{ 'badge-amber': item.review === 'pending', 'badge-red': item.review === 'confirmed', 'badge-gray': item.review === 'dismissed' }" x-text="statusText(item)"></span>
                                <button type="button" class="btn-ghost btn-sm shrink-0" x-show="item.url" @click="open(i)" :aria-label="'View photo: ' + item.label + ', ' + item.time"><x-icon name="eye" class="size-4" /> View</button>
                                <span class="w-16 shrink-0 text-right text-xs text-slate-400" x-show="!item.url">Deleted</span>
                            </li>
                        </template>
                    </ul>

                    {{-- Viewer --}}
                    <div x-show="current" x-cloak class="fixed inset-0 z-[60] flex items-end justify-center p-4 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="evidence-title">
                        <div class="fixed inset-0 bg-slate-900/70" @click="close()"></div>
                        <div class="relative flex max-h-full w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-white shadow-overlay" x-trap.noscroll="current">
                            <div class="flex items-center gap-3 border-b border-line px-5 py-3">
                                <div class="min-w-0 flex-1">
                                    <h2 id="evidence-title" class="truncate font-display font-semibold" x-text="current?.label"></h2>
                                    <p class="text-xs text-slate-500"><span x-text="current?.time"></span> · <span x-text="(index + 1) + ' of ' + items.length"></span></p>
                                </div>
                                <button type="button" class="btn-icon" @click="step(-1)" :disabled="index === 0" aria-label="Previous photo"><x-icon name="arrow-left" class="size-5" /></button>
                                <button type="button" class="btn-icon" @click="step(1)" :disabled="index === items.length - 1" aria-label="Next photo"><x-icon name="arrow-right" class="size-5" /></button>
                                <button type="button" class="btn-icon" @click="close()" aria-label="Close"><x-icon name="x" class="size-5" /></button>
                            </div>
                            <div class="grid min-h-0 flex-1 place-items-center bg-slate-900">
                                <template x-if="current?.url">
                                    <img :src="current.url" :alt="'Camera photo: ' + current.label" class="max-h-[60vh] w-auto object-contain">
                                </template>
                                <p x-show="current && !current.url" class="p-10 text-sm text-slate-300">The photo was deleted.</p>
                            </div>
                            <div class="space-y-3 border-t border-line px-5 py-4">
                                <p class="text-xs text-slate-500">SHA-256 <span class="font-mono break-all" x-text="current?.sha"></span></p>
                                <template x-if="current && current.review !== 'pending'">
                                    <p class="text-sm"><span :class="current.review === 'confirmed' ? 'badge-red' : 'badge-gray'" x-text="statusText(current)"></span>
                                        <span class="text-slate-500" x-text="(current.by ?? '') + (current.at ? ' · ' + current.at : '')"></span></p>
                                </template>
                                @can('incidents.manage')
                                    <template x-if="current && current.review === 'pending' && current.url">
                                        <div>
                                            <div x-show="!confirming" class="flex flex-wrap items-center gap-2">
                                                <button type="button" class="btn-primary btn-sm" @click="confirming = true">Confirm – it shows a problem</button>
                                                <form method="POST" :action="current.action" x-data x-confirm="Dismiss this alert as a detection mistake? The photo is deleted.">
                                                    @csrf <input type="hidden" name="decision" value="dismiss"><input type="hidden" name="continue" value="1">
                                                    <button class="btn-secondary btn-sm">Dismiss – detection mistake</button>
                                                </form>
                                                <span class="text-xs text-slate-500">Keys: ← → to move, Esc to close</span>
                                            </div>
                                            <form method="POST" :action="current.action" x-show="confirming" class="grid gap-3 sm:grid-cols-[10rem_1fr]">
                                                @csrf <input type="hidden" name="decision" value="confirm"><input type="hidden" name="continue" value="1">
                                                <label class="text-xs font-medium text-slate-600">Severity
                                                    <select name="severity" class="input mt-1"><option value="low">Low</option><option value="medium" selected>Medium</option><option value="high">High</option></select></label>
                                                <label class="text-xs font-medium text-slate-600">Note for the incident report (optional)
                                                    <input name="note" maxlength="1000" class="input mt-1" placeholder="What the photo shows"></label>
                                                <div class="flex gap-2 sm:col-span-2"><button class="btn-primary btn-sm">Confirm and record incident</button><button type="button" class="btn-ghost btn-sm" @click="confirming = false">Back</button></div>
                                            </form>
                                        </div>
                                    </template>
                                @endcan
                            </div>
                        </div>
                    </div>
                </div>
            @endif
            <div class="card">
                <div class="card-header"><h2 class="font-display font-semibold">Incidents</h2></div>
                <ul class="divide-y divide-line text-sm">
                    @forelse ($incidents as $i)
                        <li class="px-5 py-3"><span class="{{ ['low' => 'badge-gray', 'medium' => 'badge-amber', 'high' => 'badge-red'][$i->severity] }}">{{ ucfirst($i->severity) }}</span> <span class="font-medium">{{ str_replace('_', ' ', ucfirst($i->category)) }}</span> – {{ $i->description }}
                            <span class="block text-xs text-slate-500">{{ $i->reporter?->name }} · @dt($i->created_at){{ $i->action_taken ? ' · '.$i->action_taken : '' }}</span></li>
                    @empty
                        <li class="px-5 py-3 text-slate-500">None.</li>
                    @endforelse
                </ul>
            </div>
            <div class="card">
                <div class="card-header"><h2 class="font-display font-semibold">Activity timeline</h2><span class="text-xs text-slate-500">Server time</span></div>
                <ol class="divide-y divide-line text-sm">
                    @forelse ($events as $e)
                        <li class="flex gap-3 px-5 py-2"><span class="w-20 shrink-0 font-mono text-xs text-slate-500">{{ $F::local($e->created_at)->format('H:i:s') }}</span>
                            <span @class(['text-amber-800 font-medium' => in_array($e->type, \App\Models\AttemptActivityEvent::VIOLATION_TYPES), 'text-sky-800 font-medium' => in_array($e->type, \App\Models\AttemptActivityEvent::CAMERA_ALERTS)])>{{ $e->label() }}{{ isset($e->meta['duration_ms']) ? ' ('.max(1, intdiv($e->meta['duration_ms'], 1000)).' s)' : '' }}{{ $e->sequence ? ' (#'.$e->sequence.')' : '' }}</span>
                            @if ($e->meta)<span class="text-xs text-slate-500">{{ collect($e->meta)->map(fn ($v, $k) => $k.': '.(is_scalar($v) ? $v : json_encode($v)))->join(', ') }}</span>@endif</li>
                    @empty
                        <li class="px-5 py-3 text-slate-500">No events.</li>
                    @endforelse
                </ol>
            </div>
        </div>
    </div>
</x-layouts.app>
