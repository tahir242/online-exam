<x-layouts.app :title="'Monitoring – '.$exam->title">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('monitoring.index') }}" class="mb-1 inline-flex items-center gap-1 text-sm text-slate-600 hover:text-ink"><x-icon name="arrow-left" class="size-4" /> Monitoring</a>
            <h1 class="page-title">{{ $exam->title }}</h1>
            <p class="muted">{{ $exam->code }} · @dt($exam->starts_at) – {{ \App\Support\Format::moment($exam->ends_at, $exam->starts_at) }} · @include('admin.exams.state-badge'){{ $exam->centers->isNotEmpty() ? ' · '.$exam->centers->pluck('name')->join(', ') : '' }}</p>
        </div>
        @can('incidents.manage')
        <div x-data="{ open: false }" class="relative">
            <button type="button" class="btn-secondary" @click="open = !open"><x-icon name="flag" class="size-4" /> Report incident</button>
            <form method="POST" action="{{ route('monitoring.incident', $exam) }}" x-show="open" x-cloak @click.outside="open = false" class="card absolute right-0 z-20 mt-2 w-96 space-y-3 p-4 shadow-lg">
                @csrf
                <x-select name="category" label="Category" :options="['misconduct' => 'Misconduct', 'technical' => 'Technical problem', 'identity' => 'Identity', 'health' => 'Health', 'disturbance' => 'Disturbance', 'other' => 'Other']" :required="true" />
                <x-select name="severity" label="Severity" :options="['low' => 'Low', 'medium' => 'Medium', 'high' => 'High']" :required="true" />
                <x-textarea name="description" label="What happened" rows="3" :required="true" help="Mention the candidate's name or seat if it concerns one candidate; use the candidate's detail page to attach it to their attempt." />
                <button class="btn-primary w-full">Record incident</button>
            </form>
        </div>
        @endcan
    </div>
    <p class="mb-4 rounded-lg bg-slate-50 p-3 text-xs text-slate-600">Browser activity (tab switches, leaving the window or full screen) is reported by the candidate's browser. It indicates behaviour worth checking; it is not proof of misconduct, and a web page cannot prevent the use of other devices.</p>
    <livewire:monitor-exam :exam="$exam" />
</x-layouts.app>
