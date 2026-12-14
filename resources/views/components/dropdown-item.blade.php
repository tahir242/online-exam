@props(['href' => null, 'icon' => null, 'danger' => false])
@php($classes = 'flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm transition '.($danger ? 'text-red-700 hover:bg-red-50' : 'text-slate-700 hover:bg-slate-100'))
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>@if($icon)<x-icon :name="$icon" class="size-4 opacity-70" />@endif{{ $slot }}</a>
@else
    <button type="{{ $attributes->get('type', 'submit') }}" {{ $attributes->merge(['class' => $classes]) }}>@if($icon)<x-icon :name="$icon" class="size-4 opacity-70" />@endif{{ $slot }}</button>
@endif
