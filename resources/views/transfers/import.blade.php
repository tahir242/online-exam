<x-layouts.app :title="'Import '.$importer->title()">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Import {{ mb_strtolower($importer->title()) }} from Excel</h1>
            <p class="muted">Upload a workbook, check the column mapping and validation results, then import.</p>
        </div>
        <a href="{{ route($route.'.template') }}" class="btn-secondary"><x-icon name="download" class="size-4" /> Download template</a>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <form method="POST" action="{{ route($route.'.upload') }}" enctype="multipart/form-data" class="card lg:col-span-2" x-data="{ busy: false }" @submit="busy = true">
            @csrf
            <div class="card-header"><h2 class="font-display font-semibold">1. Upload file</h2></div>
            <div class="card-body space-y-5">
                <x-field name="file" label="Workbook (.xlsx or .csv, up to 10 MB)" :required="true">
                    <input type="file" name="file" id="file" accept=".xlsx,.csv" required class="block w-full text-sm file:mr-4 file:rounded-lg file:border-0 file:bg-brand-tint file:px-4 file:py-2 file:font-semibold file:text-brand-dark">
                </x-field>
                @include($optionsView)
                <p class="help">Files with up to {{ $syncLimit }} rows are imported immediately; larger files are processed in the background (a queue worker must be running).</p>
            </div>
            <div class="flex justify-end border-t border-line px-5 py-4">
                <button class="btn-primary" :disabled="busy"><x-icon name="upload" class="size-4" /> <span x-text="busy ? 'Reading file…' : 'Upload and validate'">Upload and validate</span></button>
            </div>
        </form>

        <div class="card h-fit">
            <div class="card-header"><h2 class="font-display font-semibold">Columns</h2></div>
            <ul class="divide-y divide-line text-sm">
                @foreach ($importer->columns() as $key => $col)
                    <li class="px-5 py-2.5">
                        <span class="font-medium text-ink">{{ $col['label'] }}</span>
                        @if ($col['required'] ?? false)<span class="badge-red ml-1">required</span>@endif
                        @if (! empty($col['help']))<span class="block text-xs text-slate-500">{{ $col['help'] }}</span>@endif
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    @if ($recent->isNotEmpty())
        <div class="card mt-6 overflow-hidden">
            <div class="card-header"><h2 class="font-display font-semibold">Your recent imports</h2></div>
            <table class="table">
                <thead><tr><th>File</th><th>Uploaded</th><th>Status</th><th class="text-right">Rows</th><th></th></tr></thead>
                <tbody class="divide-y divide-line">
                @foreach ($recent as $t)
                    <tr>
                        <td class="font-medium">{{ $t->original_name }}</td>
                        <td>@dt($t->created_at)</td>
                        <td>@include('transfers.status', ['t' => $t])</td>
                        <td class="text-right">{{ $t->total_rows }}</td>
                        <td class="text-right"><a class="btn-ghost btn-sm" href="{{ route($route.'.preview', $t) }}">Open</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.app>
