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
                    @foreach (['Started' => $F::dateTime($attempt->started_at), 'Deadline' => $F::dateTime($attempt->deadline_at), 'Submitted' => $attempt->submitted_at ? $F::dateTime($attempt->submitted_at).' ('.$attempt->submit_reason.')' : null,
                        'Answered' => $answered.' of '.$attempt->question_count, 'Marked for review' => $review, 'Browser events' => $attempt->violation_count,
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
                            <span @class(['text-amber-800 font-medium' => in_array($e->type, \App\Models\AttemptActivityEvent::VIOLATION_TYPES)])>{{ \App\Models\AttemptActivityEvent::LABELS[$e->type] ?? $e->type }}{{ $e->sequence ? ' (#'.$e->sequence.')' : '' }}</span>
                            @if ($e->meta)<span class="text-xs text-slate-500">{{ collect($e->meta)->map(fn ($v, $k) => $k.': '.(is_scalar($v) ? $v : json_encode($v)))->join(', ') }}</span>@endif</li>
                    @empty
                        <li class="px-5 py-3 text-slate-500">No events.</li>
                    @endforelse
                </ol>
            </div>
        </div>
    </div>
</x-layouts.app>
