@props(['label', 'value', 'icon' => null, 'href' => null, 'tone' => 'brand', 'hint' => null])
@php($tones = ['brand' => 'bg-brand-tint text-brand', 'green' => 'bg-emerald-50 text-emerald-700', 'amber' => 'bg-amber-50 text-amber-700', 'blue' => 'bg-sky-50 text-sky-700', 'gray' => 'bg-slate-100 text-slate-600', 'red' => 'bg-red-50 text-red-700'])
@php($inner = 'card card-body flex items-center gap-4'.($href ? ' transition hover:border-brand/40 hover:shadow' : ''))
@if ($href)<a href="{{ $href }}" class="{{ $inner }}">@else<div class="{{ $inner }}">@endif
    @if ($icon)<span class="grid size-11 shrink-0 place-items-center rounded-xl {{ $tones[$tone] ?? $tones['brand'] }}"><x-icon :name="$icon" class="size-5" /></span>@endif
    <div class="min-w-0">
        <p class="truncate text-xs font-medium tracking-wide text-slate-500 uppercase">{{ $label }}</p>
        <p class="num font-display text-2xl font-semibold text-ink">{{ $value }}</p>
        @if ($hint)<p class="text-xs text-slate-500">{{ $hint }}</p>@endif
    </div>
@if ($href)</a>@else</div>@endif
