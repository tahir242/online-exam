import './math.js';
// Alpine.js is provided by Livewire (window.Alpine). Shared helpers live here; heavy modules
// (rich-text editor, formula rendering, charts) are loaded on demand.

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    // Confirmation for consequential actions. Works on a <form> (on submit) or on a
    // button/link (on click): <button x-data x-confirm="Deactivate this account?">.
    Alpine.directive('confirm', (el, { expression }) => {
        const ask = (e) => {
            if (!window.confirm(expression)) {
                e.preventDefault();
                e.stopImmediatePropagation();
            }
        };
        el.addEventListener(el.tagName === 'FORM' ? 'submit' : 'click', ask);
    });

    /**
     * Rich-text field backed by TipTap (resources/js/editor.js).
     *  - Livewire:   <div wire:ignore x-data="richEditor({ model: $wire.entangle('body') })">
     *  - Plain form: <div x-data="richEditor({ input: 'instructions' })"> with a hidden <textarea x-ref="input">
     * The editor is created once (wire:ignore keeps Livewire from re-rendering it), keeps the bound
     * value in sync on every change, and follows server-side resets of the value.
     */
    // The editor instance lives outside Alpine's reactive proxy: wrapping a ProseMirror view in a
    // Proxy breaks it, which was the root of the earlier editor glitches.
    const editors = new WeakMap();
    Alpine.data('richEditor', (config = {}) => ({
        value: config.model !== undefined ? config.model : null,
        loading: true,
        failed: false,
        async init() {
            const textarea = this.$refs.input;
            if (config.model === undefined && textarea) {
                this.value = textarea.value;
            }
            let editor;
            try {
                const { createEditor } = await import('./editor.js');
                editor = await createEditor(this.$refs.area, {
                    toolbar: config.toolbar ?? 'full',
                    placeholder: config.placeholder ?? '',
                    uploadUrl: config.uploadUrl ?? null,
                });
            } catch (e) {
                console.error(e);
                this.failed = true;
                this.loading = false;
                return;
            }
            editors.set(this.$el, editor);
            editor.setData(this.value ?? '');
            editor.onChange((html) => {
                this.value = html;
                if (textarea) textarea.value = html;
            });
            this.$watch('value', (v) => {
                if ((v ?? '') !== editor.getData()) editor.setData(v ?? '');
            });
            this.loading = false;
        },
        focusEditor() { editors.get(this.$el)?.focus(); },
        destroy() {
            editors.get(this.$el)?.destroy();
            editors.delete(this.$el);
        },
    }));
});

/** Label each table cell with its column header, for the stacked mobile layout (see .table in app.css). */
window.labelTables = (root = document) => {
    root.querySelectorAll('table.table').forEach((table) => {
        const heads = [...table.querySelectorAll('thead th')].map((th) => th.textContent.trim());
        if (!heads.length) return;
        table.querySelectorAll('tbody tr').forEach((tr) => {
            let col = 0;
            [...tr.children].forEach((td) => {
                if (!td.hasAttribute('data-label')) td.setAttribute('data-label', heads[col] ?? '');
                col += td.colSpan || 1;
            });
        });
    });
};
document.addEventListener('DOMContentLoaded', () => window.labelTables());
document.addEventListener('livewire:init', () => {
    window.Livewire.hook('morphed', ({ el }) => window.labelTables(el.ownerDocument ?? document));
    window.Livewire.hook('morphed', ({ el }) => window.renderMath(el));
});
