<x-layouts.app :title="$meta[0]">
    <a href="{{ route('reports.index') }}" class="mb-1 inline-flex items-center gap-1 text-sm text-slate-600 hover:text-ink"><x-icon name="arrow-left" class="size-4" /> Reports</a>
    <h1 class="page-title">{{ $meta[0] }}</h1>
    <p class="muted mb-6">{{ $meta[1] }}</p>
    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        @if (in_array('exam', $meta[2]))<x-select name="exam" label="Examination" :options="$exams" :value="$filters['exam'] ?? null" placeholder="Select…" class="lg:col-span-2" />@endif
        @if (in_array('from', $meta[2]))<x-input name="from" type="date" label="From" :value="$filters['from'] ?? null" />@endif
        @if (in_array('to', $meta[2]))<x-input name="to" type="date" label="To" :value="$filters['to'] ?? null" />@endif
        @if (in_array('course', $meta[2]))<x-select name="course" label="Course" :options="$courses" :value="$filters['course'] ?? null" placeholder="All" />@endif
        @if (in_array('group', $meta[2]))<x-select name="group" label="Group" :options="$groups" :value="$filters['group'] ?? null" placeholder="All" />@endif
        <div class="flex items-end"><button class="btn-primary w-full">Show</button></div>
    </form>
    @if (! $data)
        <div class="card"><x-empty title="Choose an examination" icon="chart" /></div>
    @else
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm text-slate-600">{{ number_format($data['count']) }} row(s){{ $data['count'] > count($rows) ? ' – showing the first '.count($rows).'; the Excel file contains all' : '' }}.@if (! empty($data['note'])) {{ $data['note'] }}@endif</p>
            <form method="POST" action="{{ route('reports.export', ['report' => $report] + $filters) }}">@csrf<button class="btn-secondary"><x-icon name="download" class="size-4" /> Export to Excel</button></form>
        </div>
        @if ($data['chart'])
            <div class="card card-body mb-4"><div data-chart="{{ json_encode($data['chart'] + ['height' => 260]) }}"></div></div>
            @vite('resources/js/charts.js')
        @endif
        <div class="card overflow-hidden">
            <table class="table text-sm">
                <thead><tr>@foreach ($data['columns'] as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($rows as $r)
                        <tr>@foreach ($r as $v)<td class="{{ is_numeric($v) ? 'num text-right' : '' }} max-w-80 truncate" title="{{ is_scalar($v) ? $v : '' }}">{{ is_float($v) ? \App\Support\Format::marks($v) : ($v ?? '—') }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="{{ count($data['columns']) }}"><x-empty title="No data for these filters" icon="chart" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.app>
