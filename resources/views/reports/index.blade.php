<x-layouts.app title="Reports">
    <h1 class="page-title mb-6">Reports</h1>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($reports as $key => [$title, $desc])
            <a href="{{ route('reports.show', $key) }}" class="card card-body block transition hover:border-brand/40 hover:shadow">
                <x-icon name="chart" class="size-6 text-brand" />
                <p class="mt-2 font-display font-semibold">{{ $title }}</p>
                <p class="text-sm text-slate-600">{{ $desc }}</p>
            </a>
        @endforeach
    </div>
    @php($recent = \App\Models\DataTransfer::where('user_id', auth()->id())->where('direction', 'export')->where('type', 'like', 'report:%')->latest()->take(10)->get())
    @if ($recent->isNotEmpty())
        <div class="card mt-6">
            <div class="card-header"><h2 class="font-display font-semibold">Your recent exports</h2></div>
            <ul class="divide-y divide-line text-sm">
                @foreach ($recent as $t)<li class="flex justify-between px-5 py-2.5"><span>{{ $t->original_name }} <span class="text-xs text-slate-500">· {{ $t->total_rows }} rows · @dt($t->created_at)</span></span><a href="{{ route('reports.download', $t) }}" class="text-brand hover:underline">Download</a></li>@endforeach
            </ul>
        </div>
    @endif
</x-layouts.app>
