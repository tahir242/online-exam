<x-layouts.app title="Courses">
    <x-page-header title="Academic management" subtitle="The course catalogue, academic sessions, student groups and enrollments." />
    @include('admin.academic.tabs')

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="space-y-4">
            <form method="GET" class="flex flex-wrap items-end gap-3">
                <x-input name="q" label="Search" :value="request('q')" placeholder="Code or name" class="min-w-48 flex-1" />
                <x-select name="type" label="Type" :options="App\Models\Course::TYPES" :value="request('type')" placeholder="All types" />
                <x-select name="status" label="Status" :options="['' => 'Active', 'inactive' => 'Inactive', 'all' => 'All']" :value="request('status')" />
                <button class="btn-secondary"><x-icon name="search" class="size-4" /> Filter</button>
            </form>
            <div class="card overflow-hidden">
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Course</th><th>Type</th><th class="text-right">Students</th><th class="text-right">Groups</th><th class="text-right">Papers</th><th class="text-right">Exams</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($courses as $c)
                            <tr class="{{ $editing->id === $c->id ? 'bg-brand-tint/50' : '' }}">
                                <td>
                                    <a href="{{ route('admin.courses.show', $c) }}" class="font-medium text-ink hover:text-brand"><span class="font-mono text-xs text-slate-500">{{ $c->code }}</span> {{ $c->name }}</a>
                                    @if ($c->program)<p class="text-xs text-slate-500">Part of {{ $c->program->code }}</p>@endif
                                    @unless ($c->is_active)<span class="badge-slate">Inactive</span>@endunless
                                </td>
                                <td class="text-xs">{{ App\Models\Course::TYPES[$c->course_type] ?? $c->course_type }}</td>
                                <td class="num text-right">{{ $c->active_enrollments_count }}</td>
                                <td class="num text-right">{{ $c->groups_count }}</td>
                                <td class="num text-right">{{ $c->papers_count }}</td>
                                <td class="num text-right">{{ $c->exams_count }}</td>
                                <td class="text-right whitespace-nowrap">
                                    <a href="{{ route('admin.courses.index', ['edit' => $c->id] + request()->query()) }}" class="btn-icon" aria-label="Edit {{ $c->code }}"><x-icon name="pencil" class="size-4" /></a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7"><x-empty title="No courses found" icon="book">Add the courses or programs your institution offers.</x-empty></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            {{ $courses->links() }}
        </div>

        <form method="POST" action="{{ $editing->exists ? route('admin.courses.update', $editing) : route('admin.courses.store') }}" class="card h-fit xl:sticky xl:top-24">
            @csrf @if ($editing->exists) @method('PUT') @endif
            <div class="card-header">
                <h2 class="card-title">{{ $editing->exists ? 'Edit '.$editing->code : 'Add a course' }}</h2>
                @if ($editing->exists)<a href="{{ route('admin.courses.index') }}" class="link text-sm">New</a>@endif
            </div>
            <div class="card-body space-y-4">
                <div class="grid grid-cols-3 gap-3">
                    <x-input name="code" label="Code" :value="$editing->code" required maxlength="30" class="font-mono" />
                    <x-input name="name" label="Name" :value="$editing->name" required maxlength="150" class="col-span-2" />
                </div>
                <x-select name="course_type" label="Type" :options="App\Models\Course::TYPES" :value="$editing->course_type" required />
                @if ($programs->isNotEmpty())
                    <x-select name="parent_id" label="Part of program" :options="$programs" :value="$editing->parent_id" placeholder="None" />
                @endif
                <x-textarea name="description" label="Description" :value="$editing->description" rows="3" />
                <x-checkbox name="is_active" label="Active" :checked="$editing->is_active" help="Inactive courses keep their history but are not offered for new enrollments or papers." />
            </div>
            <div class="flex items-center justify-between gap-2 border-t border-line px-5 py-4">
                @if ($editing->exists)
                    <button form="delete-course" class="btn-ghost text-red-700">Delete</button>
                @else <span></span> @endif
                <button class="btn-primary"><x-icon name="check" class="size-4" /> {{ $editing->exists ? 'Save' : 'Add course' }}</button>
            </div>
        </form>
        @if ($editing->exists)
            <form id="delete-course" method="POST" action="{{ route('admin.courses.destroy', $editing) }}" x-data x-confirm="Delete {{ $editing->code }}? Only possible when it has no history.">@csrf @method('DELETE')</form>
        @endif
    </div>
</x-layouts.app>
