@props(['title', 'subtitle' => null, 'back' => null, 'backLabel' => 'Back', 'eyebrow' => null])
<div {{ $attributes->merge(['class' => 'mb-6 flex flex-wrap items-end justify-between gap-4']) }}>
    <div class="min-w-0">
        @if ($back)
            <a href="{{ $back }}" class="mb-2 inline-flex items-center gap-1 text-sm font-medium text-slate-500 transition hover:text-ink">
                <x-icon name="arrow-left" class="size-4" /> {{ $backLabel }}
            </a>
        @endif
        @if ($eyebrow)<p class="eyebrow mb-1">{{ $eyebrow }}</p>@endif
        <h1 class="page-title">{{ $title }}</h1>
        @if ($subtitle)<p class="mt-1 text-sm text-slate-500">{{ $subtitle }}</p>@endif
        {{ $meta ?? '' }}
    </div>
    @if (isset($actions) && trim($actions))
        <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endif
</div>
