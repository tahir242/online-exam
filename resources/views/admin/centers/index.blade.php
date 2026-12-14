<x-layouts.app title="Examination centres">
    <x-page-header title="Examination venues" subtitle="Centres, their rooms and seating, and the staff who invigilate there.">
        <x-slot:actions>
            <button type="button" class="btn-primary" @click="$dispatch('open-modal', 'new-center')"><x-icon name="plus" class="size-4" /> New centre</button>
        </x-slot:actions>
    </x-page-header>
    @include('admin.centers.tabs')

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
        <x-input name="q" label="Search" :value="request('q')" placeholder="Name, code or city" class="min-w-56" />
        <x-select name="status" label="Status" :options="['' => 'Active', 'inactive' => 'Inactive', 'all' => 'All']" :value="request('status')" />
        <button class="btn-secondary"><x-icon name="search" class="size-4" /> Filter</button>
    </form>

    @if ($centers->isEmpty())
        <div class="card"><x-empty title="No examination centres" icon="building">
            Add the places where examinations are held. Each centre has rooms with a seating capacity and computer seats.
            <x-slot:actions><button type="button" class="btn-primary" @click="$dispatch('open-modal', 'new-center')"><x-icon name="plus" class="size-4" /> Add the first centre</button></x-slot:actions>
        </x-empty></div>
    @else
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($centers as $c)
                <a href="{{ route('admin.centers.show', $c) }}" class="card card-hover block p-5">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-mono text-xs text-slate-500">{{ $c->code }}</p>
                            <h2 class="truncate font-display font-semibold text-ink">{{ $c->name }}</h2>
                            <p class="mt-0.5 flex items-center gap-1 truncate text-sm text-slate-500"><x-icon name="map-pin" class="size-3.5 shrink-0" /> {{ collect([$c->address, $c->city])->filter()->join(', ') ?: 'No address' }}</p>
                        </div>
                        @unless ($c->is_active)<span class="badge-slate">Inactive</span>@endunless
                    </div>
                    <dl class="mt-4 grid grid-cols-4 gap-2 text-center">
                        @foreach (['Rooms' => $c->rooms_count, 'Seats' => (int) $c->rooms_sum_capacity, 'Computers' => (int) $c->rooms_sum_computer_seats, 'Staff' => $c->staff_count] as $k => $v)
                            <div class="rounded-lg bg-slate-50 py-2"><dt class="text-[11px] text-slate-500">{{ $k }}</dt><dd class="num font-display font-semibold text-ink">{{ number_format($v) }}</dd></div>
                        @endforeach
                    </dl>
                    @if ($c->upcoming_exams_count)<p class="mt-3 text-xs text-brand">{{ $c->upcoming_exams_count }} upcoming examination(s)</p>@endif
                </a>
            @endforeach
        </div>
    @endif

    <x-modal name="new-center" title="New examination centre" max-width="2xl" :open="$errors->any()">
        @include('admin.centers.form', ['center' => new App\Models\ExamCenter()])
    </x-modal>
</x-layouts.app>
