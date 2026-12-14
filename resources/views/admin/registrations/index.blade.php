@php use App\Models\ExamRegistration; @endphp
<x-layouts.app :title="'Candidates – '.$exam->title">
    <x-page-header title="Candidates" :eyebrow="$exam->code" :back="route('admin.exams.show', $exam)" :back-label="$exam->title"
                   :subtitle="($counts['approved'] ?? 0).' registered · '.($counts['pending'] ?? 0).' awaiting approval · '.($counts['cancelled'] ?? 0).' cancelled'">
        <x-slot:actions>
            <a href="{{ route('admin.registrations.export', [$exam] + request()->query()) }}" class="btn-secondary"><x-icon name="download" class="size-4" /> Candidate list</a>
            <a href="{{ route('admin.registrations.import', ['exam' => $exam->id]) }}" class="btn-secondary"><x-icon name="upload" class="size-4" /> Import</a>
            <button type="button" class="btn-primary" @click="$dispatch('open-modal', 'register')"><x-icon name="plus" class="size-4" /> Register</button>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 lg:grid-cols-3">
        @if ($counts['pending'] ?? 0)
            <form method="POST" action="{{ route('admin.registrations.bulk', $exam) }}" class="flex items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" x-data x-confirm="Approve all {{ $counts['pending'] }} pending registrations?">
                @csrf <input type="hidden" name="action" value="approve_pending">
                <span>{{ $counts['pending'] }} registration(s) await approval.</span><button class="btn-success btn-sm">Approve all</button>
            </form>
        @endif
        @if ($exam->mode === 'onsite')
            @if ($exam->centers->isEmpty())
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">No centre is selected for this on-site examination. <a href="{{ route('admin.exams.edit', $exam) }}" class="font-semibold underline">Choose centres</a>.</div>
            @elseif ($unseated)
                <form method="POST" action="{{ route('admin.registrations.bulk', $exam) }}" class="flex items-center justify-between gap-3 rounded-xl border border-line bg-white px-4 py-3 text-sm shadow-xs" x-data x-confirm="Seat the {{ $unseated }} candidate(s) without a room, filling rooms in order?">
                    @csrf <input type="hidden" name="action" value="allocate_seats">
                    <span>{{ $unseated }} candidate(s) have no room or seat yet.</span><button class="btn-secondary btn-sm"><x-icon name="squares" class="size-4" /> Allocate seats</button>
                </form>
            @else
                <div class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"><x-icon name="check" class="size-4" /> Every candidate has a seat.</div>
            @endif
        @endif
    </div>

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
        <x-input name="q" label="Search" :value="request('q')" placeholder="Name, username or reg. no." class="min-w-56" />
        <x-select name="status" label="Status" :options="ExamRegistration::STATUSES" :value="request('status')" placeholder="All" />
        @if ($centers->count() > 1)<x-select name="center" label="Centre" :options="$centers" :value="request('center')" placeholder="All centres" />@endif
        @if ($exam->mode === 'onsite')<x-select name="seating" label="Seating" :options="['unseated' => 'Without a seat']" :value="request('seating')" placeholder="All" />@endif
        <button class="btn-secondary"><x-icon name="search" class="size-4" /> Filter</button>
    </form>

    <div class="card overflow-hidden" x-data="{ seat: null }">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Candidate</th><th>Enrollment</th>@if ($exam->mode === 'onsite')<th>Centre / room / seat</th>@endif<th>Registration</th><th>Attempt</th><th></th></tr></thead>
                <tbody>
                @forelse ($registrations as $r)
                    <tr>
                        <td>
                            <a href="{{ route('admin.users.show', $r->user_id) }}" class="font-medium text-ink hover:text-brand">{{ $r->user->name }}</a>
                            @unless ($r->user->is_active)<span class="badge-red ml-1">inactive</span>@endunless
                            <span class="block text-xs text-slate-500">{{ $r->user->profile?->registration_no ?? $r->user->username }}</span>
                        </td>
                        <td class="text-xs">{{ $r->enrollment ? ($r->enrollment->group?->name ?? 'Enrolled') : ($exam->course_id ? '— not enrolled' : '—') }}</td>
                        @if ($exam->mode === 'onsite')
                            <td class="text-sm">
                                <button type="button" class="text-left hover:text-brand" @click="seat = @js(['action' => route('admin.registrations.update', [$exam, $r]), 'name' => $r->user->name, 'center' => $r->exam_center_id, 'room' => $r->exam_room_id, 'seat' => $r->seat_no]); $dispatch('open-modal', 'seat')">
                                    {{ $r->center?->code ?? '—' }}@if ($r->room) / {{ $r->room->name }}@endif @if ($r->seat_no)<span class="badge-gray ml-1">{{ $r->seat_no }}</span>@endif
                                    <x-icon name="pencil" class="ml-1 inline size-3 text-slate-400" />
                                </button>
                            </td>
                        @endif
                        <td><span class="{{ ['approved' => 'badge-green', 'pending' => 'badge-amber', 'cancelled' => 'badge-slate'][$r->status] }}">{{ ExamRegistration::STATUSES[$r->status] }}</span>
                            @if ($r->cancel_reason)<span class="block text-xs text-slate-500">{{ $r->cancel_reason }}</span>@endif</td>
                        <td class="text-xs">{{ isset($attempted[$r->user_id]) ? str_replace('_', ' ', ucfirst($attempted[$r->user_id])) : '—' }}</td>
                        <td class="text-right whitespace-nowrap">
                            @if ($r->status === 'pending')
                                <form method="POST" action="{{ route('admin.registrations.approve', [$exam, $r]) }}" class="inline">@csrf<button class="btn-ghost btn-sm text-emerald-700">Approve</button></form>
                            @endif
                            @if ($r->status !== 'cancelled' && ! isset($attempted[$r->user_id]))
                                <form method="POST" action="{{ route('admin.registrations.cancel', [$exam, $r]) }}" class="inline" x-data x-confirm="Cancel the registration of {{ $r->user->name }}?">@csrf<button class="btn-ghost btn-sm text-red-700">Cancel</button></form>
                            @elseif ($r->status === 'cancelled')
                                <form method="POST" action="{{ route('admin.registrations.restore', [$exam, $r]) }}" class="inline">@csrf<button class="btn-ghost btn-sm">Restore</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty title="No candidates registered" icon="users">Register students one at a time, everyone enrolled in a course, or import a list from Excel.</x-empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if ($exam->mode === 'onsite')
            <x-modal name="seat" title="Seating">
                <template x-if="seat">
                    <form method="POST" :action="seat.action" class="space-y-4">
                        @csrf @method('PUT')
                        <p class="text-sm text-slate-600" x-text="seat.name"></p>
                        <div><label class="label" for="seat-center">Centre</label>
                            <select id="seat-center" name="exam_center_id" class="input" x-model="seat.center"><option value="">—</option>@foreach ($centers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
                        <div><label class="label" for="seat-room">Room</label>
                            <select id="seat-room" name="exam_room_id" class="input" x-model="seat.room"><option value="">—</option>@foreach ($rooms as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                            <p class="help">Choosing a room also sets its centre.</p></div>
                        <div><label class="label" for="seat-no">Seat</label><input id="seat-no" name="seat_no" class="input" x-model="seat.seat" maxlength="20"></div>
                        <div class="flex justify-end gap-2"><button type="button" class="btn-secondary" @click="show = false">Cancel</button><button class="btn-primary">Save</button></div>
                    </form>
                </template>
            </x-modal>
        @endif
    </div>
    <div class="mt-4">{{ $registrations->links() }}</div>

    <x-modal name="register" title="Register candidates" max-width="2xl" :open="$errors->hasAny(['student', 'course_id'])">
        <div x-data="{ tab: @js($errors->has('course_id') ? 'course' : 'one') }" class="space-y-4">
            <div class="flex gap-2 rounded-lg bg-slate-100 p-1 text-sm font-medium">
                <button type="button" class="flex-1 rounded-md px-3 py-1.5" :class="tab === 'one' ? 'bg-white shadow-sm' : 'text-slate-600'" @click="tab = 'one'">One student</button>
                <button type="button" class="flex-1 rounded-md px-3 py-1.5" :class="tab === 'course' ? 'bg-white shadow-sm' : 'text-slate-600'" @click="tab = 'course'">Everyone enrolled in a course</button>
            </div>
            <form x-show="tab === 'one'" method="POST" action="{{ route('admin.registrations.store', $exam) }}" class="space-y-4">
                @csrf
                <x-input name="student" label="Student" required placeholder="Username, email or registration number" />
                @if ($exam->mode === 'onsite' && $rooms->isNotEmpty())
                    <div class="grid grid-cols-2 gap-3">
                        <x-select name="exam_room_id" label="Room" :options="$rooms" placeholder="Allocate later" />
                        <x-input name="seat_no" label="Seat" maxlength="20" />
                    </div>
                @endif
                <div class="flex justify-end"><button class="btn-primary"><x-icon name="check" class="size-4" /> Register</button></div>
            </form>
            <form x-show="tab === 'course'" x-cloak method="POST" action="{{ route('admin.registrations.bulk', $exam) }}" class="space-y-4" x-data x-confirm="Register every active student matching these choices?">
                @csrf <input type="hidden" name="action" value="register">
                <x-select name="course_id" label="Course" :options="$courses" :value="$exam->course_id" placeholder="Choose a course" required id="bulk-course" />
                <div class="grid grid-cols-2 gap-3">
                    <x-select name="academic_session_id" label="Session" :options="$sessions" :value="$exam->academic_session_id" placeholder="Any session" id="bulk-session" />
                    <x-select name="student_group_id" label="Group" :options="$groups" placeholder="Every group" id="bulk-group" />
                </div>
                @if ($centers->count() > 1)<x-select name="exam_center_id" label="Centre" :options="$centers" placeholder="Decide when allocating seats" id="bulk-center" />@endif
                <p class="text-xs text-slate-500">Only students with an active enrollment are registered. Students already registered are left as they are.</p>
                <div class="flex justify-end"><button class="btn-primary"><x-icon name="users" class="size-4" /> Register students</button></div>
            </form>
        </div>
    </x-modal>
</x-layouts.app>
