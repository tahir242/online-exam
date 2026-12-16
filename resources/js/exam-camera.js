import { lookingAway, median, Vision } from './vision.js';

/**
 * Optional camera monitoring during an examination (loaded only when the examination uses it).
 *
 * One frame every two seconds is analysed on this device by the vision worker. Only state changes
 * are reported, as event names: a face missing or several faces for at least five seconds, (if enabled)
 * looking away from the screen for at least eight seconds, the view becoming normal again, and (if
 * enabled) a phone, book or laptop seen. Without `evidence` no image
 * ever leaves the browser. With `evidence` (examinations that keep evidence photos, which candidates are
 * told about before starting) the frame of each alert is handed to `report` as a JPEG, for upload.
 */
const INTERVAL_MS = 2000;
const PERSIST_MS = 5000;
const OBJECT_EVERY = 2; // object detection on every 2nd frame (about every 4 s)
const OBJECT_COOLDOWN_MS = 30000;
const OBJECT_SURE = 0.5; // reported at once; weaker hits (from 0.3) must be seen in two checks in a row
const PHOTO_MAX_SIDE = 960; // the server accepts up to 1280 px and stores 960 px

// Looking away: the head angle is compared with the candidate's own usual position (the baseline), so
// the camera's placement does not matter. Short glances and looking down at the keyboard while typing
// are not alerts.
const PERSIST = { no_face: PERSIST_MS, multiple_faces: PERSIST_MS, looking_away: 8000 };
const BASELINE_FRAMES = 5;   // first frames with one face (about 10 s) set the usual position
const BASELINE_ADAPT = 0.05; // then it follows slow changes of posture, from frames facing the screen
const TYPING_MS = 4000;      // looking down within this time of a key press is typing (limits: vision.js)

/** The current frame as a JPEG, scaled to fit PHOTO_MAX_SIDE (taken synchronously, encoded asynchronously). */
function grabFrame(video) {
    const width = video.videoWidth || 640;
    const height = video.videoHeight || 480;
    const scale = Math.min(1, PHOTO_MAX_SIDE / Math.max(width, height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(width * scale);
    canvas.height = Math.round(height * scale);
    canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);

    return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.8));
}

/**
 * @param {{base: string, objects: boolean, lookingAway?: boolean, evidence?: boolean, report: (type: string, meta?: object, photo?: Promise<Blob|null>) => void, onState: (state: string) => void}} options
 * @returns {Promise<{stop: () => void}>}
 */
export async function startCameraMonitor({ base, objects, lookingAway: checkLooking = false, evidence = false, report, onState }) {
    let stream;
    const vision = new Vision(base);
    const unavailable = (reason) => {
        onState('off');
        report('camera_unavailable', { reason });
    };

    try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { width: { ideal: 640 }, height: { ideal: 480 }, facingMode: 'user' }, audio: false });
    } catch (e) {
        unavailable(e?.name === 'NotAllowedError' ? 'denied' : 'no_camera');
        return { stop() {} };
    }

    const video = document.createElement('video');
    video.muted = true;
    video.playsInline = true;
    video.srcObject = stream;
    const stopStream = () => stream.getTracks().forEach((t) => t.stop());

    try {
        await video.play();
        await vision.start({ objects, pose: checkLooking });
    } catch (e) {
        console.warn('Camera monitoring could not start:', e);
        stopStream();
        vision.close();
        unavailable('not_supported');
        return { stop() {} };
    }

    report('camera_on');
    onState('ok');

    let frame = 0;
    let busy = false;
    let bad = null;          // current problem: 'no_face' | 'multiple_faces' | 'looking_away' | null
    let direction = null;    // of looking away: 'sideways' | 'down' | 'up'
    let baseline = null;     // usual head angle {yaw, pitch}
    const samples = [];
    let lastKey = 0;
    const onKey = () => { lastKey = Date.now(); };
    if (checkLooking) document.addEventListener('keydown', onKey, true);
    let badSince = 0;        // when the current problem started
    let periodStart = 0;     // start of the unbroken period without a normal view
    let alerted = null;      // problem already reported in this period
    const lastObject = {};
    let previousObjects = new Set(); // labels seen at the previous object check
    let objectErrorLogged = false;
    const photo = () => (evidence ? grabFrame(video) : null);

    const tick = async () => {
        if (busy || video.readyState < 2) return;
        busy = true;
        frame += 1;
        try {
            const checkObjects = objects && frame % OBJECT_EVERY === 0;
            const result = await vision.detect(video, { objects: checkObjects, pose: checkLooking });
            const now = Date.now();
            const faces = result.faces.length;
            let away = null;
            if (faces === 1 && result.pose) {
                if (!baseline) {
                    samples.push(result.pose);
                    if (samples.length >= BASELINE_FRAMES) {
                        baseline = { yaw: median(samples.map((s) => s.yaw)), pitch: median(samples.map((s) => s.pitch)) };
                    }
                } else {
                    const typing = now - lastKey < TYPING_MS;
                    away = lookingAway(result.pose, baseline, typing);
                    if (!away && !typing) {
                        baseline.yaw += (result.pose.yaw - baseline.yaw) * BASELINE_ADAPT;
                        baseline.pitch += (result.pose.pitch - baseline.pitch) * BASELINE_ADAPT;
                    }
                }
            }
            const state = faces === 0 ? 'no_face' : faces > 1 ? 'multiple_faces' : away ? 'looking_away' : null;
            if (away && bad !== 'looking_away') direction = away;

            if (state === null) {
                if (alerted) report('camera_restored', { duration: now - periodStart });
                if (bad) onState('ok');
                bad = alerted = null;
            } else {
                if (bad === null) periodStart = now;
                if (state !== bad) {
                    bad = state;
                    badSince = now;
                }
                if (now - badSince >= PERSIST[bad] && alerted !== bad) {
                    alerted = bad;
                    report(`camera_${bad}`, bad === 'looking_away' ? { direction } : {}, photo());
                    onState(bad);
                }
            }

            if (result.objectError && !objectErrorLogged) {
                objectErrorLogged = true;
                console.warn('Camera object check failed:', result.objectError);
            }
            if (checkObjects && !result.objectError) {
                const seen = new Set();
                for (const o of result.objects) {
                    seen.add(o.label);
                    if (o.score < OBJECT_SURE && !previousObjects.has(o.label)) continue;
                    if (now - (lastObject[o.label] ?? 0) < OBJECT_COOLDOWN_MS) continue;
                    lastObject[o.label] = now;
                    report('camera_object', { label: o.label, score: Math.round(o.score * 100) / 100 }, photo());
                }
                previousObjects = seen;
            }
        } catch (e) {
            console.warn('Camera frame skipped:', e);
        } finally {
            busy = false;
        }
    };

    const timer = setInterval(tick, INTERVAL_MS);
    const stop = () => {
        clearInterval(timer);
        document.removeEventListener('keydown', onKey, true);
        stopStream();
        vision.close();
    };
    stream.getVideoTracks()[0]?.addEventListener('ended', () => {
        stop();
        unavailable('ended');
    });

    return { stop };
}
