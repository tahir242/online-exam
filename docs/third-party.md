# Third-party software

This project is licensed under **GPL-2.0-or-later** (see `LICENSE`). Every runtime dependency below is free software and compatible with that licence. **No commercial licence is needed to use, change or redistribute the system.**

## PHP (Composer)

| Package | Licence | Used for |
|---|---|---|
| laravel/framework | MIT | Application framework |
| livewire/livewire | MIT | Interactive components (Alpine.js is bundled, MIT) |
| spatie/laravel-permission | MIT | Roles and permissions |
| symfony/html-sanitizer | MIT | Cleaning rich text on the server |
| openspout/openspout | MIT | Reading and writing Excel files |
| phpmailer/phpmailer | LGPL-2.1 | Sending mail over SMTP |
| firebase/php-jwt | BSD-3-Clause | Checking OpenID Connect ID tokens |
| predis/predis | MIT | Optional Redis client |

## JavaScript and CSS (npm, bundled by Vite)

| Package | Licence | Used for |
|---|---|---|
| @tiptap/core, @tiptap/starter-kit, @tiptap/extension-* (with ProseMirror) | MIT | The rich-text editor for papers and questions (`resources/js/editor.js`). Only the free, MIT-licensed extensions are used. |
| katex | MIT | Rendering mathematical formulae |
| chart.js | MIT | Dashboard and report charts |
| tailwindcss | MIT | Styling (build time) |
| @fontsource-variable/inter, @fontsource/poppins, @fontsource/noto-nastaliq-urdu | SIL Open Font License 1.1 | Fonts served with the application |
| @mediapipe/tasks-vision | Apache-2.0 | On-device face, head-angle and object detection for the identity-photo check and optional camera monitoring (`resources/js/workers/vision.worker.js`). Its WebAssembly runtime is copied to `public/vendor/mediapipe/wasm/` at build time by `scripts/copy-mediapipe.js`. |

### Machine-learning models (served from `public/vendor/mediapipe/models/`)

| File | Model | Source | Licence | SHA-256 |
|---|---|---|---|---|
| `blaze_face_short_range.tflite` (225 KB) | BlazeFace short-range face detector, float16 | `https://storage.googleapis.com/mediapipe-models/face_detector/blaze_face_short_range/float16/1/` | Apache-2.0 (MediaPipe model card) | `b4578f35940bf5a1a655214a1cce5cab13eba73c1297cd78e1a04c2380b0152f` |
| `face_landmarker.task` (3.6 MB) | Face Landmarker (face detector and 478-point face mesh; the blendshape model it contains is not used), float16 | `https://storage.googleapis.com/mediapipe-models/face_landmarker/face_landmarker/float16/1/` | Apache-2.0 (MediaPipe model card) | `64184e229b263107bc2b804c6625db1341ff2bb731874b0bcc2fe6544e0bc9ff` |
| `efficientdet_lite0.tflite` (4.4 MB) | EfficientDet-Lite0 object detector (COCO labels), int8 | `https://storage.googleapis.com/mediapipe-models/object_detector/efficientdet_lite0/int8/1/` | Apache-2.0 (MediaPipe model card) | `0720bf247bd76e6594ea28fa9c6f7c5242be774818997dbbeffc4da460c723bb` |

**MediaPipe usage metrics.** MediaPipe Tasks normally sends usage metrics to Google (see `node_modules/@mediapipe/tasks-vision/NOTICE`) and has no option to switch this off. In this project MediaPipe runs only inside a Web Worker whose `fetch` and `XMLHttpRequest` refuse every other origin (`resources/js/workers/network-guard.js`), so no metrics leave the browser. Keep it that way when updating the package.

Build tools (vite, laravel-vite-plugin, concurrently) are MIT-licensed and are not shipped at runtime.

## Notes for people who redistribute the system

- Under GPL-2.0-or-later, anyone who offers a modified copy to others must offer its source code under the same licence. Running the system on your own server for your own examinations has no such obligation.
- **The question editor was previously CKEditor 5** (GPL or commercial). It was replaced by TipTap (MIT). No runtime dependency now requires the GPL, so the project's licence is a free choice of its maintainers.
- **Apache-2.0 components** (MediaPipe and its models) are compatible with GPL version 3 but not with GPL version 2 alone. Because this project is GPL-2.0-*or-later*, copies that include them are distributed under the terms of GPL-3.0. Keep Apache's `NOTICE` texts with redistributed copies.
- **Dashboard charts previously used ApexCharts.** It was removed because its free licence excludes organisations with annual revenue of US$2 million or more. Do not add dependencies whose licence limits who may use them.

To check the licences of the installed packages:

```bash
composer licenses
npx license-checker --summary    # or inspect node_modules/<package>/package.json
```
