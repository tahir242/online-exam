<x-layouts.app title="Audit log">
    <h1 class="page-title mb-6">Audit log</h1>
    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-5">
        <x-select name="event" label="Area" :options="$events->mapWithKeys(fn ($e) => [$e => ucfirst($e)])->all()" :value="request('event')" placeholder="All" />
        <x-input name="user" label="User" :value="request('user')" placeholder="Name or username" />
        <x-input name="from" type="date" label="From" :value="request('from')" />
        <x-input name="to" type="date" label="To" :value="request('to')" />
        <div class="flex items-end"><button class="btn-primary w-full">Filter</button></div>
    </form>
    <div class="card overflow-hidden">
        <table class="table text-sm">
            <thead><tr><th>When</th><th>User</th><th>Event</th><th>Subject</th><th>Changes</th><th>IP</th></tr></thead>
            <tbody class="divide-y divide-line">
            @forelse ($logs as $l)
                <tr class="align-top">
                    <td class="whitespace-nowrap text-xs">@dt($l->created_at)</td>
                    <td>{{ $l->user?->name ?? 'System' }}</td>
                    <td><span class="font-mono text-xs">{{ $l->event }}</span>@if ($l->description)<span class="block text-xs text-slate-500">{{ $l->description }}</span>@endif</td>
                    <td class="text-xs">{{ $l->auditable_type ? class_basename($l->auditable_type).' #'.$l->auditable_id : '—' }}</td>
                    <td class="max-w-md text-xs">
                        @foreach ((array) $l->new_values as $k => $v)
                            <div class="break-all"><span class="text-slate-500">{{ $k }}:</span>
                                @if (array_key_exists($k, (array) $l->old_values))<del class="text-red-700">{{ is_scalar($l->old_values[$k]) || $l->old_values[$k] === null ? \Illuminate\Support\Str::limit((string) ($l->old_values[$k] ?? '∅'), 80) : json_encode($l->old_values[$k]) }}</del> →@endif
                                {{ is_scalar($v) || $v === null ? \Illuminate\Support\Str::limit((string) ($v ?? '∅'), 80) : \Illuminate\Support\Str::limit(json_encode($v), 120) }}</div>
                        @endforeach
                        @if (empty($l->new_values) && ! empty($l->old_values))<span class="text-slate-500">{{ \Illuminate\Support\Str::limit(json_encode($l->old_values), 120) }}</span>@endif
                    </td>
                    <td class="text-xs">{{ $l->ip_address }}</td>
                </tr>
            @empty
                <tr><td colspan="6"><x-empty title="No audit entries" icon="list" /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $logs->links() }}</div>
</x-layouts.app>
