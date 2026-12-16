{{-- Previous / next for the enclosing Alpine scope that has page, pages and go() (pager, evidenceReview). --}}
<nav x-show="pages > 1" x-cloak class="flex items-center justify-between gap-3 border-t border-line px-5 py-3 text-sm" aria-label="{{ $label ?? 'Pages' }}">
    <button type="button" class="btn-ghost btn-sm" @click="go(page - 1); $el.closest('[role=tabpanel]').scrollIntoView({ block: 'nearest' })" :disabled="page === 1"><x-icon name="arrow-left" class="size-4" /> Previous</button>
    <span class="text-slate-600" aria-live="polite">Page <span x-text="page"></span> of <span x-text="pages"></span></span>
    <button type="button" class="btn-ghost btn-sm" @click="go(page + 1); $el.closest('[role=tabpanel]').scrollIntoView({ block: 'nearest' })" :disabled="page === pages">Next <x-icon name="arrow-right" class="size-4" /></button>
</nav>
