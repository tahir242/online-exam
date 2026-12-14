<x-layouts.student title="Home">
    <div class="mb-6">
        <h1 class="page-title">Welcome, {{ auth()->user()->name }}</h1>
        <p class="muted">Your examinations, results and announcements.</p>
    </div>

    @foreach ($announcements as $a)
        <div class="mb-4 rounded-xl border border-sky-200 bg-sky-50 p-4">
            <p class="font-display font-semibold text-sky-900">{{ $a->title }}</p>
            <p class="mt-1 text-sm whitespace-pre-line text-sky-900/90">{{ $a->body }}</p>
        </div>
    @endforeach

    <h2 class="mb-3 font-display text-lg font-semibold">Upcoming and available examinations</h2>
    @forelse ($cards as $card)
        @php($exam = $card['exam'])
        @php($state = $exam->state())
        <div class="card mb-4" @if ($state === 'upcoming') x-data="{ poll: null }" x-init="poll = setInterval(async () => { const r = await fetch('{{ route('student.exam.status', $exam) }}', {headers: {Accept: 'application/json'}}); if (r.ok && (await r.json()).state !== 'upcoming') location.reload(); }, 15000)" @endif>
            <div class="card-body flex flex-col gap-4 sm:flex-row sm:items-center">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="font-display text-lg font-semibold text-ink">{{ $exam->title }}</h3>
                        @if ($card['finished'])<span class="badge-gray">Completed</span>
                        @elseif ($card['check']['attempt'])<span class="badge-amber">In progress</span>
                        @elseif ($state === 'running')<span class="badge-green">Open now</span>
                        @else<span class="badge-blue">Upcoming</span>@endif
                        @if ($card['registration']->status === 'pending')<span class="badge-amber">Registration awaiting approval</span>@endif
                    </div>
                    <dl class="mt-2 grid grid-cols-1 gap-x-6 gap-y-1 text-sm text-slate-600 sm:grid-cols-3">
                        <div><dt class="inline font-medium text-slate-500">Starts:</dt> <dd class="inline">@dt($exam->starts_at)</dd></div>
                        <div><dt class="inline font-medium text-slate-500">Duration:</dt> <dd class="inline">{{ \App\Support\Format::duration($exam->duration_minutes) }}</dd></div>
                        <div><dt class="inline font-medium text-slate-500">Mode:</dt> <dd class="inline">{{ $exam->mode === 'onsite' ? 'On-site' : 'Online' }}{{ $card['registration']->center ? ' · '.$card['registration']->center->name : '' }}{{ $card['registration']->room ? ' · Room '.$card['registration']->room->name : '' }}{{ $card['registration']->seat_no ? ' · Seat '.$card['registration']->seat_no : '' }}</dd></div>
                    </dl>
                    @if (! $card['check']['ok'] && ! $card['finished'] && $state !== 'upcoming')
                        <p class="mt-2 text-sm text-amber-800">{{ $card['check']['reason'] }}</p>
                    @endif
                </div>
                <div class="shrink-0">
                    @if ($card['finished'])
                        <a href="{{ route('student.exams') }}" class="btn-secondary">View</a>
                    @elseif ($card['check']['attempt'])
                        <a href="{{ route('attempt.take', $card['check']['attempt']) }}" class="btn-primary">Continue examination</a>
                    @elseif ($card['check']['ok'])
                        <a href="{{ route('student.exam.show', $exam) }}" class="btn-primary">Start examination</a>
                    @else
                        <a href="{{ route('student.exam.show', $exam) }}" class="btn-secondary">Instructions</a>
                    @endif
                </div>
            </div>
        </div>
    @empty
        <div class="card"><x-empty title="No upcoming examinations" icon="calendar">When the examination office registers you for an examination it will appear here.</x-empty></div>
    @endforelse

    <div class="mt-8 grid gap-6 md:grid-cols-2">
        <div class="card">
            <div class="card-header"><h2 class="font-display font-semibold">Recent examinations</h2><a href="{{ route('student.exams') }}" class="text-sm font-medium text-brand hover:underline">All exams</a></div>
            <ul class="divide-y divide-line">
                @forelse ($history as $attempt)
                    <li class="flex items-center justify-between px-5 py-3 text-sm">
                        <span><span class="font-medium text-ink">{{ $attempt->exam->title }}</span><br><span class="text-slate-500">Submitted @dt($attempt->submitted_at)</span></span>
                        @if ($attempt->result_status === 'published')
                            <a href="{{ route('student.results.show', $attempt) }}" class="btn-secondary btn-sm">Result</a>
                        @else
                            <span class="badge-gray">Result not yet published</span>
                        @endif
                    </li>
                @empty
                    <li><x-empty title="No examinations taken yet" icon="clipboard" /></li>
                @endforelse
            </ul>
        </div>
        <x-stat label="Published results" :value="$published" icon="check-circle" :href="route('student.results')" tone="green" />
    </div>
</x-layouts.student>
