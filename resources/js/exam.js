import './math.js';

/**
 * Student examination client.
 *
 * The server is the source of truth: it owns the deadline, validates every answer and decides
 * when the attempt ends. This script only renders, queues answer saves with retries, keeps the
 * countdown in sync with server time and reports browser activity events.
 * localStorage holds an unsent-answer backup only; it is never treated as the record.
 */
// The written-answer editor (TipTap) lives outside Alpine's reactive state; one instance follows
// whichever short or long question is open.
let answerEditor = null;
let answerFor = null;

document.addEventListener('alpine:init', () => {
    window.Alpine.data('examApp', (config) => ({
        questions: [],
        index: 0,
        remaining: 0,
        deadlineMs: 0,
        clockOffset: 0,
        status: 'in_progress',
        saveState: 'saved', // saved | saving | retrying | error
        lastSavedAt: null,
        online: navigator.onLine,
        pending: {},       // attemptQuestionId -> payload awaiting server confirmation
        inflight: {},
        retryDelay: 1000,
        showSubmit: false,
        showHelp: false,
        helpTab: 'instructions',
        submitting: false,
        warning: null,
        notice: null,
        fullscreenNeeded: false,
        paletteOpen: false,
        answerFallback: false,
        answerLoading: true,
        panelOpen: true,
        allowed: 0,
        textTimers: {},
        lastViolationAt: 0,
        conflicts: {},       // attemptQuestionId -> refused saves in a row (another window wrote first)
        multiWindow: false,  // this attempt is open in another tab, window or device
        channel: null,
        tabId: null,
        camera: null,        // null (not used) | starting | ok | no_face | multiple_faces | looking_away | off
        cameraMonitor: null,
        /** The examination requires the camera and it is off: the screen is covered until it is back. */
        get cameraBlocked() {
            return Boolean(config.camera?.required) && this.camera === 'off';
        },

        init() {
            const data = JSON.parse(document.getElementById('exam-payload').textContent);
            this.questions = data.questions;
            this.applyClock(data);
            this.restoreBackup();
            const saved = parseInt(sessionStorage.getItem(this.key('idx')) ?? '0', 10);
            this.index = Number.isFinite(saved) && saved < this.questions.length ? saved : 0;

            setInterval(() => this.tick(), 1000);
            setInterval(() => this.heartbeat(), config.heartbeat * 1000);
            window.addEventListener('online', () => { this.online = true; this.event('reconnected'); this.flush(); });
            window.addEventListener('offline', () => { this.online = false; this.saveState = 'error'; });
            window.addEventListener('beforeunload', (e) => {
                this.commitTyping();
                if (Object.keys(this.pending).length && this.status === 'in_progress') { e.preventDefault(); e.returnValue = ''; }
            });
            this.watchActivity();
            this.watchOtherTabs();
            this.$watch('index', (v) => sessionStorage.setItem(this.key('idx'), v));
            if (config.requireFullscreen && !document.fullscreenElement) this.fullscreenNeeded = true;
            if (config.camera) this.startCamera();
        },

        /** Optional on-device camera monitoring (resources/js/exam-camera.js). Reports events, never images. */
        async startCamera() {
            if (this.camera === 'starting' || ['ok', 'no_face', 'multiple_faces', 'looking_away'].includes(this.camera)) return; // already running
            this.cameraMonitor?.stop();
            this.camera = 'starting';
            try {
                const { startCameraMonitor } = await import('./exam-camera.js');
                this.cameraMonitor = await startCameraMonitor({
                    base: config.camera.base,
                    objects: config.camera.objects,
                    lookingAway: config.camera.lookingAway,
                    evidence: config.camera.evidence,
                    report: (type, meta, photo) => this.cameraEvent(type, meta, photo),
                    onState: (state) => { this.camera = state; },
                });
            } catch (e) {
                console.warn('Camera monitoring unavailable:', e);
                this.camera = 'off';
                this.cameraEvent('camera_unavailable', { reason: 'not_supported' });
            }
        },

        /**
         * A camera event. Alerts may count as violations or end the attempt (examination settings), and on
         * evidence examinations the server asks for the photo of the alert.
         */
        async cameraEvent(type, meta = {}, photo = null) {
            if (this.status !== 'in_progress') return;
            const r = await this.event(type, meta);
            if (!r) return;
            const upload = photo && r.evidence && r.event_id ? this.uploadSnapshot(r.event_id, photo) : null;
            if (r.action === 'submitted') {
                this.notice = r.message;
                await upload; // the photo of the alert that ended the attempt is part of the record
                this.finish();
                return;
            }
            if (r.warn) this.warning = { message: r.message, count: r.count, max: r.max || config.maxViolations, kind: r.kind, limit: r.limit, tip: r.tip };
        },
        async uploadSnapshot(eventId, photo) {
            try {
                const blob = await photo;
                if (!blob) return;
                const body = new FormData();
                body.append('event_id', eventId);
                body.append('image', blob, 'alert.jpg');
                const res = await fetch(config.urls.snapshot, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'X-Requested-With': 'XMLHttpRequest' },
                    body,
                    signal: AbortSignal.timeout(10000),
                });
                if (!res.ok) console.warn('Evidence photo refused:', res.status, await res.text().catch(() => ''));
            } catch (e) {
                console.warn('Evidence photo not sent:', e);
            }
        },

        /** Mount the rich answer editor in el (called when a written question is shown). */
        async mountAnswer(el) {
            this.answerLoading = true;
            try {
                answerEditor?.destroy();
                const { createEditor } = await import('./editor.js');
                answerEditor = await createEditor(el, { toolbar: 'answer', placeholder: 'Write your answer here…', spellcheck: false });
                answerFor = null;
                this.syncAnswer();
                answerEditor.onChange((html) => {
                    const q = this.questions.find((x) => x.id === answerFor);
                    if (!q || this.status !== 'in_progress') return;
                    q.text = html;
                    this.typed(q);
                });
            } catch (e) {
                console.error(e);
                this.answerFallback = true; // the plain text box is shown instead
            }
            this.answerLoading = false;
        },
        /** Load the open question's answer into the editor when the question changes. */
        syncAnswer() {
            const q = this.q;
            if (!answerEditor || !q || (q.type !== 'short' && q.type !== 'long') || answerFor === q.id) return;
            answerFor = q.id;
            answerEditor.setData(q.text || '');
        },
        togglePanel() {
            this.panelOpen = !this.panelOpen;
        },
        key(k) { return `exam.${config.attempt}.${k}`; },
        get q() { return this.questions[this.index]; },
        get answeredCount() { return this.questions.filter((q) => this.isAnswered(q)).length; },
        // Three states, as on the paper answer sheet: not attempted, answered but marked for review, saved.
        get reviewCount() { return this.questions.filter((q) => q.review && this.isAnswered(q)).length; },
        get savedCount() { return this.questions.filter((q) => !q.review && this.isAnswered(q)).length; },
        get unansweredCount() { return this.questions.length - this.answeredCount; },
        percent(n) { return this.questions.length ? Math.round(n / this.questions.length * 100) + '%' : '0%'; },
        stateLabel(q) { return !this.isAnswered(q) ? 'not attempted' : (q.review ? 'marked for review' : 'saved'); },
        get sections() {
            const out = [];
            this.questions.forEach((q, i) => {
                const name = q.section || '';
                let s = out.find((x) => x.name === name);
                if (!s) { s = { name, items: [] }; out.push(s); }
                s.items.push(i);
            });
            return out;
        },
        isAnswered(q) { return (q.selected && q.selected.length > 0) || (!!q.text && q.text.replace(/<[^>]*>|&nbsp;/g, '').trim() !== ''); },
        paletteClass(i) {
            const q = this.questions[i];
            const current = i === this.index ? ' ring-2 ring-offset-1 ring-ink' : '';
            if (!this.isAnswered(q)) return 'bg-amber-500 hover:bg-amber-600' + current;
            if (q.review) return 'bg-sky-600 hover:bg-sky-700' + current;
            return 'bg-emerald-600 hover:bg-emerald-700' + current;
        },

        // ---------------------------------------------------------------- timing
        applyClock(data) {
            this.clockOffset = new Date(data.server_now).getTime() - Date.now();
            this.deadlineMs = new Date(data.deadline).getTime();
            if (data.allowed) this.allowed = data.allowed;
            this.status = data.status;
            this.tick();
        },
        tick() {
            this.remaining = Math.max(0, Math.floor((this.deadlineMs - (Date.now() + this.clockOffset)) / 1000));
            if (this.remaining === 0 && this.status === 'in_progress' && !this.submitting) {
                this.notice = 'Time is up. Submitting your examination…';
                this.submit(true);
            }
        },
        get clock() {
            const h = Math.floor(this.remaining / 3600), m = Math.floor((this.remaining % 3600) / 60), s = this.remaining % 60;
            return (h ? String(h).padStart(2, '0') + ':' : '') + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
        },
        /** Hours, minutes and seconds with the share of each ring to fill. */
        get timeParts() {
            const h = Math.floor(this.remaining / 3600), m = Math.floor((this.remaining % 3600) / 60), s = this.remaining % 60;
            const totalHours = Math.max(1, Math.ceil((this.allowed || this.remaining) / 3600));
            return [
                { label: 'Hours', value: h, fraction: h / totalHours, color: '#94A3B8' },
                { label: 'Minutes', value: m, fraction: m / 60, color: '#F59E0B' },
                { label: 'Seconds', value: s, fraction: s / 60, color: '#2563EB' },
            ];
        },
        get clockTone() {
            if (this.remaining <= 60) return 'bg-red-700 text-white animate-pulse';
            if (this.remaining <= 300) return 'bg-amber-500 text-ink';
            return 'bg-ink text-white';
        },
        async heartbeat() {
            if (this.status !== 'in_progress') return;
            try {
                const r = await this.request('heartbeat', {});
                if (r.ok) {
                    const d = await r.json();
                    this.applyClock(d);
                    if (d.status !== 'in_progress') this.finish();
                    if (!this.online) { this.online = true; this.flush(); }
                }
            } catch (_) { /* offline: countdown continues locally, saves are queued */ }
        },

        // ---------------------------------------------------------------- navigation
        go(i) {
            if (i < 0 || i >= this.questions.length) return;
            this.index = i;
            this.paletteOpen = false;
            this.$nextTick(() => { this.$refs.scroller?.scrollTo(0, 0); this.$refs.questionScroll?.scrollTo(0, 0); document.getElementById('question-heading')?.focus({ preventScroll: true }); });
        },
        next() { this.go(this.index + 1); },
        prev() { this.go(this.index - 1); },
        keydown(e) {
            // Never steal keys from somewhere the candidate is typing (the answer editor is contenteditable),
            // from an open dialog, or from a menu or link the keys already mean something to.
            const t = e.target;
            const typing = t.isContentEditable || t.closest?.('[contenteditable], .rich-editor, select')
                || (['TEXTAREA', 'INPUT', 'SELECT'].includes(t.tagName) && t.type !== 'radio' && t.type !== 'checkbox');
            const dialogOpen = this.showSubmit || this.showHelp || this.warning || this.notice || document.querySelector('[role="dialog"][aria-modal="true"]:not([style*="display: none"])');
            if (e.key === '?' && !typing && !dialogOpen && !e.ctrlKey && !e.metaKey && !e.altKey) { e.preventDefault(); this.helpTab = 'instructions'; this.showHelp = true; return; }
            if (typing || dialogOpen || e.defaultPrevented || e.isComposing || e.ctrlKey || e.metaKey || e.altKey || e.shiftKey) return;
            if (['A', 'SUMMARY'].includes(t.tagName) && e.key === 'Enter') return;
            if (e.key === 'ArrowRight') { e.preventDefault(); this.next(); }
            else if (e.key === 'ArrowLeft') { e.preventDefault(); this.prev(); }
            else if (/^[1-9]$/.test(e.key) && this.q.options.length >= +e.key) { e.preventDefault(); this.choose(this.q.options[+e.key - 1].id); }
            else if (e.key === 'Enter' && e.target.tagName !== 'BUTTON' && this.isAnswered(this.q)) { e.preventDefault(); this.saveNext(); }
        },

        // ---------------------------------------------------------------- answering
        choose(optionId) {
            if (this.status !== 'in_progress') return;
            const q = this.q;
            if (q.type === 'mcq_multiple') {
                q.selected = q.selected.includes(optionId) ? q.selected.filter((x) => x !== optionId) : [...q.selected, optionId];
            } else {
                q.selected = [optionId];
            }
            q.review = q.selected.length > 0;
            this.queue(q, { selected: q.selected, review: q.review });
        },
        clearAnswer() {
            const q = this.q;
            q.selected = []; q.text = ''; q.review = false;
            if (answerEditor && answerFor === q.id) answerEditor.setData('');
            this.queue(q, { selected: [], text: '', review: false });
        },
        typed(q) {
            clearTimeout(this.textTimers[q.id]);
            this.saveState = 'saving';
            q.review = this.isAnswered(q);
            this.textTimers[q.id] = setTimeout(() => { delete this.textTimers[q.id]; this.queue(q, { text: q.text, review: q.review }); }, 1200);
        },
        /** Queue any written answer still waiting for its typing pause, so nothing typed is lost. */
        commitTyping() {
            Object.keys(this.textTimers).forEach((id) => {
                clearTimeout(this.textTimers[id]);
                delete this.textTimers[id];
                const q = this.questions.find((x) => String(x.id) === String(id));
                if (q) this.queue(q, { text: q.text, review: q.review });
            });
        },
        /** Confirm the current answer (green) and move on. */
        saveNext() {
            const q = this.q;
            if (this.status !== 'in_progress' || !this.isAnswered(q)) return;
            clearTimeout(this.textTimers[q.id]);
            q.review = false;
            this.queue(q, q.type === 'short' || q.type === 'long' ? { text: q.text, review: false } : { review: false });
            if (this.index < this.questions.length - 1) this.next();
        },
        /** Confirm every answer that is still marked for review. */
        saveAllReviewed() {
            if (this.status !== 'in_progress') return;
            this.questions.filter((q) => q.review && this.isAnswered(q)).forEach((q) => { q.review = false; this.queue(q, { review: false }); });
        },
        queue(q, change) {
            q.rev = (q.rev || 0) + 1;
            this.pending[q.id] = Object.assign({}, this.pending[q.id] || {}, change, { id: q.id, rev: q.rev });
            this.backup();
            this.flush();
        },
        async flush() {
            const ids = Object.keys(this.pending).filter((id) => !this.inflight[id]);
            if (!ids.length) { if (!Object.keys(this.inflight).length) this.saveState = 'saved'; return; }
            this.saveState = 'saving';
            await Promise.all(ids.map((id) => this.send(id)));
        },
        async send(id) {
            const payload = this.pending[id];
            if (!payload) return;
            this.inflight[id] = true;
            try {
                const r = await this.request('save', payload);
                const d = await r.json().catch(() => ({}));
                if (r.ok && d.saved === false) {
                    // Another tab, window or device saved this question in between, so nothing was written.
                    this.retryDelay = 1000;
                    this.online = true;
                    this.resolveConflict(id, payload, d);
                } else if (r.ok) {
                    if (this.pending[id] && this.pending[id].rev === payload.rev) {
                        delete this.pending[id];
                        // Only a fully confirmed answer is shared with other tabs.
                        if (!this.textTimers[id]) this.announceSaved(id, payload.rev);
                    }
                    delete this.conflicts[id];
                    this.retryDelay = 1000;
                    this.lastSavedAt = new Date();
                    this.online = true;
                } else if (r.status === 409) {
                    // Attempt closed (time over / submitted elsewhere): stop retrying.
                    this.pending = {};
                    this.notice = d.message;
                    this.finish();
                } else if (r.status === 422 || r.status === 404) {
                    delete this.pending[id];
                    this.notice = d.message || 'An answer could not be saved.';
                } else if (r.status === 401 || r.status === 419) {
                    this.notice = 'Your session has expired. Please sign in again – your saved answers are kept.';
                    this.saveState = 'error';
                    return;
                } else {
                    throw new Error('HTTP ' + r.status);
                }
            } catch (_) {
                this.saveState = 'retrying';
                setTimeout(() => this.flush(), this.retryDelay);
                this.retryDelay = Math.min(this.retryDelay * 2, 30000);
            } finally {
                delete this.inflight[id];
                this.backup();
                if (!Object.keys(this.pending).length && !Object.keys(this.inflight).length) this.saveState = 'saved';
                // A newer change to this question arrived while the request was in flight: send it now.
                else if (this.pending[id] && this.saveState === 'saving') this.flush();
            }
        },
        /** The whole answer to a question as this window shows it. */
        fullState(q) {
            return q.type === 'short' || q.type === 'long'
                ? { text: q.text || '', review: !!q.review }
                : { selected: [...(q.selected || [])], review: !!q.review };
        },
        /**
         * A save was refused because the server holds a newer revision written elsewhere. The
         * candidate's latest action here is what they mean, so it is sent again, whole, above the
         * stored revision. After a few lost races the stored answer is shown instead, so the screen
         * never claims an answer is saved when it is not.
         */
        resolveConflict(id, payload, d) {
            const q = this.questions.find((x) => String(x.id) === String(id));
            if (!q) { delete this.pending[id]; return; }
            this.multiWindow = true;
            const tries = (this.conflicts[id] || 0) + 1;
            this.conflicts[id] = tries;
            q.rev = Math.max(q.rev || 0, d.rev || 0);
            const newer = this.pending[id] && this.pending[id].rev !== payload.rev;
            if (tries > 3 && !newer) {
                delete this.pending[id];
                delete this.conflicts[id];
                if (d.answer) this.applyAnswer(q, d.answer, d.rev);
                this.notice = `Question ${q.n} was changed in another window, so that answer is shown here. Check it before you continue.`;
                return;
            }
            // Keep any newer change made here while the request was in flight; otherwise resend this window's answer.
            q.rev += 1;
            this.pending[id] = Object.assign({}, this.fullState(q), { id: q.id, rev: q.rev });
        },
        /** Show an answer saved elsewhere (another tab or the server's copy) in this window. */
        applyAnswer(q, a, rev) {
            if (a.selected !== undefined) q.selected = a.selected.map(Number);
            if (a.text !== undefined) {
                q.text = a.text;
                if (answerEditor && answerFor === q.id) answerEditor.setData(a.text || '');
            }
            if (a.review !== undefined) q.review = !!a.review;
            if (rev !== undefined) q.rev = Math.max(q.rev || 0, rev);
        },

        // ---------------------------------------------------------------- other tabs of this attempt
        /**
         * Tabs of the same attempt in one browser tell each other they exist (so the candidate is
         * warned) and share every confirmed save, so an older tab never shows, or re-sends, an answer
         * that has since been changed.
         */
        watchOtherTabs() {
            if (!('BroadcastChannel' in window)) return;
            this.tabId = Math.random().toString(36).slice(2);
            this.channel = new BroadcastChannel(this.key('tabs'));
            this.channel.onmessage = ({ data: m }) => {
                if (!m || m.tab === this.tabId || this.status !== 'in_progress') return;
                if (m.type === 'hello') { this.multiWindow = true; this.channel.postMessage({ type: 'here', tab: this.tabId }); }
                else if (m.type === 'here') this.multiWindow = true;
                else if (m.type === 'saved') {
                    const q = this.questions.find((x) => x.id === m.id);
                    // A change still being made or sent here is newer for this window: keep it.
                    if (!q || this.pending[m.id] || this.inflight[m.id] || this.textTimers[m.id] || m.rev <= (q.rev || 0)) return;
                    this.applyAnswer(q, m.answer, m.rev);
                }
            };
            this.channel.postMessage({ type: 'hello', tab: this.tabId });
        },
        announceSaved(id, rev) {
            const q = this.questions.find((x) => String(x.id) === String(id));
            if (q && this.channel) this.channel.postMessage({ type: 'saved', tab: this.tabId, id: q.id, rev, answer: this.fullState(q) });
        },

        backup() {
            try { localStorage.setItem(this.key('pending'), JSON.stringify(this.pending)); } catch (_) {}
        },
        restoreBackup() {
            try {
                const stored = JSON.parse(localStorage.getItem(this.key('pending')) || '{}');
                Object.values(stored).forEach((p) => {
                    const q = this.questions.find((x) => x.id === p.id);
                    if (q && p.rev > q.rev) {
                        if (p.selected) q.selected = p.selected;
                        if (p.text !== undefined) q.text = p.text;
                        if (p.review !== undefined) q.review = p.review;
                        q.rev = p.rev;
                        this.pending[q.id] = p;
                    }
                });
                if (Object.keys(this.pending).length) this.flush();
            } catch (_) {}
        },

        // ---------------------------------------------------------------- activity monitoring
        watchActivity() {
            let hiddenAt = null;
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'hidden') { hiddenAt = Date.now(); this.violation('tab_hidden'); }
                else if (hiddenAt) { hiddenAt = null; }
            });
            window.addEventListener('blur', () => {
                // Avoid double counting: a hidden tab also blurs the window.
                setTimeout(() => { if (document.visibilityState === 'visible' && !document.hasFocus()) this.violation('window_blur'); }, 300);
            });
            document.addEventListener('fullscreenchange', () => {
                if (!document.fullscreenElement && config.requireFullscreen && this.status === 'in_progress') {
                    this.fullscreenNeeded = true;
                    this.violation('fullscreen_exit');
                }
            });
        },
        async violation(type) {
            if (this.status !== 'in_progress') return;
            const now = Date.now();
            if (now - this.lastViolationAt < 1500) return; // collapse bursts of the same user action
            this.lastViolationAt = now;
            const r = await this.event(type);
            if (!r) return;
            if (r.action === 'submitted') { this.notice = r.message; this.finish(); return; }
            if (r.warn) this.warning = { message: r.message, count: r.count, max: r.max || config.maxViolations };
        },
        async event(type, meta = {}) {
            try {
                const r = await this.request('event', { ...meta, type, client_time: new Date().toISOString() });
                return r.ok ? await r.json() : null;
            } catch (_) { return null; }
        },
        async enterFullscreen() {
            try { await document.documentElement.requestFullscreen(); this.fullscreenNeeded = false; this.event('fullscreen_enter'); } catch (_) {}
        },

        // ---------------------------------------------------------------- submission
        async submit(auto = false) {
            if (this.submitting) return;
            this.submitting = true;
            // Give queued answers, including text typed in the last second, a chance to reach the server first.
            this.commitTyping();
            await this.flush();
            for (let i = 0; i < 10 && Object.keys(this.pending).length; i++) {
                await new Promise((res) => setTimeout(res, 500));
                await this.flush();
            }
            try {
                const r = await this.request('submit', {});
                if (r.ok) { this.cameraMonitor?.stop(); localStorage.removeItem(this.key('pending')); window.location = (await r.json()).redirect; return; }
                if (r.status === 409) { this.finish(); return; }
                throw new Error();
            } catch (_) {
                this.submitting = false;
                this.notice = auto
                    ? 'Time is up. Your answers saved on the server will be submitted automatically.'
                    : 'Could not reach the server to submit. Please check the connection and try again.';
                if (auto) setTimeout(() => this.submit(true), 5000);
            }
        },
        finish() {
            this.status = 'submitted';
            this.cameraMonitor?.stop();
            this.channel?.close();
            localStorage.removeItem(this.key('pending'));
            setTimeout(() => { window.location = config.finishedUrl; }, 1500);
        },

        request(name, body) {
            return fetch(config.urls[name], {
                method: name === 'state' ? 'GET' : 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: name === 'state' ? undefined : JSON.stringify(body),
            });
        },
    }));
});
