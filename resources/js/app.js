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

    /**
     * Identity-photo upload with an on-device face check (resources/js/vision.js).
     * <form x-data="photoCheck('/vendor/mediapipe')"> with <input x-ref="file" @change="check()">.
     * Advisory only: staff can always upload the original, and any failure of the check uploads it.
     */
    Alpine.data('photoCheck', (base) => ({
        busy: false,
        result: null,
        preview: null,
        // The form is the component root. `this.$el` would be the element whose event called the method (the
        // file input), and the prototype call still works if a field is ever named "submit".
        submitForm() { HTMLFormElement.prototype.submit.call(this.$root); },
        async check() {
            const file = this.$refs.file.files[0];
            if (!file) return;
            this.busy = true;
            try {
                const { checkPortrait } = await import('./vision.js');
                const result = await Promise.race([
                    checkPortrait(file, base),
                    new Promise((_, reject) => setTimeout(() => reject(new Error('timeout')), 20000)),
                ]);
                if (result.ok) return this.submitForm();
                this.result = result;
                this.preview = result.crop ? URL.createObjectURL(result.crop) : null;
            } catch (e) {
                console.warn('Photo check unavailable, uploading without it:', e);
                this.submitForm();
            } finally {
                this.busy = false;
            }
        },
        useCrop() {
            const data = new DataTransfer();
            data.items.add(new File([this.result.crop], 'photo.jpg', { type: 'image/jpeg' }));
            this.$refs.file.files = data.files;
            this.submitForm();
        },
        uploadAnyway() { this.submitForm(); },
        cancel() {
            if (this.preview) URL.revokeObjectURL(this.preview);
            this.result = this.preview = null;
            this.$refs.file.value = '';
        },
    }));

    /**
     * Review list of camera evidence photos on a candidate's monitoring page. Photos load only when opened
     * in the viewer; after a decision the page returns with ?review=1 and opens the next one to review.
     */
    Alpine.data('evidenceReview', (items, resume) => ({
        items,
        index: 0,
        current: null,
        confirming: false,
        init() {
            if (resume) this.$nextTick(() => this.openNext());
        },
        statusText(item) {
            return { pending: 'To review', confirmed: 'Confirmed', dismissed: 'Dismissed' }[item.review] ?? item.review;
        },
        open(i) {
            this.index = i;
            this.current = this.items[i];
            this.confirming = false;
        },
        openNext() {
            const i = this.items.findIndex((item) => item.review === 'pending' && item.url);
            if (i >= 0) this.open(i);
        },
        step(delta) {
            const i = this.index + delta;
            if (i >= 0 && i < this.items.length) this.open(i);
        },
        close() {
            this.current = null;
        },
        key(e) {
            if (!this.current || ['INPUT', 'SELECT', 'TEXTAREA'].includes(e.target.tagName)) return;
            if (e.key === 'Escape') this.close();
            if (e.key === 'ArrowLeft') this.step(-1);
            if (e.key === 'ArrowRight') this.step(1);
        },
    }));

    /**
     * Camera test on the examination instructions page (camera-monitored examinations only).
     * Asks for camera permission before the examination and shows whether one face is in view.
     * Frames are analysed on this device only; nothing is sent.
     */
    /**
     * Camera test on the instructions page. With `pose` (examinations with looking-away alerts) it also
     * shows whether the candidate is facing the screen, compared with the position of the first seconds.
     * The first time it sees exactly one face it dispatches `camera-ready`, which unlocks the start
     * button of examinations that require a working camera.
     */
    Alpine.data('cameraCheck', (base, pose = false) => ({
        running: false,
        starting: false,
        ready: false,
        message: '',
        stream: null,
        vision: null,
        timer: null,
        async toggle() {
            if (this.starting) return; // a second click while the camera opens would open a second stream
            if (this.running) return this.stop();
            this.starting = true;
            this.message = 'Starting camera…';
            try {
                this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' }, audio: false });
            } catch (e) {
                this.starting = false;
                this.message = e?.name === 'NotAllowedError'
                    ? 'Camera permission was refused. Allow the camera in your browser settings, or start without it.'
                    : 'No camera was found. You can still start the examination.';
                return;
            }
            this.starting = false;
            this.running = true;
            const video = this.$refs.video;
            video.srcObject = this.stream;
            await video.play();
            try {
                const { Vision, lookingAway, median } = await import('./vision.js');
                this.vision = new Vision(base);
                await this.vision.start({ pose });
                this.rule = { lookingAway, median };
            } catch (e) {
                console.warn(e);
                this.message = 'The camera works, but face checking is not supported in this browser.';
                return;
            }
            this.message = 'Checking…';
            const samples = [];
            let usual = null;
            this.timer = setInterval(async () => {
                if (video.readyState < 2) return;
                try {
                    const r = await this.vision.detect(video, { pose });
                    const n = r.faces.length;
                    if (n === 1 && !this.ready) {
                        this.ready = true;
                        this.$dispatch('camera-ready');
                    }
                    if (n !== 1) {
                        this.message = n === 0 ? 'Your face is not visible – check the light and camera position.' : 'More than one face is in view.';
                        return;
                    }
                    if (!pose || !r.pose) {
                        this.message = '✓ Your face is visible.';
                        return;
                    }
                    if (!usual) {
                        samples.push(r.pose);
                        this.message = '✓ Your face is visible. Look at the screen for a moment…';
                        if (samples.length >= 3) usual = { yaw: this.rule.median(samples.map((s) => s.yaw)), pitch: this.rule.median(samples.map((s) => s.pitch)) };
                        return;
                    }
                    const away = this.rule.lookingAway(r.pose, usual);
                    const angles = `(turn ${Math.round(r.pose.yaw - usual.yaw)}°, tilt ${Math.round(r.pose.pitch - usual.pitch)}°)`;
                    this.message = away
                        ? `You are looking away from the screen (${away === 'sideways' ? 'to the side' : away}) ${angles}. Kept up during the examination, this raises an alert.`
                        : `✓ Your face is visible and you are facing the screen ${angles}.`;
                } catch (_) {}
            }, 1000);
        },
        stop() {
            clearInterval(this.timer);
            this.stream?.getTracks().forEach((t) => t.stop());
            this.vision?.close();
            this.stream = this.vision = null;
            this.running = false;
            this.message = '';
        },
        destroy() { this.stop(); },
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
