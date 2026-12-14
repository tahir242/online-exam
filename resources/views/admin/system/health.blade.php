<x-layouts.app title="System health">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div><h1 class="page-title">System health</h1><p class="muted">Checked @dt(now())</p></div>
        <a href="{{ route('admin.system.health') }}" class="btn-secondary"><x-icon name="refresh" class="size-4" /> Check again</a>
    </div>
    <div class="grid gap-6 lg:grid-cols-2">
        @foreach ($checks as $group => $items)
            <div class="card">
                <div class="card-header"><h2 class="font-display font-semibold">{{ $group }}</h2></div>
                <ul class="divide-y divide-line text-sm">
                    @foreach ($items as $c)
                        <li class="flex items-start gap-3 px-5 py-3">
                            <span @class(['mt-0.5 grid size-5 shrink-0 place-items-center rounded-full text-xs font-bold text-white', 'bg-emerald-600' => $c['ok'] === true, 'bg-red-600' => $c['ok'] === false, 'bg-slate-400' => $c['ok'] === null])>{{ $c['ok'] === true ? '✓' : ($c['ok'] === false ? '!' : 'i') }}</span>
                            <span><span class="font-medium text-ink">{{ $c['label'] }}</span><span class="block text-slate-600">{{ $c['detail'] }}</span></span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
</x-layouts.app>
