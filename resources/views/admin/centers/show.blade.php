@php use App\Support\Format; @endphp
<x-layouts.app :title="$center->name">
    <x-page-header :title="$center->name" :eyebrow="$center->code" :back="route('admin.centers.index')" back-label="Centres">
        <x-slot:meta>
            <p class="mt-1 flex items-center gap-1 text-sm text-slate-500"><x-icon name="map-pin" class="size-4" /> {{ collect([$center->address, $center->city])->filter()->join(', ') ?: 'No address' }}
                @unless ($center->is_active)<span class="badge-slate ml-2">Inactive</span>@endunless</p>
        </x-slot:meta>
        <x-slot:actions>
            <button type="button" class="btn-secondary" @click="$dispatch('open-modal', 'edit-center')"><x-icon name="pencil" class="size-4" /> Edit centre</button>
            <form method="POST" action="{{ route('admin.centers.destroy', $center) }}" x-data x-confirm="Delete {{ $center->name }}? Only possible when no examination has used it.">@csrf @method('DELETE')<button class="btn-ghost text-red-700">Delete</button></form>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-4">
        <x-stat label="Rooms" :value="$center->rooms->count()" icon="squares" />
        <x-stat label="Seats" :value="number_format($center->rooms->sum('capacity'))" icon="users" tone="blue" />
        <x-stat label="Computer seats" :value="number_format($center->rooms->sum('computer_seats'))" icon="server" tone="green" />
        <x-stat label="Staff" :value="$center->staff->count()" icon="user-group" tone="amber" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <div class="card overflow-hidden" x-data="{ edit: null }">
                <div class="card-header"><h2 class="card-title">Rooms</h2>
                    <button type="button" class="btn-secondary btn-sm" @click="edit = { action: @js(route('admin.centers.rooms.store', $center)), method: 'POST', name: '', code: '', capacity: 30, computer_seats: 0, is_active: true }; $dispatch('open-modal', 'room')"><x-icon name="plus" class="size-4" /> Add room</button>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Room</th><th class="text-right">Capacity</th><th class="text-right">Computer seats</th><th class="text-right">Candidates seated</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($center->rooms as $r)
                            <tr class="{{ $r->is_active ? '' : 'text-slate-400' }}">
                                <td class="font-medium">{{ $r->name }} @if ($r->code)<span class="font-mono text-xs text-slate-500">{{ $r->code }}</span>@endif @unless ($r->is_active)<span class="badge-slate">Inactive</span>@endunless</td>
                                <td class="num text-right">{{ $r->capacity }}</td>
                                <td class="num text-right">{{ $r->computer_seats }}</td>
                                <td class="num text-right">{{ $r->registrations_count }}</td>
                                <td class="text-right whitespace-nowrap">
                                    <button type="button" class="btn-icon" aria-label="Edit room {{ $r->name }}"
                                            @click="edit = @js(['action' => route('admin.rooms.update', $r), 'method' => 'PUT'] + $r->only(['name', 'code', 'capacity', 'computer_seats', 'is_active'])); $dispatch('open-modal', 'room')"><x-icon name="pencil" class="size-4" /></button>
                                    <form method="POST" action="{{ route('admin.rooms.destroy', $r) }}" class="inline" x-data x-confirm="Delete room {{ $r->name }}?">@csrf @method('DELETE')<button class="btn-icon hover:text-red-700" aria-label="Delete room"><x-icon name="trash" class="size-4" /></button></form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-empty title="No rooms yet" icon="squares">Add the rooms candidates sit in, with their capacity and computer seats.</x-empty></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <x-modal name="room" title="Room">
                    <template x-if="edit">
                        <form method="POST" :action="edit.action" class="space-y-4">
                            @csrf <input type="hidden" name="_method" :value="edit.method">
                            <div class="grid grid-cols-3 gap-3">
                                <div class="col-span-2"><label class="label" for="room-name">Name</label><input id="room-name" name="name" class="input" x-model="edit.name" required maxlength="100"></div>
                                <div><label class="label" for="room-code">Code</label><input id="room-code" name="code" class="input" x-model="edit.code" maxlength="30"></div>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div><label class="label" for="room-cap">Capacity</label><input id="room-cap" type="number" min="0" name="capacity" class="input" x-model="edit.capacity" required></div>
                                <div><label class="label" for="room-pc">Computer seats</label><input id="room-pc" type="number" min="0" name="computer_seats" class="input" x-model="edit.computer_seats" required></div>
                            </div>
                            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" class="checkbox" x-model="edit.is_active"> Active</label>
                            <div class="flex justify-end gap-2"><button type="button" class="btn-secondary" @click="show = false">Cancel</button><button class="btn-primary"><x-icon name="check" class="size-4" /> Save room</button></div>
                        </form>
                    </template>
                </x-modal>
            </div>

            <div class="card overflow-hidden">
                <div class="card-header"><h2 class="card-title">Examinations at this centre</h2></div>
                <ul class="divide-y divide-line text-sm">
                    @forelse ($exams as $e)
                        <li class="flex items-center justify-between gap-3 px-6 py-3">
                            <a href="{{ route('admin.exams.show', $e) }}" class="min-w-0"><span class="font-medium text-ink hover:text-brand">{{ $e->title }}</span><span class="block text-xs text-slate-500">{{ Format::dateTime($e->starts_at) }}</span></a>
                            <span class="num text-xs text-slate-500">{{ $e->registrations_count }} candidates</span>
                        </li>
                    @empty
                        <li class="px-6 py-8 text-center text-slate-500">No recent or upcoming examinations.</li>
                    @endforelse
                </ul>
            </div>
        </div>

        <div class="space-y-6">
            <div class="card">
                <div class="card-header"><h2 class="card-title">Contact</h2></div>
                <dl class="card-body space-y-2 text-sm">
                    <div><dt class="text-slate-500">Person</dt><dd>{{ $center->contact_name ?: '—' }}</dd></div>
                    <div><dt class="text-slate-500">Phone</dt><dd>{{ $center->contact_phone ?: '—' }}</dd></div>
                    <div><dt class="text-slate-500">Email</dt><dd>@if ($center->contact_email)<a class="link" href="mailto:{{ $center->contact_email }}">{{ $center->contact_email }}</a>@else — @endif</dd></div>
                    @if ($center->notes)<div><dt class="text-slate-500">Notes</dt><dd class="whitespace-pre-line">{{ $center->notes }}</dd></div>@endif
                </dl>
            </div>
            <div class="card">
                <div class="card-header"><h2 class="card-title">Staff</h2></div>
                <ul class="divide-y divide-line text-sm">
                    @forelse ($center->staff as $s)
                        <li class="flex items-center justify-between gap-2 px-6 py-2.5">
                            <span>{{ $s->name }} <span class="block text-xs text-slate-500">{{ App\Http\Controllers\Admin\ExamCenterController::STAFF_ROLES[$s->pivot->role] ?? $s->pivot->role }}</span></span>
                            <form method="POST" action="{{ route('admin.centers.staff.detach', [$center, $s]) }}" x-data x-confirm="Remove {{ $s->name }} from this centre?">@csrf @method('DELETE')<button class="btn-icon hover:text-red-700" aria-label="Remove {{ $s->name }}"><x-icon name="x" class="size-4" /></button></form>
                        </li>
                    @empty
                        <li class="px-6 py-6 text-center text-slate-500">No staff assigned.</li>
                    @endforelse
                </ul>
                @if ($candidates->isNotEmpty())
                    <form method="POST" action="{{ route('admin.centers.staff.attach', $center) }}" class="space-y-3 border-t border-line p-5">
                        @csrf
                        <x-select name="user_id" label="Assign staff member" :options="$candidates" placeholder="Choose…" required />
                        <x-select name="role" label="Role" :options="App\Http\Controllers\Admin\ExamCenterController::STAFF_ROLES" value="invigilator" />
                        <button class="btn-secondary w-full"><x-icon name="plus" class="size-4" /> Assign</button>
                    </form>
                @endif
            </div>
        </div>
    </div>

    <x-modal name="edit-center" title="Edit centre" max-width="2xl" :open="$errors->hasAny(['code', 'name', 'address', 'city', 'contact_email'])">
        @include('admin.centers.form', ['center' => $center])
    </x-modal>
</x-layouts.app>
