@props(['align' => 'right', 'width' => 'w-56'])
<div x-data="{ open: false }" class="relative inline-block text-left" @keydown.escape="open = false" @click.outside="open = false">
    <div @click="open = !open">{{ $trigger }}</div>
    <div x-show="open" x-cloak
         x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 -translate-y-1 scale-95" x-transition:enter-end="opacity-100 translate-y-0 scale-100"
         x-transition:leave="transition ease-in duration-100" x-transition:leave-end="opacity-0 scale-95"
         class="absolute z-40 mt-2 {{ $width }} {{ $align === 'left' ? 'left-0 origin-top-left' : 'right-0 origin-top-right' }} rounded-xl border border-line bg-white p-1 shadow-raised"
         @click="open = false">
        {{ $slot }}
    </div>
</div>
