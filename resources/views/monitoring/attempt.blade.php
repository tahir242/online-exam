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
        @php($pending = $snapshots->where('review', 'pending')->count())
        @php($tabs = array_filter(['timeline' => 'Timeline', 'incidents' => 'Incidents', 'evidence' => $snapshots->isNotEmpty() ? 'Camera evidence' : null]))
        @php($counts = ['evidence' => $snapshots->count(), 'incidents' => $incidents->count(), 'timeline' => $events->count()])
        <div class="card scroll-mt-20 lg:col-span-2 self-start" id="camera-evidence"
             x-data="tabs(@js(array_keys($tabs)), @js($pending ? 'evidence' : 'timeline'), { 'camera-evidence': 'evidence' })">
            <div class="flex flex-wrap gap-x-1 border-b border-line px-3" role="tablist" aria-label="Candidate record">
                @foreach ($tabs as $name => $title)
                    <button type="button" role="tab" id="tab-{{ $name }}" aria-controls="panel-{{ $name }}"
                            :aria-selected="tab === @js($name)" :tabindex="tab === @js($name) ? 0 : -1"
                            @click="show(@js($name))" @keydown="key($event, @js($name))"
                            class="-mb-px flex shrink-0 items-center gap-2 border-b-2 px-3 py-3 text-sm font-medium transition-colors"
                            :class="tab === @js($name) ? 'border-brand text-ink' : 'border-transparent text-slate-500 hover:text-ink'">
                        {{ $title }}
                        @if ($name === 'evidence' && $pending)
                            <span class="badge-amber" title="{{ $pending }} to review">{{ $pending }}<span class="sr-only"> to review</span></span>
                        @else
                            <span class="badge-gray">{{ $counts[$name] }}</span>
                        @endif
                    </button>
                @endforeach
            </div>

            @if ($snapshots->isNotEmpty())
                {{-- Evidence photos of camera alerts: small copies in a grid, paged; the full photo opens in the
                     viewer, where it is confirmed or dismissed. --}}
                @php($items = $snapshots->values()->map(fn ($s) => [
                    'id' => $s->id, 'label' => $s->event->label(), 'time' => $F::dateTime($s->event->created_at), 'sha' => $s->sha256,
                    'review' => $s->review, 'by' => $s->reviewer?->name, 'at' => $s->reviewed_at ? $F::dateTime($s->reviewed_at) : null,
                    'url' => $s->hasImage() ? route('monitoring.snapshot', $s) : null,
                    'thumb' => $s->hasImage() ? route('monitoring.snapshot.thumbnail', $s) : null, 'action' => route('monitoring.snapshot.review', $s),
                ]))
                <div id="panel-evidence" role="tabpanel" class="scroll-mt-20" aria-labelledby="tab-evidence" x-show="tab === 'evidence'" x-cloak
                     x-data="evidenceReview(@js($items), @js(request()->boolean('review')))" @keydown.window="key($event)">
                    <div class="flex flex-wrap items-center gap-2 px-5 pt-4">
                        @foreach (['pending' => 'To review', 'confirmed' => 'Confirmed', 'dismissed' => 'Dismissed', 'all' => 'All'] as $f => $fl)
                            <button type="button" class="rounded-full border px-3 py-1 text-xs font-medium"
                                    :class="filter === @js($f) ? 'border-brand bg-brand text-white' : 'border-line text-slate-600 hover:border-slate-400'"
                                    :aria-pressed="filter === @js($f)" @click="setFilter(@js($f))">{{ $fl }} (<span x-text="count(@js($f))"></span>)</button>
                        @endforeach
                        @if ($pending && auth()->user()->can('incidents.manage'))
                            <button type="button" class="btn-primary btn-sm ml-auto" @click="openNext()">Review{{ $pending > 1 ? ' next' : '' }}</button>
                        @endif
                    </div>
                    <p class="px-5 pt-2 text-xs text-slate-500">Detection can be wrong – open each photo before deciding. Viewing photos is recorded in the audit log.</p>
                    <ul class="grid grid-cols-2 gap-3 p-5 sm:grid-cols-3 xl:grid-cols-4">
                        <template x-for="item in visible" :key="item.id">
                            <li :data-testid="'snapshot-' + item.id">
                                <button type="button" class="group block w-full overflow-hidden rounded-lg border border-line text-left focus-visible:outline-2 focus-visible:outline-brand"
                                        :class="item.review === 'pending' && 'border-amber-300'"
                                        @click="open(item.i)" :aria-label="'Open photo: ' + item.label + ', ' + item.time + ', ' + statusText(item)">
                                    <div class="relative aspect-[4/3] bg-slate-100">
                                        <template x-if="item.thumb">
                                            <img :src="item.thumb" alt="" loading="lazy" class="size-full object-cover transition-opacity group-hover:opacity-90">
                                        </template>
                                        <div x-show="!item.thumb" class="grid size-full place-items-center text-xs text-slate-400">Photo deleted</div>
                                        <span class="absolute left-2 top-2" :class="{ 'badge-amber': item.review === 'pending', 'badge-red': item.review === 'confirmed', 'badge-gray': item.review === 'dismissed' }" x-text="statusText(item)"></span>
                                    </div>
                                    <div class="px-2.5 py-2">
                                        <p class="truncate text-xs font-medium" x-text="item.label"></p>
                                        <p class="truncate text-xs text-slate-500" x-text="item.time"></p>
                                    </div>
                                </button>
                            </li>
                        </template>
                    </ul>
                    <p x-show="shown.length === 0" class="px-5 pb-5 text-sm text-slate-500">No photos here.</p>
                    @include('monitoring.partials.pager', ['label' => 'Photo pages'])

                    {{-- Viewer --}}
                    <div x-show="current" x-cloak class="fixed inset-0 z-[60] flex items-end justify-center p-4 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="evidence-title">
                        <div class="fixed inset-0 bg-slate-900/70" @click="close()"></div>
                        <div class="relative flex max-h-full w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-white shadow-overlay" x-trap.noscroll="current">
                            <div class="flex items-center gap-3 border-b border-line px-5 py-3">
                                <div class="min-w-0 flex-1">
                                    <h2 id="evidence-title" class="truncate font-display font-semibold" x-text="current?.label"></h2>
                                    <p class="text-xs text-slate-500"><span x-text="current?.time"></span> · <span x-text="position"></span></p>
                                </div>
                                <button type="button" class="btn-icon" @click="step(-1)" :disabled="!hasStep(-1)" aria-label="Previous photo"><x-icon name="arrow-left" class="size-5" /></button>
                                <button type="button" class="btn-icon" @click="step(1)" :disabled="!hasStep(1)" aria-label="Next photo"><x-icon name="arrow-right" class="size-5" /></button>
                                <button type="button" class="btn-icon" @click="close()" aria-label="Close"><x-icon name="x" class="size-5" /></button>
                            </div>
                            {{-- Fixed height, so the dialog does not jump while a photo loads. A new image element per photo:
                                 the previous photo is never shown under the next alert's details. --}}
                            <div class="relative grid h-[min(60vh,30rem)] shrink-0 place-items-center overflow-hidden bg-slate-900">
                                <template x-for="photo in (current?.url ? [current] : [])" :key="photo.id">
                                    <div class="absolute inset-0 grid place-items-center" x-data="{ loaded: false, failed: false }">
                                        <img :src="photo.thumb" alt="" aria-hidden="true" class="absolute inset-0 size-full object-contain opacity-60 blur-sm" x-show="!loaded && !failed">
                                        <p x-show="!loaded && !failed" class="relative rounded-full bg-slate-900/70 px-3 py-1 text-xs text-white">Loading photo…</p>
                                        <p x-show="failed" x-cloak class="relative text-sm text-slate-300">The photo could not be loaded.</p>
                                        <img :src="photo.url" :alt="'Camera photo: ' + photo.label" class="relative max-h-full max-w-full object-contain"
                                             x-show="loaded" x-cloak x-on:load="loaded = true" x-on:error="failed = true" x-init="$nextTick(() => { if ($el.complete && $el.naturalWidth) loaded = true })">
                                    </div>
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

            <div id="panel-incidents" role="tabpanel" class="scroll-mt-20" aria-labelledby="tab-incidents" x-show="tab === 'incidents'" x-cloak x-data="pager({{ $incidents->count() }}, 10)">
                <ul class="divide-y divide-line text-sm">
                    @forelse ($incidents as $i)
                        <li class="px-5 py-3" x-show="shows({{ $loop->index }})"><span class="{{ ['low' => 'badge-gray', 'medium' => 'badge-amber', 'high' => 'badge-red'][$i->severity] }}">{{ ucfirst($i->severity) }}</span> <span class="font-medium">{{ str_replace('_', ' ', ucfirst($i->category)) }}</span> – {{ $i->description }}
                            <span class="block text-xs text-slate-500">{{ $i->reporter?->name }} · @dt($i->created_at){{ $i->action_taken ? ' · '.$i->action_taken : '' }}</span></li>
                    @empty
                        <li class="px-5 py-3 text-slate-500">No incidents.</li>
                    @endforelse
                </ul>
                @include('monitoring.partials.pager', ['label' => 'Incident pages'])
            </div>

            <div id="panel-timeline" role="tabpanel" class="scroll-mt-20" aria-labelledby="tab-timeline" x-show="tab === 'timeline'" x-cloak x-data="pager({{ $events->count() }}, 25)">
                <p class="border-b border-line px-5 py-2 text-xs text-slate-500">Newest first · server time</p>
                <ol class="divide-y divide-line text-sm">
                    @forelse ($events as $e)
                        <li class="flex gap-3 px-5 py-2" x-show="shows({{ $loop->index }})"><span class="w-20 shrink-0 font-mono text-xs text-slate-500">{{ $F::local($e->created_at)->format('H:i:s') }}</span>
                            <span @class(['text-amber-800 font-medium' => in_array($e->type, \App\Models\AttemptActivityEvent::VIOLATION_TYPES), 'text-sky-800 font-medium' => in_array($e->type, \App\Models\AttemptActivityEvent::CAMERA_ALERTS)])>{{ $e->label() }}{{ isset($e->meta['duration_ms']) ? ' ('.max(1, intdiv($e->meta['duration_ms'], 1000)).' s)' : '' }}{{ $e->sequence ? ' (#'.$e->sequence.')' : '' }}</span>
                            @if ($e->meta)<span class="text-xs text-slate-500">{{ collect($e->meta)->map(fn ($v, $k) => $k.': '.(is_scalar($v) ? $v : json_encode($v)))->join(', ') }}</span>@endif</li>
                    @empty
                        <li class="px-5 py-3 text-slate-500">No events.</li>
                    @endforelse
                </ol>
                @include('monitoring.partials.pager', ['label' => 'Timeline pages'])
            </div>
        </div>
    </div>
</x-layouts.app>
