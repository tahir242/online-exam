@props(['href', 'active' => false, 'icon' => null])
<a href="{{ $href }}" @class([
    'group relative flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition duration-150',
    'bg-white/10 text-white shadow-sm' => $active,
    'text-white/65 hover:bg-white/[0.06] hover:text-white' => ! $active,
]) @if($active) aria-current="page" @endif>
    @if ($active)<span class="absolute inset-y-1.5 left-0 w-1 rounded-r-full bg-brand" aria-hidden="true"></span>@endif
    @if ($icon)<x-icon :name="$icon" class="size-[1.15rem] shrink-0 {{ $active ? 'text-white' : 'text-white/45 group-hover:text-white/80' }}" />@endif
    <span class="truncate">{{ $slot }}</span>
</a>
