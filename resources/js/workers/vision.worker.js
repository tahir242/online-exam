import './network-guard.js';
import './quiet-logs.js';
import { FaceDetector, FilesetResolver, ObjectDetector } from '@mediapipe/tasks-vision';

/**
 * On-device face and object detection (MediaPipe Tasks Vision) in a Web Worker.
 *
 * Images arrive as ImageBitmaps, are analysed here and closed. Only counts, boxes and labels are
 * posted back; no image data ever leaves this worker or the browser.
 *
 * Messages: {id, type: 'init', base, objects} → {id, ok, delegate}
 *           {id, type: 'detect', bitmap, objects} → {id, ok, result: {faces, objects}}
 */
const OBJECT_LABELS = ['cell phone', 'book', 'laptop'];

let fileset = null;
let faceDetector = null;
let objectDetector = null;
let delegate = 'GPU';

async function create(Task, options, forced = null) {
    if (forced) return Task.createFromOptions(fileset, { ...options, baseOptions: { ...options.baseOptions, delegate: forced } });
    try {
        return await Task.createFromOptions(fileset, { ...options, baseOptions: { ...options.baseOptions, delegate } });
    } catch (error) {
        if (delegate !== 'GPU') throw error;
        delegate = 'CPU'; // no usable WebGL in this worker: CPU is fast enough at the frame rates used
        return Task.createFromOptions(fileset, { ...options, baseOptions: { ...options.baseOptions, delegate } });
    }
}

async function init({ base, objects }) {
    fileset ??= await FilesetResolver.forVisionTasks(`${base}/wasm`);
    faceDetector ??= await create(FaceDetector, {
        baseOptions: { modelAssetPath: `${base}/models/blaze_face_short_range.tflite` },
        runningMode: 'IMAGE',
        minDetectionConfidence: 0.6,
    });
    if (objects) {
        // CPU on purpose: with the int8 model the GPU delegate gave clearly lower scores in testing, and
        // one frame every few seconds is cheap on the CPU. Weak hits (0.3–0.5) are confirmed by the caller.
        objectDetector ??= await create(ObjectDetector, {
            baseOptions: { modelAssetPath: `${base}/models/efficientdet_lite0.tflite` },
            runningMode: 'IMAGE',
            scoreThreshold: 0.3,
            maxResults: 3,
            categoryAllowlist: OBJECT_LABELS,
        }, 'CPU');
    }

    return { delegate };
}

function detect({ bitmap, objects }) {
    try {
        const { width, height } = bitmap;
        const faces = faceDetector.detect(bitmap).detections.map((d) => ({
            score: d.categories[0]?.score ?? 0,
            box: {
                x: d.boundingBox.originX / width, y: d.boundingBox.originY / height,
                w: d.boundingBox.width / width, h: d.boundingBox.height / height,
            },
        }));
        let found = [];
        let objectError = null;
        if (objects && objectDetector) {
            // A failure here must not discard the face result of the same frame.
            try {
                found = objectDetector.detect(bitmap).detections.map((d) => ({ label: d.categories[0].categoryName, score: d.categories[0].score }));
            } catch (error) {
                objectError = String(error?.message ?? error);
            }
        }

        return { faces, objects: found, objectError };
    } finally {
        bitmap.close();
    }
}

self.onmessage = async ({ data }) => {
    try {
        const result = data.type === 'init' ? await init(data) : detect(data);
        self.postMessage({ id: data.id, ok: true, result });
    } catch (error) {
        data.bitmap?.close?.();
        self.postMessage({ id: data.id, ok: false, error: String(error?.message ?? error) });
    }
};
