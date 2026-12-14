@php use App\Models\StudentEnrollment; use App\Support\Format; @endphp
<x-layouts.app title="Enrollments">
    <x-page-header title="Academic management" subtitle="The course catalogue, academic sessions, student groups and enrollments.">
        <x-slot:actions>
            <a href="{{ route('admin.enrollments.export', request()->query()) }}" class="btn-secondary"><x-icon name="download" class="size-4" /> Export</a>
            <button type="button" class="btn-secondary" @click="$dispatch('open-modal', 'bulk-enroll')"><x-icon name="users" class="size-4" /> Bulk enroll</button>
            <button type="button" class="btn-primary" @click="$dispatch('open-modal', 'enroll')"><x-icon name="plus" class="size-4" /> Enroll a student</button>
        </x-slot:actions>
    </x-page-header>
    @include('admin.academic.tabs')

    @if ($sessions->isEmpty())
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Create an <a href="{{ route('admin.sessions.index') }}" class="font-semibold underline">academic session</a> before enrolling students.
        </div>
    @endif

    <form method="GET" class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-6 lg:items-end">
        <x-input name="q" label="Student" :value="request('q')" placeholder="Name, username or reg. no." class="lg:col-span-2" />
        <x-select name="course" label="Course" :options="$courses" :value="request('course')" placeholder="All courses" />
        <x-select name="session" label="Session" :options="$sessions" :value="request('session')" placeholder="All sessions" />
        <x-select name="status" label="Status" :options="StudentEnrollment::STATUSES + ['all' => 'Any status']" :value="request('status', 'active')" />
        <div class="flex gap-2">
            @if (request('group'))<input type="hidden" name="group" value="{{ request('group') }}">@endif
            <button class="btn-secondary flex-1"><x-icon name="search" class="size-4" /> Filter</button>
            @if (request()->hasAny(['q', 'course', 'session', 'status', 'group']))<a href="{{ route('admin.enrollments.index') }}" class="btn-ghost">Clear</a>@endif
        </div>
    </form>
    @if (request('group'))
        <p class="mb-3 text-sm text-slate-600">Showing group <strong>{{ $groups[request('group')] ?? App\Models\StudentGroup::find(request('group'))?->name }}</strong>.</p>
    @endif

    <div class="card overflow-hidden" x-data="{ edit: null }">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Student</th><th>Course</th><th>Session</th><th>Group</th><th>Status</th><th>Enrolled</th><th></th></tr></thead>
                <tbody>
                @forelse ($enrollments as $e)
                    <tr>
                        <td>
                            <a href="{{ route('admin.users.show', $e->user_id) }}" class="font-medium text-ink hover:text-brand">{{ $e->user?->name }}</a>
                            <p class="text-xs text-slate-500">{{ $e->user?->profile?->registration_no ?? $e->user?->username }}@if ($e->enrollment_no) · {{ $e->enrollment_no }}@endif</p>
                        </td>
                        <td class="text-sm">{{ $e->course?->code }}</td>
                        <td class="text-sm">{{ $e->academicSession?->name }}</td>
                        <td class="text-sm">{{ $e->group?->name ?? '—' }}</td>
                        <td><span class="{{ $e->status === 'active' ? 'badge-green' : ($e->status === 'completed' ? 'badge-blue' : 'badge-slate') }}">{{ StudentEnrollment::STATUSES[$e->status] ?? $e->status }}</span></td>
                        <td class="text-xs whitespace-nowrap text-slate-600">{{ Format::date($e->enrolled_on) }}@if ($e->ended_on)<br>ended {{ Format::date($e->ended_on) }}@endif</td>
                        <td class="text-right">
                            <button type="button" class="btn-icon" aria-label="Change enrollment"
                                    @click="edit = @js(['id' => $e->id, 'name' => $e->user?->name, 'label' => $e->label(), 'status' => $e->status, 'group' => $e->student_group_id, 'no' => $e->enrollment_no, 'notes' => $e->notes, 'course' => $e->course_id, 'action' => route('admin.enrollments.update', $e), 'delete' => route('admin.enrollments.destroy', $e)]); $dispatch('open-modal', 'edit-enrollment')">
                                <x-icon name="pencil" class="size-4" />
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty title="No enrollments match" icon="academic-cap">Enroll students individually or in bulk, or change the filters.</x-empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <x-modal name="edit-enrollment" title="Change enrollment">
            <template x-if="edit">
                <div>
                    <p class="mb-4 text-sm text-slate-600"><strong x-text="edit.name"></strong> · <span x-text="edit.label"></span></p>
                    <form method="POST" :action="edit.action" class="space-y-4">
                        @csrf @method('PUT')
                        <div>
                            <label class="label" for="enr-status">Status</label>
                            <select id="enr-status" name="status" class="input" x-model="edit.status">
                                @foreach (StudentEnrollment::STATUSES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                            </select>
                            <p class="help">Ending an enrollment keeps it in the student's history.</p>
                        </div>
                        <div>
                            <label class="label" for="enr-group">Group</label>
                            <select id="enr-group" name="student_group_id" class="input" x-model="edit.group">
                                <option value="">No group</option>
                                @foreach (App\Models\StudentGroup::where('is_active', true)->orderBy('name')->get(['id', 'name', 'course_id']) as $g)
                                    <option value="{{ $g->id }}" x-show="!{{ $g->course_id ?? 'null' }} || {{ $g->course_id ?? 'null' }} == edit.course">{{ $g->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="label" for="enr-no">Enrollment no.</label><input id="enr-no" name="enrollment_no" class="input" x-model="edit.no"></div>
                            <div x-show="edit.status !== 'active'"><label class="label" for="enr-end">Ended on</label><input id="enr-end" type="date" name="ended_on" class="input"></div>
                        </div>
                        <div><label class="label" for="enr-notes">Notes</label><textarea id="enr-notes" name="notes" rows="2" class="input" x-model="edit.notes"></textarea></div>
                        <div class="flex items-center justify-between gap-2">
                            <button type="submit" :form="'del-enr-' + edit.id" class="btn-ghost text-red-700">Remove (entered by mistake)</button>
                            <button class="btn-primary"><x-icon name="check" class="size-4" /> Save</button>
                        </div>
                    </form>
                    <form :id="'del-enr-' + edit.id" method="POST" :action="edit.delete" x-data x-confirm="Remove this enrollment completely? Use a status such as Withdrawn to keep history.">@csrf @method('DELETE')</form>
                </div>
            </template>
        </x-modal>
    </div>
    <div class="mt-4">{{ $enrollments->links() }}</div>

    {{-- Individual enrollment --}}
    <x-modal name="enroll" title="Enroll a student" :open="$errors->has('student')">
        <form method="POST" action="{{ route('admin.enrollments.store') }}" class="space-y-4">
            @csrf
            <x-input name="student" label="Student" required placeholder="Username, email or registration number" help="The student must already have an account." />
            @include('admin.academic.partials.placement', ['prefix' => 'one'])
            <x-input name="enrollment_no" label="Enrollment / roll number" id="one-no" />
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="show = false">Cancel</button>
                <button class="btn-primary"><x-icon name="check" class="size-4" /> Enroll</button>
            </div>
        </form>
    </x-modal>

    {{-- Bulk enrollment --}}
    <x-modal name="bulk-enroll" title="Bulk enroll students" max-width="2xl" :open="$errors->has('identifiers')">
        <form method="POST" action="{{ route('admin.enrollments.bulk') }}" class="space-y-4" x-data="{ source: 'list' }">
            @csrf
            <div class="flex gap-2 rounded-lg bg-slate-100 p-1 text-sm font-medium">
                <button type="button" class="flex-1 rounded-md px-3 py-1.5" :class="source === 'list' ? 'bg-white shadow-sm' : 'text-slate-600'" @click="source = 'list'">Paste a list</button>
                <button type="button" class="flex-1 rounded-md px-3 py-1.5" :class="source === 'group' ? 'bg-white shadow-sm' : 'text-slate-600'" @click="source = 'group'">Copy a group (promotion)</button>
            </div>
            <div x-show="source === 'list'">
                <x-textarea name="identifiers" label="Students" rows="6" placeholder="One per line: username, email or registration number" x-bind:disabled="source !== 'list'"
                            help="Up to 2,000 at a time. Students already actively enrolled are skipped." />
            </div>
            <div x-show="source === 'group'" x-cloak>
                <x-select name="from_group" label="Enroll every active student of" :options="App\Models\StudentGroup::with('academicSession')->orderBy('name')->get()->mapWithKeys(fn ($g) => [$g->id => $g->label()])" placeholder="Choose a group" x-bind:disabled="source !== 'group'" />
            </div>
            <div class="rounded-xl border border-line p-4">
                <p class="eyebrow mb-3">Enroll into</p>
                @include('admin.academic.partials.placement', ['prefix' => 'bulk'])
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="show = false">Cancel</button>
                <button class="btn-primary"><x-icon name="users" class="size-4" /> Enroll students</button>
            </div>
        </form>
    </x-modal>
</x-layouts.app>
