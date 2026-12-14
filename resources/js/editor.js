/**
 * Rich-text editor for papers and questions, built on TipTap (MIT, ProseMirror).
 * Loaded on demand by the richEditor Alpine component (resources/js/app.js).
 *
 * Output is plain semantic HTML (p, strong, em, u, s, sub, sup, code, lists, blockquote, links,
 * tables, images, h2/h3, hr). The server cleans it again with App\Support\RichText before saving.
 * Formulae are LaTeX text between \( … \) or \[ … \] and are rendered with KaTeX when shown.
 *
 * createEditor(element, { toolbar: 'full'|'compact'|'answer', placeholder, uploadUrl, spellcheck }) returns
 * ('answer' is the candidate's written-answer box: basic formatting, lists, formulae; no links, images or tables)
 * { getData(), setData(html), onChange(fn), focus(), destroy() }.
 */
import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import { TableKit } from '@tiptap/extension-table';
import Subscript from '@tiptap/extension-subscript';
import Superscript from '@tiptap/extension-superscript';
import { Placeholder } from '@tiptap/extensions';

const SYMBOLS = ['±', '×', '÷', '≤', '≥', '≠', '≈', '∞', '√', '∑', '∆', 'π', 'α', 'β', 'γ', 'δ', 'θ', 'λ', 'µ', 'σ', 'Ω',
    '°', '‰', '½', '¼', '¾', '²', '³', '→', '←', '↑', '↓', '↔', '⇌', '•', '…', '–', '—', '©', '™'];

// 16×16 stroke icons (Lucide-style paths, ISC).
const I = {
    bold: '<path d="M6 12h9a4 4 0 0 1 0 8H6V4h8a4 4 0 0 1 0 8"/>',
    italic: '<line x1="19" x2="10" y1="4" y2="4"/><line x1="14" x2="5" y1="20" y2="20"/><line x1="15" x2="9" y1="4" y2="20"/>',
    underline: '<path d="M6 4v6a6 6 0 0 0 12 0V4"/><line x1="4" x2="20" y1="20" y2="20"/>',
    strike: '<path d="M16 4H9a3 3 0 0 0-2.83 4"/><path d="M14 12a4 4 0 0 1 0 8H6"/><line x1="4" x2="20" y1="12" y2="12"/>',
    sub: '<path d="m4 5 8 8"/><path d="m12 5-8 8"/><path d="M20 19h-4c0-1.5.44-2 1.5-2.5S20 15.33 20 14c0-.47-.17-.93-.48-1.29a2.11 2.11 0 0 0-2.62-.44c-.42.24-.74.62-.9 1.07"/>',
    sup: '<path d="m4 19 8-8"/><path d="m12 19-8-8"/><path d="M20 12h-4c0-1.5.442-2 1.5-2.5S20 8.334 20 7.002c0-.472-.17-.93-.484-1.29a2.105 2.105 0 0 0-2.617-.436c-.42.239-.738.614-.899 1.06"/>',
    code: '<polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/>',
    ul: '<line x1="8" x2="21" y1="6" y2="6"/><line x1="8" x2="21" y1="12" y2="12"/><line x1="8" x2="21" y1="18" y2="18"/><line x1="3" x2="3.01" y1="6" y2="6"/><line x1="3" x2="3.01" y1="12" y2="12"/><line x1="3" x2="3.01" y1="18" y2="18"/>',
    ol: '<line x1="10" x2="21" y1="6" y2="6"/><line x1="10" x2="21" y1="12" y2="12"/><line x1="10" x2="21" y1="18" y2="18"/><path d="M4 6h1v4"/><path d="M4 10h2"/><path d="M6 18H4c0-1 2-2 2-3s-1-1.5-2-1"/>',
    quote: '<path d="M3 21c3 0 7-1 7-8V5c0-1.25-.756-2.017-2-2H4c-1.25 0-2 .75-2 1.972V11c0 1.25.75 2 2 2 1 0 1 0 1 1v1c0 1-1 2-2 2s-1 .008-1 1.031V20c0 1 0 1 1 1z"/><path d="M15 21c3 0 7-1 7-8V5c0-1.25-.757-2.017-2-2h-4c-1.25 0-2 .75-2 1.972V11c0 1.25.75 2 2 2h.75c0 2.25.25 4-2.75 4v3c0 1 0 1 1 1z"/>',
    link: '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
    image: '<rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/>',
    table: '<rect width="18" height="18" x="3" y="3" rx="2"/><path d="M3 9h18"/><path d="M3 15h18"/><path d="M12 3v18"/>',
    hr: '<line x1="3" x2="21" y1="12" y2="12"/>',
    sigma: '<path d="M18 7V4H6l6 8-6 8h12v-3"/>',
    omega: '<path d="M3 20h4.5a.5.5 0 0 0 .5-.5v-.282a.52.52 0 0 0-.247-.437 8 8 0 1 1 8.494-.001.52.52 0 0 0-.247.438v.282a.5.5 0 0 0 .5.5H21"/>',
    undo: '<path d="M3 7v6h6"/><path d="M21 17a9 9 0 0 0-9-9 9 9 0 0 0-6 2.3L3 13"/>',
    redo: '<path d="M21 7v6h-6"/><path d="M3 17a9 9 0 0 1 9-9 9 9 0 0 1 6 2.3l3 2.7"/>',
    clear: '<path d="M4 7V4h16v3"/><path d="M5 20h6"/><path d="M13 4 8 20"/><path d="m15 15 5 5"/><path d="m20 15-5 5"/>',
};
const icon = (name) => `<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${I[name]}</svg>`;

async function upload(file, url) {
    const body = new FormData();
    body.append('upload', file);
    const r = await fetch(url, {
        method: 'POST', body, credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
    });
    const data = await r.json().catch(() => ({}));
    if (!r.ok || !data.url) throw new Error(data.error?.message || data.message || 'The image could not be uploaded.');
    return data.url;
}

export async function createEditor(element, { toolbar = 'full', placeholder = '', uploadUrl = null, spellcheck = true } = {}) {
    const answer = toolbar === 'answer';
    const compact = toolbar === 'compact' || answer;
    if (answer) uploadUrl = null;
    const wrapper = document.createElement('div');
    const bar = document.createElement('div');
    bar.className = 'rte-toolbar';
    bar.setAttribute('role', 'toolbar');
    bar.setAttribute('aria-label', 'Formatting');
    const content = document.createElement('div');
    content.className = 'rte-body';
    const status = document.createElement('p');
    status.className = 'rte-status';
    status.setAttribute('role', 'status');
    wrapper.append(bar, content, status);
    element.replaceChildren(wrapper);

    const notify = (msg) => { status.textContent = msg; setTimeout(() => { if (status.textContent === msg) status.textContent = ''; }, 5000); };
    const insertImages = async (editor, files, pos = null) => {
        for (const file of files) {
            if (!file.type.startsWith('image/')) continue;
            notify('Uploading image…');
            try {
                const src = await upload(file, uploadUrl);
                const chain = editor.chain().focus();
                (pos !== null ? chain.insertContentAt(pos, { type: 'image', attrs: { src, alt: '' } }) : chain.setImage({ src, alt: '' })).run();
                notify('Image added.');
            } catch (e) { notify(e.message); }
        }
    };

    const editor = new Editor({
        element: content,
        extensions: [
            StarterKit.configure({
                heading: compact ? false : { levels: [2, 3] },
                codeBlock: false,
                link: { openOnClick: false, autolink: true, defaultProtocol: 'https', HTMLAttributes: { rel: 'noopener noreferrer', target: null } },
            }),
            Subscript, Superscript,
            Image.configure({ inline: false, allowBase64: false }),
            TableKit.configure({ table: { resizable: false } }),
            Placeholder.configure({ placeholder }),
        ],
        editorProps: {
            attributes: { class: 'prose-exam rte-content', spellcheck: spellcheck ? 'true' : 'false', autocorrect: 'off', dir: 'auto' },
            handlePaste: (view, event) => {
                const files = [...(event.clipboardData?.files ?? [])].filter((f) => f.type.startsWith('image/'));
                if (!files.length) return false;
                if (uploadUrl) insertImages(editor, files); else notify('Images cannot be added here.');
                return true;
            },
            handleDrop: (view, event) => {
                const files = [...(event.dataTransfer?.files ?? [])].filter((f) => f.type.startsWith('image/'));
                if (!files.length) return false;
                if (uploadUrl) insertImages(editor, files, view.posAtCoords({ left: event.clientX, top: event.clientY })?.pos ?? null);
                else notify('Images cannot be added here.');
                return true;
            },
        },
    });

    // ------------------------------------------------------------------ toolbar
    const buttons = [];
    const add = (spec) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'rte-btn';
        b.title = spec.title;
        b.setAttribute('aria-label', spec.title);
        b.innerHTML = spec.icon ? icon(spec.icon) : spec.text;
        b.addEventListener('mousedown', (e) => e.preventDefault()); // keep the selection in the editor
        b.addEventListener('click', () => spec.run(b));
        bar.appendChild(b);
        buttons.push({ b, spec });
        return b;
    };
    const sep = () => bar.appendChild(Object.assign(document.createElement('span'), { className: 'rte-sep' }));
    const cmd = (fn) => () => fn(editor.chain().focus()).run();

    if (!compact) {
        const select = document.createElement('select');
        select.className = 'rte-select';
        select.setAttribute('aria-label', 'Text style');
        select.innerHTML = '<option value="p">Paragraph</option><option value="2">Heading</option><option value="3">Sub-heading</option>';
        select.addEventListener('change', () => {
            const v = select.value;
            (v === 'p' ? editor.chain().focus().setParagraph() : editor.chain().focus().setHeading({ level: +v })).run();
        });
        bar.appendChild(select);
        buttons.push({ b: select, spec: { sync: () => { select.value = editor.isActive('heading', { level: 2 }) ? '2' : (editor.isActive('heading', { level: 3 }) ? '3' : 'p'); } } });
        sep();
    }
    add({ title: 'Bold (Ctrl+B)', icon: 'bold', active: 'bold', run: cmd((c) => c.toggleBold()) });
    add({ title: 'Italic (Ctrl+I)', icon: 'italic', active: 'italic', run: cmd((c) => c.toggleItalic()) });
    add({ title: 'Underline (Ctrl+U)', icon: 'underline', active: 'underline', run: cmd((c) => c.toggleUnderline()) });
    if (!compact) add({ title: 'Strikethrough', icon: 'strike', active: 'strike', run: cmd((c) => c.toggleStrike()) });
    add({ title: 'Subscript', icon: 'sub', active: 'subscript', run: cmd((c) => c.toggleSubscript()) });
    add({ title: 'Superscript', icon: 'sup', active: 'superscript', run: cmd((c) => c.toggleSuperscript()) });
    if (!compact) add({ title: 'Inline code', icon: 'code', active: 'code', run: cmd((c) => c.toggleCode()) });
    sep();
    if (!compact || answer) {
        add({ title: 'Bulleted list', icon: 'ul', active: 'bulletList', run: cmd((c) => c.toggleBulletList()) });
        add({ title: 'Numbered list', icon: 'ol', active: 'orderedList', run: cmd((c) => c.toggleOrderedList()) });
        if (!answer) add({ title: 'Quotation', icon: 'quote', active: 'blockquote', run: cmd((c) => c.toggleBlockquote()) });
        sep();
    }
    if (!answer) add({
        title: 'Link', icon: 'link', active: 'link',
        run: () => {
            const prev = editor.getAttributes('link').href ?? '';
            const url = window.prompt('Link address (leave empty to remove the link)', prev);
            if (url === null) return;
            if (url.trim() === '') { editor.chain().focus().extendMarkRange('link').unsetLink().run(); return; }
            if (!/^(https?:|mailto:)/i.test(url.trim())) { notify('Only http, https and mailto links are allowed.'); return; }
            editor.chain().focus().extendMarkRange('link').setLink({ href: url.trim() }).run();
        },
    });
    if (uploadUrl) {
        const file = Object.assign(document.createElement('input'), { type: 'file', accept: 'image/png,image/jpeg,image/gif,image/webp', multiple: true, hidden: true });
        file.addEventListener('change', () => { insertImages(editor, [...file.files]); file.value = ''; });
        wrapper.appendChild(file);
        add({ title: 'Insert image (or paste / drop one)', icon: 'image', run: () => file.click() });
    }
    if (!compact) {
        add({ title: 'Insert table', icon: 'table', run: cmd((c) => c.insertTable({ rows: 3, cols: 3, withHeaderRow: true })) });
        add({ title: 'Horizontal line', icon: 'hr', run: cmd((c) => c.setHorizontalRule()) });
    }
    add({
        title: 'Insert formula (LaTeX)', icon: 'sigma',
        run: () => {
            const { from, to } = editor.state.selection;
            const selected = editor.state.doc.textBetween(from, to);
            const tex = window.prompt('Formula in LaTeX, for example \\frac{a}{b} or x^2 + y^2', selected);
            if (tex === null || tex.trim() === '') return;
            editor.chain().focus().insertContent(`\\(${tex.trim()}\\)`).run();
        },
    });

    // Special characters menu
    const symWrap = document.createElement('span');
    symWrap.className = 'rte-menu-wrap';
    const symBtn = add({ title: 'Special characters', icon: 'omega', run: () => { menu.hidden = !menu.hidden; } });
    symWrap.appendChild(symBtn);
    const menu = document.createElement('div');
    menu.className = 'rte-menu';
    menu.hidden = true;
    SYMBOLS.forEach((s) => {
        const b = Object.assign(document.createElement('button'), { type: 'button', textContent: s, className: 'rte-sym', title: s });
        b.addEventListener('mousedown', (e) => e.preventDefault());
        b.addEventListener('click', () => { editor.chain().focus().insertContent(s).run(); menu.hidden = true; });
        menu.appendChild(b);
    });
    symWrap.appendChild(menu);
    bar.appendChild(symWrap);
    document.addEventListener('click', (e) => { if (!symWrap.contains(e.target)) menu.hidden = true; });

    if (answer) {
        sep();
        add({ title: 'Undo (Ctrl+Z)', icon: 'undo', run: cmd((c) => c.undo()), enabled: () => editor.can().undo() });
        add({ title: 'Redo (Ctrl+Y)', icon: 'redo', run: cmd((c) => c.redo()), enabled: () => editor.can().redo() });
    }
    if (!compact) {
        sep();
        add({ title: 'Clear formatting', icon: 'clear', run: cmd((c) => c.unsetAllMarks().clearNodes()) });
        add({ title: 'Undo (Ctrl+Z)', icon: 'undo', run: cmd((c) => c.undo()), enabled: () => editor.can().undo() });
        add({ title: 'Redo (Ctrl+Y)', icon: 'redo', run: cmd((c) => c.redo()), enabled: () => editor.can().redo() });
    }

    // Table tools appear only while the cursor is inside a table.
    const tableBar = document.createElement('div');
    tableBar.className = 'rte-tablebar';
    tableBar.hidden = true;
    [['+ Row', (c) => c.addRowAfter()], ['+ Column', (c) => c.addColumnAfter()], ['− Row', (c) => c.deleteRow()],
        ['− Column', (c) => c.deleteColumn()], ['Header row', (c) => c.toggleHeaderRow()], ['Delete table', (c) => c.deleteTable()]]
        .forEach(([label, fn]) => {
            const b = Object.assign(document.createElement('button'), { type: 'button', textContent: label, className: 'rte-chip' });
            b.addEventListener('mousedown', (e) => e.preventDefault());
            b.addEventListener('click', () => fn(editor.chain().focus()).run());
            tableBar.appendChild(b);
        });
    wrapper.insertBefore(tableBar, content);

    const sync = () => {
        buttons.forEach(({ b, spec }) => {
            if (spec.sync) return spec.sync();
            if (spec.active) { const on = editor.isActive(spec.active); b.classList.toggle('is-active', on); b.setAttribute('aria-pressed', on); }
            if (spec.enabled) b.disabled = !spec.enabled();
        });
        tableBar.hidden = !editor.isActive('table');
    };
    editor.on('transaction', sync);
    sync();

    const listeners = [];
    editor.on('update', () => { const html = api.getData(); listeners.forEach((fn) => fn(html)); });

    const api = {
        getData: () => (editor.isEmpty ? '' : editor.getHTML()),
        setData: (html) => editor.commands.setContent(html || '', { emitUpdate: false }),
        onChange: (fn) => listeners.push(fn),
        focus: () => editor.commands.focus(),
        destroy: () => editor.destroy(),
    };

    return api;
}
