<x-layouts.app title="Invigilation">
    <h1 class="page-title mb-6">My invigilation duties</h1>
    <div class="mb-8 grid gap-4 md:grid-cols-2">
        @forelse ($running as $e)
            <a href="{{ route('monitoring.exam', $e) }}" class="card card-body block border-emerald-300 transition hover:shadow">
                <div class="flex justify-between"><p class="font-display text-lg font-semibold">{{ $e->title }}</p><span class="badge-green">Running</span></div>
                <p class="text-sm text-slate-500">ends {{ \App\Support\Format::moment($e->ends_at) }}{{ $e->centers->isNotEmpty() ? ' · '.$e->centers->pluck('name')->join(', ') : '' }}</p>
                <p class="mt-2 text-sm">{{ $e->writing_count }} writing of {{ $e->registered_count }} · <span class="{{ $e->flagged_count ? 'font-semibold text-red-700' : '' }}">{{ $e->flagged_count }} flagged</span></p>
                <span class="btn-primary mt-4">Open live monitoring</span>
            </a>
        @empty
            <div class="card md:col-span-2"><x-empty title="None of your examinations is running now" icon="clock" /></div>
        @endforelse
    </div>
    <div class="card">
        <div class="card-header"><h2 class="font-display font-semibold">Upcoming</h2></div>
        <ul class="divide-y divide-line text-sm">
            @forelse ($upcoming as $e)
                <li class="flex justify-between gap-3 px-5 py-3"><span><span class="font-medium">{{ $e->title }}</span><span class="block text-xs text-slate-500">{{ $e->centers->pluck('name')->join(', ') }}</span></span><span>@dt($e->starts_at)</span></li>
            @empty
                <li class="px-5 py-3 text-slate-500">No upcoming duties assigned.</li>
            @endforelse
        </ul>
    </div>
</x-layouts.app>
