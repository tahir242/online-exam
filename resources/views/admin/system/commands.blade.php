<x-layouts.app title="Maintenance commands">
    <h1 class="page-title">Maintenance commands</h1>
    <p class="muted mb-6">Only the commands listed here can be run, with fixed options. Each run is recorded in the audit log. There is no free-form shell.</p>
    @if (session('command_output'))
        <div class="card mb-6"><div class="card-header"><h2 class="font-display font-semibold">Output</h2></div>
            <pre class="max-h-96 overflow-auto bg-slate-900 p-4 text-xs text-slate-100">{{ session('command_output') }}</pre></div>
    @endif
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card lg:col-span-2">
            <ul class="divide-y divide-line">
                @foreach ($commands as $key => [$cmd, $args, $desc, $danger])
                    <li class="px-5 py-4" x-data="{ open: false }">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div><p class="font-mono text-sm font-semibold">php artisan {{ $cmd }} {{ collect($args)->map(fn ($v, $k) => is_bool($v) ? $k : (is_array($v) ? implode(' ', $v) : $v))->join(' ') }}</p><p class="text-sm text-slate-600">{{ $desc }}</p></div>
                            <button type="button" class="{{ $danger ? 'btn-danger' : 'btn-secondary' }} btn-sm" @click="open = !open">Run…</button>
                        </div>
                        <form method="POST" action="{{ route('admin.system.commands.run') }}" class="mt-3 flex flex-wrap items-end gap-2" x-show="open" x-cloak>
                            @csrf <input type="hidden" name="command" value="{{ $key }}">
                            <label class="text-sm">Type <code class="rounded bg-slate-100 px-1">{{ $key }}</code> to confirm
                                <input name="confirm" class="input mt-1" autocomplete="off" required></label>
                            <button class="{{ $danger ? 'btn-danger' : 'btn-primary' }}">Run now</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </div>
        <div class="card h-fit">
            <div class="card-header"><h2 class="font-display font-semibold">Recent runs</h2></div>
            <ul class="divide-y divide-line text-sm">
                @forelse ($history as $h)
                    <li class="px-5 py-2.5"><span class="font-mono">{{ $h->new_values['command'] ?? '' }}</span> <span class="{{ ($h->new_values['exit'] ?? 1) === 0 ? 'text-emerald-700' : 'text-red-700' }}">exit {{ $h->new_values['exit'] ?? '?' }}</span>
                        <span class="block text-xs text-slate-500">{{ $h->user?->name }} · @dt($h->created_at)</span></li>
                @empty
                    <li class="px-5 py-3 text-slate-500">No commands run yet.</li>
                @endforelse
            </ul>
        </div>
    </div>
</x-layouts.app>
