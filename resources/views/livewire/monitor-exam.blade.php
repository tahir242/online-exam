@php($c = $snap['counts'])
@php($fmt = fn ($s) => $s === null ? '—' : sprintf('%d:%02d', intdiv($s, 60), $s % 60))
<div wire:poll.10s.visible>
    <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        @foreach (['registered' => ['Registered', 'gray'], 'not_started' => ['Not started', 'gray'], 'writing' => ['Writing', 'green'], 'idle' => ['No signal', 'amber'], 'submitted' => ['Submitted', 'blue'], 'flagged' => ['Flagged', 'red']] as $k => [$label, $tone])
            <button type="button" wire:click="$set('filter', '{{ in_array($k, ['registered', 'flagged']) ? ($k === 'flagged' ? 'attention' : 'all') : $k }}')" class="card card-body text-left transition hover:border-brand/40">
                <p class="text-xs font-medium tracking-wide text-slate-500 uppercase">{{ $label }}</p>
                <p @class(['num font-display text-2xl font-semibold', 'text-emerald-700' => $tone === 'green', 'text-amber-700' => $tone === 'amber', 'text-sky-700' => $tone === 'blue', 'text-red-700' => $tone === 'red' && $c[$k] > 0])>{{ $c[$k] }}</p>
            </button>
        @endforeach
    </div>

    @if ($c['photos'] ?? 0)
        {{-- Evidence photos waiting for a decision: one short line, the photos themselves are on each candidate's page. --}}
        <div class="mb-4 flex flex-wrap items-center gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-900" role="status">
            <x-icon name="camera" class="size-5 shrink-0" />
            <span><strong>{{ $c['photos'] }}</strong> camera {{ \Illuminate\Support\Str::plural('photo', $c['photos']) }} to review. Open a candidate marked <em>to review</em>.</span>
            <button type="button" wire:click="$set('filter', 'attention')" class="btn-ghost btn-sm ml-auto">Show those candidates</button>
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-4">
        <div class="card overflow-hidden xl:col-span-3">
            <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
                <input type="search" wire:model.live.debounce.400ms="search" class="input max-w-xs" placeholder="Search name, username, seat" aria-label="Search candidates">
                <select wire:model.live="filter" class="input w-auto" aria-label="Filter">
                    <option value="all">All candidates</option><option value="attention">Needs attention</option><option value="writing">Writing</option>
                    <option value="idle">No signal</option><option value="not_started">Not started</option><option value="submitted">Submitted</option>
                </select>
                @if ($rooms->isNotEmpty())
                    <select wire:model.live="roomId" class="input w-auto" aria-label="Room"><option value="">All rooms</option>@foreach ($rooms as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                @endif
                <span class="ml-auto text-xs text-slate-500">Updated {{ \App\Support\Format::time(\Illuminate\Support\Carbon::createFromTimestamp($snap['built_at'])) }} · refreshes every 10 s</span>
            </div>
            <table class="table text-sm">
                <thead><tr><th>Candidate</th><th>Seat</th><th>Status</th><th class="text-right">Progress</th><th class="text-right">Time left</th><th class="text-right">Activity</th><th></th></tr></thead>
                <tbody class="divide-y divide-line">
                @forelse ($rows as $r)
                    <tr @class(['bg-red-50/60' => $r['flagged']]) wire:key="row-{{ $r['user_id'] }}">
                        <td><div class="flex items-center gap-2.5">@if ($r['photo'])<img src="{{ route('users.photo', $r['user_id']) }}" alt="" loading="lazy" class="size-9 shrink-0 rounded-full object-cover ring-1 ring-line">@else<span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-100 text-xs font-semibold text-slate-500">{{ mb_strtoupper(mb_substr($r['name'], 0, 1)) }}</span>@endif<div><span class="font-medium">{{ $r['name'] }}</span><br><span class="text-xs text-slate-500">{{ $r['username'] }}{{ $r['ref'] ? ' · '.$r['ref'] : '' }}</span></div></div></td>
                        <td class="text-xs">{{ $r['seat'] ?? '—' }}{{ $r['room'] ? ' · '.$r['room'] : '' }}</td>
                        <td>
                            @switch($r['state'])
                                @case('writing')<span class="badge-green">Writing</span>@break
                                @case('idle')<span class="badge-amber">No signal{{ $r['last_seen'] !== null ? ' '.intdiv($r['last_seen'], 60).' min' : '' }}</span>@break
                                @case('not_started')<span class="badge-gray">Not started</span>@break
                                @case('terminated')<span class="badge-red">Ended by invigilator</span>@break
                                @case('auto_submitted')<span class="badge-blue">Auto-submitted{{ in_array($r['reason'], ['violations', 'camera_alerts'], true) ? ' ('.\App\Models\ExamAttempt::SUBMIT_REASONS[$r['reason']].')' : '' }}</span>@break
                                @default<span class="badge-blue">Submitted</span>
                            @endswitch
                            @if ($r['flagged'])<span class="badge-red">Flagged</span>@endif
                            @switch($r['camera'] ?? null)
                                @case('ok')<span class="badge-slate" title="Camera on, one face in view">Camera ✓</span>@break
                                @case('no_face')<span class="badge-blue">Camera: no face</span>@break
                                @case('multiple_faces')<span class="badge-blue">Camera: several faces</span>@break
                                @case('looking_away')<span class="badge-blue">Camera: looking away</span>@break
                                @case('off')<span class="badge-blue">Camera off</span>@break
                            @endswitch
                            @if ($r['photos'])<a href="{{ route('monitoring.attempt', $r['attempt_id']) }}#camera-evidence" class="badge-amber inline-flex items-center gap-1 hover:underline" title="Camera photos waiting for review"><x-icon name="camera" class="size-3.5" />{{ $r['photos'] }} to review</a>@endif
                        </td>
                        <td class="text-right">@if ($r['questions']){{ $r['answered'] }}/{{ $r['questions'] }}<div class="mt-1 ml-auto h-1.5 w-20 rounded bg-slate-100"><div class="h-1.5 rounded bg-brand" style="width: {{ round($r['answered'] / max(1, $r['questions']) * 100) }}%"></div></div>@else — @endif</td>
                        <td class="num text-right">{{ $fmt($r['remaining']) }}</td>
                        <td class="text-right">@if ($r['violations'])<span class="{{ $r['violations'] >= 3 ? 'badge-red' : 'badge-amber' }}">{{ $r['violations'] }} event(s)</span>@else<span class="text-slate-400">0</span>@endif</td>
                        <td class="text-right">@if ($r['attempt_id'])<a href="{{ route('monitoring.attempt', $r['attempt_id']) }}" class="btn-ghost btn-sm">Details</a>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty title="No candidates match" icon="users" /></td></tr>
                @endforelse
                </tbody>
            </table>
            @if ($total > 500)<p class="p-3 text-xs text-slate-500">Showing 500 of {{ $total }} – use search or filters.</p>@endif
        </div>
        <div class="card h-fit">
            <div class="card-header"><h2 class="font-display font-semibold">Recent events</h2></div>
            <ul class="max-h-[36rem] divide-y divide-line overflow-y-auto text-sm">
                @forelse ($events as $e)
                    <li class="px-4 py-2.5"><span @class(['font-medium', 'text-amber-800' => in_array($e->type, \App\Models\AttemptActivityEvent::VIOLATION_TYPES), 'text-sky-800' => in_array($e->type, \App\Models\AttemptActivityEvent::CAMERA_TYPES)])>{{ $e->label() }}</span>
                        <span class="block text-xs text-slate-500">{{ $e->user?->name }} · {{ \App\Support\Format::time($e->created_at) }}</span></li>
                @empty
                    <li class="px-4 py-3 text-slate-500">No events yet.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
