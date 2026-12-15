/**
 * MediaPipe's WebAssembly runtime logs routine start-up details to the console, some of them as errors
 * ("Created TensorFlow Lite XNNPACK delegate for CPU", "OpenGL error checking is disabled", …). They are
 * harmless but alarm staff and candidates who open the browser console. Drop only those routine lines;
 * real errors (E-prefixed glog lines and anything else) still reach the console.
 */
const ROUTINE = [
    /^[IW]\d{4} /, // glog info and warning lines: I1215 12:27:51.476999 … / W1215 …
    /^INFO: /,
    /^Graph (successfully started running|finished closing successfully)\.?$/,
];

for (const level of ['log', 'info', 'warn', 'error', 'debug']) {
    const original = console[level].bind(console);
    console[level] = (...args) => {
        if (typeof args[0] === 'string' && ROUTINE.some((pattern) => pattern.test(args[0]))) return;
        original(...args);
    };
}
