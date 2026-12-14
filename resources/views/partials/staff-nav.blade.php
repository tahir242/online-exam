{{-- Grouped, collapsible staff navigation. Open/closed state is remembered per browser; the group
     containing the current page is always open. --}}
@php($groups = \App\Support\Navigation::for(auth()->user()))
<div x-data="{
        open: (() => { try { return JSON.parse(localStorage.getItem('nav.groups') || '{}') } catch (e) { return {} } })(),
        toggle(k) { this.open[k] = !this.isOpen(k); try { localStorage.setItem('nav.groups', JSON.stringify(this.open)) } catch (e) {} },
        isOpen(k) { return this.open[k] ?? true },
     }" class="space-y-1">
    @foreach ($groups as $group)
        @if (count($groups) > 1 && $group['key'] !== 'overview')
            <div class="pt-3">
                <button type="button" @click="toggle('{{ $group['key'] }}')" @if($group['active']) x-init="open['{{ $group['key'] }}'] = true" @endif
                        class="group flex w-full items-center justify-between rounded-md px-3 py-1.5 text-left"
                        :aria-expanded="isOpen('{{ $group['key'] }}')">
                    <span class="nav-section p-0">{{ $group['label'] }}</span>
                    <x-icon name="chevron-down" class="size-3.5 text-white/30 transition-transform duration-200 group-hover:text-white/60"
                            x-bind:class="isOpen('{{ $group['key'] }}') ? '' : '-rotate-90'" />
                </button>
                <div x-show="isOpen('{{ $group['key'] }}')" x-collapse.duration.200ms class="mt-0.5 space-y-0.5">
        @else
            <div class="space-y-0.5">
        @endif
                @foreach ($group['items'] as $item)
                    <x-nav-link :href="$item['href']" :active="$item['active']" :icon="$item['icon']">{{ $item['label'] }}</x-nav-link>
                @endforeach
        @if (count($groups) > 1 && $group['key'] !== 'overview')
                </div>
            </div>
        @else
            </div>
        @endif
    @endforeach
</div>
