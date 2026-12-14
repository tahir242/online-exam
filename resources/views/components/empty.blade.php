@props(['title' => 'Nothing here yet', 'icon' => 'inbox', 'image' => null])
<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center px-6 py-12 text-center animate-pop']) }}>
    @if ($image)
        <img src="{{ asset('images/illustrations/'.$image.'.svg') }}" alt="" width="200" height="150" loading="lazy" class="mb-2 h-32 w-auto">
    @else
        <span class="grid size-14 place-items-center rounded-2xl bg-slate-100 text-slate-400"><x-icon :name="$icon" class="size-7" /></span>
    @endif
    <p class="mt-4 font-display font-semibold text-slate-800">{{ $title }}</p>
    @if (trim($slot))<div class="mt-1 max-w-md text-sm text-slate-500">{{ $slot }}</div>@endif
    @isset($actions)<div class="mt-5 flex flex-wrap justify-center gap-2">{{ $actions }}</div>@endisset
</div>
