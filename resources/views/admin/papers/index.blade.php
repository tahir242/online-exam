<x-layouts.app title="Papers">
    <x-page-header title="Examination papers" subtitle="Create a paper, add its questions, send it for review, and use approved papers in examinations.">
        <x-slot:actions>
            @can('papers.import')
                <a href="{{ route('admin.papers.import') }}" class="btn-secondary"><x-icon name="upload" class="size-4" /> Import from Excel</a>
            @endcan
            @can('create', App\Models\Paper::class)
                @if ($aiGeneration)<a href="{{ route('admin.papers.ai.create') }}" class="btn-secondary"><x-icon name="sparkles" class="size-4" /> Generate with AI</a>@endif
                <a href="{{ route('admin.papers.create') }}" class="btn-primary"><x-icon name="plus" class="size-4" /> New paper</a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    {{-- Status tabs --}}
    @php($current = request('status'))
    <nav class="mb-4 flex gap-1 overflow-x-auto rounded-xl border border-line bg-white p-1 shadow-xs" aria-label="Filter by status">
        @foreach (['' => 'All active'] + App\Models\Paper::STATUSES as $key => $label)
            @php($n = $key === '' ? $counts->except('archived')->sum() : ($counts[$key] ?? 0))
            <a href="{{ route('admin.papers.index', array_filter(['status' => $key, 'q' => request('q'), 'course' => request('course')])) }}"
               class="flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm font-medium whitespace-nowrap transition {{ (string) $current === (string) $key ? 'bg-brand text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100' }}"
               @if ((string) $current === (string) $key) aria-current="page" @endif>
                {{ $label }} <span class="num rounded-full px-1.5 text-xs {{ (string) $current === (string) $key ? 'bg-white/20' : 'bg-slate-100 text-slate-500' }}">{{ $n }}</span>
            </a>
        @endforeach
    </nav>

    @if (($counts['under_review'] ?? 0) && auth()->user()->can('papers.approve') && $current !== 'under_review')
        <a href="{{ route('admin.papers.index', ['status' => 'under_review']) }}" class="mb-4 flex items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 transition hover:bg-amber-100">
            <x-icon name="clipboard" class="size-5" /> {{ $counts['under_review'] }} paper(s) are waiting for your review. <x-icon name="arrow-right" class="ml-auto size-4" />
        </a>
    @endif

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
        <input type="hidden" name="status" value="{{ $current }}">
        <x-input name="q" label="Search" :value="request('q')" placeholder="Title or code" class="min-w-56 flex-1" />
        <x-select name="course" label="Course" :options="$courses" :value="request('course')" placeholder="All courses" class="min-w-56" />
        <button class="btn-secondary"><x-icon name="search" class="size-4" /> Search</button>
        @if (request('q') || request('course'))<a href="{{ route('admin.papers.index', array_filter(['status' => $current])) }}" class="btn-ghost">Clear</a>@endif
    </form>

    <div class="card overflow-hidden">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Paper</th><th>Course</th><th class="text-right">Questions</th><th class="text-right">Marks</th><th>Duration</th><th>Status</th><th>Last change</th></tr></thead>
                <tbody>
                @forelse ($papers as $p)
                    <tr>
                        <td>
                            <a href="{{ route('admin.papers.show', $p) }}" class="font-medium text-ink hover:text-brand">{{ $p->title }}</a>
                            <p class="text-xs text-slate-500"><span class="font-mono">{{ $p->code }}</span> · v{{ $p->version }}@if ($p->exams_count) · used in {{ $p->exams_count }} exam(s)@endif</p>
                        </td>
                        <td class="text-slate-600">{{ $p->course?->code ?? '—' }}</td>
                        <td class="num text-right">{{ $p->questions_count }}@if ($p->questions_per_candidate)<span class="text-xs text-slate-500"> (pick {{ $p->questions_per_candidate }})</span>@endif</td>
                        <td class="num text-right">
                            {{ \App\Support\Format::marks($p->total_marks) }}
                            @if ($p->questions_count && ! $p->questions_per_candidate && abs((float) $p->questions_sum_marks - (float) $p->total_marks) > 0.001)
                                <span class="block text-xs text-amber-700" title="Sum of question marks">questions: {{ \App\Support\Format::marks($p->questions_sum_marks) }}</span>
                            @endif
                        </td>
                        <td>{{ \App\Support\Format::duration($p->duration_minutes) }}</td>
                        <td><span class="{{ App\Models\Paper::STATUS_BADGES[$p->status] ?? 'badge-gray' }}">{{ App\Models\Paper::STATUSES[$p->status] ?? $p->status }}</span></td>
                        <td class="text-xs whitespace-nowrap text-slate-500">{{ \App\Support\Format::datetime($p->updated_at) }}@if ($p->updater)<br>{{ $p->updater->name }}@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7">
                        <x-empty title="{{ request('q') || request('course') || $current ? 'No papers match these filters' : 'No papers yet' }}" image="empty-paper">
                            @unless (request('q') || request('course') || $current)
                                Start by creating a paper. You will add its questions on the next page.
                                @can('create', App\Models\Paper::class)
                                    <x-slot:actions><a href="{{ route('admin.papers.create') }}" class="btn-primary"><x-icon name="plus" class="size-4" /> Create the first paper</a></x-slot:actions>
                                @endcan
                            @endunless
                        </x-empty>
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4">{{ $papers->links() }}</div>
</x-layouts.app>
