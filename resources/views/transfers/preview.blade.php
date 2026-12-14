@php($s = $transfer->summary ?? [])
@php($counts = $s['counts'] ?? [])
@php($columns = $importer->columns())
<x-layouts.app :title="'Import '.$importer->title()">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route($route) }}{{ ($transfer->options['exam_id'] ?? null) ? '?exam='.$transfer->options['exam_id'] : '' }}" class="mb-1 inline-flex items-center gap-1 text-sm text-slate-600 hover:text-ink"><x-icon name="arrow-left" class="size-4" /> New import</a>
            <h1 class="page-title">{{ $transfer->original_name }}</h1>
            <p class="muted">Uploaded @dt($transfer->created_at) · @include('transfers.status', ['t' => $transfer])</p>
        </div>
    </div>

    @if ($transfer->status === 'processing')
        <div class="card card-body mb-6 flex items-center gap-3" x-data x-init="setTimeout(() => location.reload(), 4000)">
            <x-icon name="refresh" class="size-5 animate-spin text-brand" />
            <p>Processing… {{ $transfer->processed_rows }} of {{ $transfer->total_rows }} rows done. This page refreshes automatically.</p>
        </div>
    @endif

    @if ($transfer->error)
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $transfer->error }}</div>
    @endif

    @if ($transfer->status === 'completed')
        @php($r = $s['result'] ?? [])
        <div class="mb-6 grid gap-4 sm:grid-cols-4">
            <x-stat label="Created" :value="$r['create'] ?? 0" icon="plus" tone="green" />
            <x-stat label="Updated" :value="$r['update'] ?? 0" icon="pencil" tone="blue" />
            <x-stat label="Skipped (already existed)" :value="$r['skip'] ?? 0" icon="copy" tone="gray" />
            <x-stat label="Failed" :value="$r['failed'] ?? 0" icon="warning" tone="red" />
        </div>
        @if ($transfer->result_path)
            <a href="{{ route('transfers.download', $transfer) }}" class="btn-secondary mb-6"><x-icon name="download" class="size-4" /> Download failed rows with reasons</a>
        @endif
    @elseif ($transfer->status === 'previewed')
        <div class="mb-6 grid gap-4 sm:grid-cols-4">
            <x-stat label="Rows in file" :value="$transfer->total_rows" icon="list" />
            <x-stat label="Will be created" :value="$counts['create'] ?? 0" icon="plus" tone="green" />
            <x-stat label="Will be updated / skipped" :value="($counts['update'] ?? 0).' / '.($counts['skip'] ?? 0)" icon="copy" tone="blue" />
            <x-stat label="Rows with errors" :value="$counts['invalid'] ?? 0" icon="warning" :tone="($counts['invalid'] ?? 0) ? 'red' : 'gray'" />
        </div>
    @endif

    @if ($transfer->status === 'previewed')
        <form method="POST" action="{{ route($route.'.process', $transfer) }}" class="card mb-6" x-data="{ busy: false }" @submit="busy = true">
            @csrf
            <div class="card-header"><h2 class="font-display font-semibold">2. Column mapping</h2><span class="text-xs text-slate-500">Match each field to a column of your file</span></div>
            <div class="card-body grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($columns as $key => $col)
                    <x-select :name="'mapping['.$key.']'" :label="$col['label']" :required="$col['required'] ?? false" placeholder="— not imported —"
                        :options="collect($s['headers'] ?? [])->mapWithKeys(fn ($h) => [$h => $h])->all()" :value="$s['mapping'][$key] ?? ''" />
                @endforeach
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-line px-5 py-4">
                <button name="action" value="remap" class="btn-secondary" :disabled="busy"><x-icon name="refresh" class="size-4" /> Apply mapping and re-validate</button>
                @if (! $transfer->error)
                    <button name="action" value="import" class="btn-primary" :disabled="busy"
                        x-confirm="Import {{ ($counts['create'] ?? 0) + ($counts['update'] ?? 0) }} row(s)? Rows with errors will be skipped and offered as a download.">
                        <x-icon name="check" class="size-4" /> Import valid rows
                    </button>
                @endif
            </div>
        </form>
    @endif

    @if (! empty($s['preview']))
        <div class="card overflow-hidden">
            <div class="card-header"><h2 class="font-display font-semibold">Preview</h2><span class="text-xs text-slate-500">First {{ count($s['preview']) }} rows</span></div>
            <table class="table text-xs">
                <thead><tr><th>Row</th><th>Result</th>@foreach ($s['mapping'] ?? [] as $field => $h)<th>{{ $columns[$field]['label'] ?? $field }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-line">
                @foreach ($s['preview'] as $row)
                    <tr @class(['bg-red-50/60' => $row['errors']])>
                        <td>{{ $row['line'] }}</td>
                        <td class="min-w-48">
                            @if ($row['errors'])
                                <ul class="list-disc pl-4 text-red-800">@foreach ($row['errors'] as $err)<li>{{ $err }}</li>@endforeach</ul>
                            @else
                                <span class="{{ ['create' => 'badge-green', 'update' => 'badge-blue', 'skip' => 'badge-gray'][$row['action']] ?? 'badge-gray' }}">{{ ['create' => 'Create', 'update' => 'Update', 'skip' => 'Skip – exists'][$row['action']] ?? $row['action'] }}</span>
                            @endif
                        </td>
                        @foreach ($s['mapping'] ?? [] as $field => $h)
                            <td class="max-w-64 truncate" title="{{ $field === 'password' ? '' : ($row['values'][$field] ?? '') }}">{{ $field === 'password' && ($row['values'][$field] ?? '') !== '' ? '••••••' : ($row['values'][$field] ?? '') }}</td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @if (count($s['errors'] ?? []) > count(array_filter($s['preview'] ?? [], fn ($r) => $r['errors'])))
        <div class="card mt-6">
            <div class="card-header"><h2 class="font-display font-semibold">All rows with errors</h2></div>
            <ul class="divide-y divide-line text-sm">
                @foreach ($s['errors'] as $err)
                    <li class="px-5 py-2"><span class="font-semibold">Row {{ $err['line'] }}:</span> {{ implode(' ', $err['errors']) }}</li>
                @endforeach
            </ul>
        </div>
    @endif
</x-layouts.app>
