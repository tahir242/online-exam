<x-layouts.app title="Live monitoring">
    <h1 class="page-title mb-6">Live monitoring</h1>
    <h2 class="mb-3 font-display text-lg font-semibold">Running now</h2>
    <div class="mb-8 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($running as $e)
            <a href="{{ route('monitoring.exam', $e) }}" class="card card-body block transition hover:border-brand/40 hover:shadow">
                <div class="flex items-start justify-between gap-2"><p class="font-display font-semibold">{{ $e->title }}</p><span class="badge-green">Live</span></div>
                <p class="text-xs text-slate-500">{{ $e->code }} · ends {{ \App\Support\Format::moment($e->ends_at) }}</p>
                <div class="mt-3 grid grid-cols-4 gap-2 text-center text-sm">
                    <div><p class="text-xs text-slate-500">Registered</p><p class="font-semibold">{{ $e->registered_count }}</p></div>
                    <div><p class="text-xs text-slate-500">Writing</p><p class="font-semibold text-emerald-700">{{ $e->writing_count }}</p></div>
                    <div><p class="text-xs text-slate-500">Submitted</p><p class="font-semibold">{{ $e->finished_count }}</p></div>
                    <div><p class="text-xs text-slate-500">Flagged</p><p class="font-semibold {{ $e->flagged_count ? 'text-red-700' : '' }}">{{ $e->flagged_count }}</p></div>
                </div>
            </a>
        @empty
            <div class="card md:col-span-2 xl:col-span-3"><x-empty title="No examination is running" icon="signal" /></div>
        @endforelse
    </div>
    <div class="grid gap-6 lg:grid-cols-2">
        <div class="card">
            <div class="card-header"><h2 class="font-display font-semibold">Starting in the next 7 days</h2></div>
            <ul class="divide-y divide-line text-sm">
                @forelse ($upcoming as $e)<li class="flex justify-between px-5 py-2.5"><a href="{{ route('monitoring.exam', $e) }}" class="hover:text-brand">{{ $e->title }}</a><span class="text-slate-500">@dt($e->starts_at)</span></li>
                @empty<li class="px-5 py-3 text-slate-500">None.</li>@endforelse
            </ul>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="font-display font-semibold">Recently finished</h2></div>
            <ul class="divide-y divide-line text-sm">
                @forelse ($recent as $e)<li class="flex justify-between px-5 py-2.5"><a href="{{ route('monitoring.exam', $e) }}" class="hover:text-brand">{{ $e->title }}</a><span class="text-slate-500">@dt($e->ends_at)</span></li>
                @empty<li class="px-5 py-3 text-slate-500">None.</li>@endforelse
            </ul>
        </div>
    </div>
</x-layouts.app>
