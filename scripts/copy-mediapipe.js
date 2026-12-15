/**
 * Copies the MediaPipe Tasks Vision WebAssembly runtime from node_modules into public/, so the
 * application serves it itself (no CDN during examinations). Run by `npm run dev` and `npm run build` (not as a pre-script: .npmrc sets ignore-scripts).
 * Only the classic build is copied: the vision worker is a classic worker, which lets MediaPipe load
 * the runtime once per model (the ES-module build can be initialised only once per worker).
 */
import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const source = path.dirname(require.resolve('@mediapipe/tasks-vision/vision_wasm_internal.js'));
const target = path.resolve('public/vendor/mediapipe/wasm');

fs.mkdirSync(target, { recursive: true });
for (const file of ['vision_wasm_internal.js', 'vision_wasm_internal.wasm']) {
    fs.copyFileSync(path.join(source, file), path.join(target, file));
}
console.log('MediaPipe WebAssembly copied to public/vendor/mediapipe/wasm');
