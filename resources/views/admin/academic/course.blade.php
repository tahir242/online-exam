@php use App\Support\Format; use App\Models\StudentEnrollment; @endphp
<x-layouts.app :title="$course->code">
    <x-page-header :title="$course->name" :eyebrow="$course->code.' · '.(App\Models\Course::TYPES[$course->course_type] ?? '')" :back="route('admin.courses.index')" back-label="Courses">
        <x-slot:actions>
            @can('enrollments.manage')<a href="{{ route('admin.enrollments.index', ['course' => $course->id]) }}" class="btn-secondary"><x-icon name="academic-cap" class="size-4" /> Enrollments</a>@endcan
            <a href="{{ route('admin.courses.index', ['edit' => $course->id]) }}" class="btn-secondary"><x-icon name="pencil" class="size-4" /> Edit</a>
        </x-slot:actions>
    </x-page-header>
    @if ($course->description)<p class="-mt-3 mb-6 max-w-3xl text-sm text-slate-600">{{ $course->description }}</p>@endif

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Students by session</h2></div>
            @if ($bySession->isEmpty())
                <x-empty title="No enrollments yet" icon="academic-cap" />
            @else
                <table class="table">
                    <thead><tr><th>Session</th>@foreach (StudentEnrollment::STATUSES as $label)<th class="text-right">{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach ($bySession as $sid => $rows)
                        <tr>
                            <td><a class="link" href="{{ route('admin.enrollments.index', ['course' => $course->id, 'session' => $sid, 'status' => 'all']) }}">{{ $sessions[$sid]->name ?? '—' }}</a>@if ($current?->id === $sid) <span class="badge-brand">Current</span>@endif</td>
                            @foreach (StudentEnrollment::STATUSES as $key => $label)<td class="num text-right">{{ $rows->firstWhere('status', $key)?->n ?? '—' }}</td>@endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        <div class="card">
            <div class="card-header"><h2 class="card-title">Groups</h2><a href="{{ route('admin.groups.index', ['course' => $course->id]) }}" class="link text-sm">Manage</a></div>
            <ul class="divide-y divide-line text-sm">
                @forelse ($groups as $g)
                    <li class="flex justify-between px-6 py-2.5"><span>{{ $g->name }} <span class="text-xs text-slate-500">{{ $g->academicSession?->name }}</span></span><span class="num text-slate-600">{{ $g->enrollments_count }}{{ $g->capacity ? ' / '.$g->capacity : '' }}</span></li>
                @empty
                    <li class="px-6 py-6 text-center text-slate-500">No groups.</li>
                @endforelse
            </ul>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="card-title">Papers</h2></div>
            <ul class="divide-y divide-line text-sm">
                @forelse ($papers as $p)
                    <li class="flex items-center justify-between gap-2 px-6 py-2.5"><a href="{{ route('admin.papers.show', $p) }}" class="font-medium hover:text-brand">{{ $p->title }} <span class="text-xs text-slate-500">{{ $p->code }} v{{ $p->version }}</span></a><span class="{{ App\Models\Paper::STATUS_BADGES[$p->status] }}">{{ App\Models\Paper::STATUSES[$p->status] }}</span></li>
                @empty
                    <li class="px-6 py-6 text-center text-slate-500">No papers linked to this course.</li>
                @endforelse
            </ul>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="card-title">Recent examinations</h2></div>
            <ul class="divide-y divide-line text-sm">
                @forelse ($exams as $e)
                    <li class="px-6 py-2.5"><a href="{{ route('admin.exams.show', $e) }}" class="font-medium hover:text-brand">{{ $e->title }}</a><span class="block text-xs text-slate-500">{{ Format::dateTime($e->starts_at) }}</span></li>
                @empty
                    <li class="px-6 py-6 text-center text-slate-500">No examinations.</li>
                @endforelse
            </ul>
        </div>
        @if ($course->children->isNotEmpty())
            <div class="card lg:col-span-2">
                <div class="card-header"><h2 class="card-title">Courses in this program</h2></div>
                <ul class="divide-y divide-line text-sm">
                    @foreach ($course->children as $child)
                        <li class="px-6 py-2.5"><a href="{{ route('admin.courses.show', $child) }}" class="hover:text-brand"><span class="font-mono text-xs">{{ $child->code }}</span> {{ $child->name }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</x-layouts.app>
