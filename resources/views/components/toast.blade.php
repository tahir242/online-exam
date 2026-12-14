{{-- Global toast stack. Dispatch from Livewire with $this->dispatch('toast', message: '…', type: 'success')
     or from JS with window.dispatchEvent(new CustomEvent('toast', { detail: { message, type } })). --}}
<div x-data="{
        items: [],
        push(d) {
            const id = Date.now() + Math.random();
            this.items.push({ id, message: d.message ?? d[0]?.message ?? '', type: d.type ?? d[0]?.type ?? 'success' });
            setTimeout(() => this.items = this.items.filter(i => i.id !== id), 4000);
        },
     }"
     @toast.window="push($event.detail)"
     class="pointer-events-none fixed right-4 bottom-4 z-[70] flex w-full max-w-sm flex-col gap-2" aria-live="polite">
    <template x-for="item in items" :key="item.id">
        <div x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-y-2 opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
             x-transition:leave="transition ease-in duration-150" x-transition:leave-end="opacity-0"
             class="pointer-events-auto flex items-start gap-3 rounded-xl border bg-white px-4 py-3 text-sm shadow-overlay"
             :class="item.type === 'error' ? 'border-red-200' : 'border-line'">
            <span class="mt-0.5 grid size-5 shrink-0 place-items-center rounded-full text-white" :class="item.type === 'error' ? 'bg-red-600' : 'bg-emerald-600'">
                <svg x-show="item.type !== 'error'" class="size-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" /></svg>
                <span x-show="item.type === 'error'" class="text-xs font-bold">!</span>
            </span>
            <p class="flex-1 text-slate-700" x-text="item.message"></p>
        </div>
    </template>
</div>
