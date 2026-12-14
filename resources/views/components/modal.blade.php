{{-- Accessible modal dialog. Open with: <button @click="$dispatch('open-modal', 'name')">.
     Close with Escape, the close button, the backdrop or $dispatch('close-modal', 'name'). --}}
@props(['name', 'title' => null, 'maxWidth' => 'lg'])
@php($width = ['sm' => 'sm:max-w-sm', 'md' => 'sm:max-w-md', 'lg' => 'sm:max-w-lg', 'xl' => 'sm:max-w-xl', '2xl' => 'sm:max-w-2xl', '3xl' => 'sm:max-w-3xl'][$maxWidth] ?? 'sm:max-w-lg')
<div x-data="{ show: @js((bool) $attributes->get('open', false)) }"
     x-on:open-modal.window="if ($event.detail === @js($name)) { show = true; $nextTick(() => ($refs.panel?.querySelector('input:not([type=hidden]),select,textarea,[contenteditable=true]') ?? $refs.panel?.querySelector('button'))?.focus({ preventScroll: true })) }"
     x-on:close-modal.window="if ($event.detail === @js($name)) show = false"
     x-on:keydown.escape.window="show = false"
     x-show="show" x-cloak class="fixed inset-0 z-[60] overflow-y-auto" role="dialog" aria-modal="true" @if($title) aria-label="{{ $title }}" @endif>
    <div x-show="show" x-transition.opacity.duration.200ms class="fixed inset-0 bg-slate-900/50 backdrop-blur-[2px]" @click="show = false"></div>
    <div class="flex min-h-full items-end justify-center p-4 sm:items-center">
        <div x-show="show" x-ref="panel" x-trap.noscroll="show"
             x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-y-4 opacity-0 sm:translate-y-0 sm:scale-95" x-transition:enter-end="translate-y-0 opacity-100 sm:scale-100"
             x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100 sm:scale-100" x-transition:leave-end="opacity-0 sm:scale-95"
             class="relative w-full {{ $width }} rounded-2xl bg-white shadow-overlay">
            @if ($title)
                <div class="flex items-center justify-between gap-3 border-b border-line px-6 py-4">
                    <h2 class="font-display text-base font-semibold text-ink">{{ $title }}</h2>
                    <button type="button" class="btn-icon -mr-2" @click="show = false" aria-label="Close"><x-icon name="x" class="size-5" /></button>
                </div>
            @endif
            <div class="px-6 py-5">{{ $slot }}</div>
        </div>
    </div>
</div>
