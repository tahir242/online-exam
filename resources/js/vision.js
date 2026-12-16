/**
 * Client for the on-device vision worker (resources/js/workers/vision.worker.js).
 *
 * Loaded on demand only: by the identity-photo check and by examinations with camera monitoring.
 * Detection runs entirely in the browser; callers receive face counts, boxes and object labels.
 */
export class Vision {
    constructor(base) {
        this.base = base.replace(/\/$/, '');
        this.worker = null;
        this.next = 0;
        this.waiting = new Map();
        this.ready = null;
        this.objects = false;
        this.pose = false;
    }

    /** Start the worker and load the models (face always; objects and head pose when asked). */
    start({ objects = false, pose = false } = {}) {
        if (this.ready && (this.objects || !objects) && (this.pose || !pose)) return this.ready;
        this.objects = this.objects || objects;
        this.pose = this.pose || pose;
        if (!this.worker) {
            // A classic worker: Vite bundles it as one script, and MediaPipe can importScripts() its runtime per model.
            this.worker = new Worker(new URL('./workers/vision.worker.js', import.meta.url));
            this.worker.onmessage = ({ data }) => {
                const job = this.waiting.get(data.id);
                if (!job) return;
                this.waiting.delete(data.id);
                data.ok ? job.resolve(data.result) : job.reject(new Error(data.error));
            };
            this.worker.onerror = (e) => {
                for (const job of this.waiting.values()) job.reject(new Error(e.message || 'Vision worker failed'));
                this.waiting.clear();
            };
        }
        this.ready = this.call({ type: 'init', base: this.base, objects: this.objects, pose: this.pose });

        return this.ready;
    }

    /** Analyse one frame. `source` is anything createImageBitmap accepts (video, image, Blob). */
    async detect(source, { objects = false, pose = false } = {}) {
        await this.start({ objects, pose });
        const bitmap = await createImageBitmap(source);

        return this.call({ type: 'detect', bitmap, objects, pose }, [bitmap]);
    }

    call(message, transfer = []) {
        const id = ++this.next;

        return new Promise((resolve, reject) => {
            this.waiting.set(id, { resolve, reject });
            this.worker.postMessage({ ...message, id }, transfer);
        });
    }

    close() {
        this.worker?.terminate();
        this.worker = null;
        this.ready = null;
    }
}

// Looking away: degrees from the candidate's usual head position (see exam-camera.js).
export const TURN_LIMIT = 30;
export const TILT_LIMIT = 25;

/** 'sideways' | 'down' | 'up' when the head is turned away from the baseline, otherwise null. */
export function lookingAway(pose, base, typing = false) {
    const turn = pose.yaw - base.yaw;
    const tilt = pose.pitch - base.pitch;
    if (Math.abs(turn) > TURN_LIMIT) return 'sideways';
    if (tilt > TILT_LIMIT && !typing) return 'down';
    if (tilt < -TILT_LIMIT) return 'up';

    return null;
}

export const median = (values) => [...values].sort((a, b) => a - b)[Math.floor(values.length / 2)];

/**
 * Check an identity photo before upload.
 *
 * @returns {Promise<{ok: boolean, reason: ?string, message: ?string, crop: ?Blob}>}
 *   reason: 'none' | 'multiple' | 'framing' | null. For 'framing' a square, face-centred crop is
 *   offered as a JPEG Blob. The check is advisory: callers must let staff upload anyway.
 */
export async function checkPortrait(file, base) {
    const vision = new Vision(base);
    try {
        const image = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const { faces } = await vision.detect(image);
        if (faces.length === 0) return { ok: false, reason: 'none', message: 'No face was found in this photo.', crop: null };
        if (faces.length > 1) return { ok: false, reason: 'multiple', message: `This photo shows ${faces.length} faces. An identity photo should show only the candidate.`, crop: null };

        const box = faces[0].box;
        const centreX = box.x + box.w / 2;
        const centreY = box.y + box.h / 2;
        const wellFramed = box.w >= 0.25 && box.w <= 0.7 && Math.abs(centreX - 0.5) <= 0.15 && Math.abs(centreY - 0.45) <= 0.2;
        if (wellFramed) return { ok: true, reason: null, message: null, crop: null };

        return {
            ok: false,
            reason: 'framing',
            message: 'The face is small or off-centre. A cropped version centred on the face is suggested.',
            crop: await cropAround(image, box),
        };
    } finally {
        vision.close();
    }
}

/** Square crop around a face box (normalised), with room for hair and shoulders. */
async function cropAround(image, box) {
    const faceSize = Math.max(box.w * image.width, box.h * image.height);
    const side = Math.round(Math.min(faceSize * 2.2, image.width, image.height));
    const cx = (box.x + box.w / 2) * image.width;
    const cy = (box.y + box.h / 2) * image.height + faceSize * 0.15;
    const left = Math.round(Math.min(Math.max(cx - side / 2, 0), image.width - side));
    const top = Math.round(Math.min(Math.max(cy - side / 2, 0), image.height - side));
    const out = Math.min(side, 800);

    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = out;
    canvas.getContext('2d').drawImage(image, left, top, side, side, 0, 0, out, out);

    return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.92));
}
