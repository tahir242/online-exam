<x-layouts.app title="Rooms">
    <x-page-header title="Examination venues" subtitle="All rooms across centres. Open a centre to add or change rooms." />
    @include('admin.centers.tabs')
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
        <x-select name="center" label="Centre" :options="$centers" :value="request('center')" placeholder="All centres" class="min-w-56" />
        <button class="btn-secondary"><x-icon name="search" class="size-4" /> Filter</button>
    </form>
    <div class="card overflow-hidden">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Centre</th><th>Room</th><th class="text-right">Capacity</th><th class="text-right">Computer seats</th><th class="text-right">Candidates seated</th></tr></thead>
                <tbody>
                @forelse ($rooms as $r)
                    <tr class="{{ $r->is_active && $r->center?->is_active ? '' : 'text-slate-400' }}">
                        <td><a href="{{ route('admin.centers.show', $r->exam_center_id) }}" class="link">{{ $r->center?->name }}</a></td>
                        <td class="font-medium">{{ $r->name }}</td>
                        <td class="num text-right">{{ $r->capacity }}</td>
                        <td class="num text-right">{{ $r->computer_seats }}</td>
                        <td class="num text-right">{{ $r->registrations_count }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-empty title="No rooms yet" icon="squares">Rooms are added on each centre's page.</x-empty></td></tr>
                @endforelse
                </tbody>
                @if ($rooms->isNotEmpty())
                    <tfoot><tr class="font-semibold"><td colspan="2" class="px-4 py-3">Total</td><td class="num px-4 text-right">{{ number_format($rooms->sum('capacity')) }}</td><td class="num px-4 text-right">{{ number_format($rooms->sum('computer_seats')) }}</td><td></td></tr></tfoot>
                @endif
            </table>
        </div>
    </div>
</x-layouts.app>
