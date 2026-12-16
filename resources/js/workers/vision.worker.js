import './network-guard.js';
import './quiet-logs.js';
import { FaceDetector, FaceLandmarker, FilesetResolver, ObjectDetector } from '@mediapipe/tasks-vision';

/**
 * On-device face and object detection (MediaPipe Tasks Vision) in a Web Worker.
 *
 * Images arrive as ImageBitmaps, are analysed here and closed. Only counts, boxes, labels and head
 * angles are posted back; no image data or landmarks ever leave this worker or the browser.
 *
 * Messages: {id, type: 'init', base, objects, pose} → {id, ok, delegate}
 *           {id, type: 'detect', bitmap, objects, pose} → {id, ok, result: {faces, objects, pose}}
 */
const OBJECT_LABELS = ['cell phone', 'book', 'laptop'];

let fileset = null;
let faceDetector = null;
let objectDetector = null;
let landmarker = null;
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

async function init({ base, objects, pose }) {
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

    if (pose) {
        // CPU, like the object detector: one face every few seconds is cheap, and results do not depend on the GPU.
        landmarker ??= await create(FaceLandmarker, {
            baseOptions: { modelAssetPath: `${base}/models/face_landmarker.task` },
            runningMode: 'IMAGE',
            numFaces: 1,
        }, 'CPU');
    }

    return { delegate };
}

// Face mesh landmarks (MediaPipe canonical face model): outer eye corners, forehead and chin.
const EYE_RIGHT = 33; // the person's right eye, on the left of the image
const EYE_LEFT = 263;
const FOREHEAD = 10;
const CHIN = 152;
const deg = (rad) => Math.round((rad * 180) / Math.PI);

/**
 * Head angle in degrees from 3D landmarks (x, y normalised to the image, z on the scale of x).
 * yaw: rotation of the eye line in depth (sign: which eye is further away); pitch: rotation of the
 * forehead–chin line in depth, positive when the chin is further from the camera (head tilted down).
 */
function headPose(landmarks, width, height) {
    const p = (i) => ({ x: landmarks[i].x * width, y: landmarks[i].y * height, z: landmarks[i].z * width });
    const [er, el, fh, ch] = [p(EYE_RIGHT), p(EYE_LEFT), p(FOREHEAD), p(CHIN)];

    return {
        yaw: deg(Math.atan2(el.z - er.z, el.x - er.x)),
        pitch: deg(Math.atan2(ch.z - fh.z, ch.y - fh.y)),
    };
}

function detect({ bitmap, objects, pose }) {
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

        // Head angle only when exactly one face is in view (several faces or none are alerts of their own).
        let head = null;
        if (pose && landmarker && faces.length === 1) {
            const marks = landmarker.detect(bitmap).faceLandmarks[0];
            if (marks) head = headPose(marks, width, height);
        }

        return { faces, objects: found, objectError, pose: head };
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
