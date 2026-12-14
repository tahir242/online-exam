@foreach (['success' => 'border-emerald-200 bg-emerald-50 text-emerald-900', 'error' => 'border-red-200 bg-red-50 text-red-900', 'warning' => 'border-amber-200 bg-amber-50 text-amber-900', 'info' => 'border-sky-200 bg-sky-50 text-sky-900'] as $type => $classes)
    @if (session($type))
        <div x-data="{ show: true }" x-show="show" role="{{ $type === 'error' ? 'alert' : 'status' }}"
             class="mb-4 flex items-start justify-between gap-3 rounded-lg border px-4 py-3 text-sm {{ $classes }}">
            <div>{{ session($type) }}</div>
            <button type="button" class="opacity-60 hover:opacity-100" @click="show = false" aria-label="Dismiss">&times;</button>
        </div>
    @endif
@endforeach
@if ($errors->any() && ! ($hideErrorSummary ?? false))
    <div role="alert" class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
        <p class="font-semibold">Please correct the highlighted fields.</p>
        @if ($errors->count() <= 5)
            <ul class="mt-1 list-disc pl-5">
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        @endif
    </div>
@endif
