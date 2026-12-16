# Architecture

The system is a single Laravel 13 application. Pages are rendered on the server with Blade; Livewire 4 and Alpine add interactivity; styling uses Tailwind CSS 4 design tokens. There is no separate single-page application or API service, which keeps the system small enough for a small team to run.

## Code layout

| Path | Contents |
|---|---|
| `app/Services/Papers` | `PaperService` (create, update, workflow, new versions, copies, statistics), `QuestionService` (save, duplicate, reorder, move, copy), `PaperValidator` (readiness checks), `PaperWorkbook` and `PaperImportService` (Excel) |
| `app/Livewire/Papers` | The question list (drag-and-drop ordering, sections, copying) and the question editor |
| `app/Services/Exam` | `ExamDeliveryService` (eligibility, start, the frozen question set, autosave, submission), `ResultService` (scoring, marking, result workflow, publication), `RegistrationService` (registration and seat allocation) |
| `app/Services/Transfer` | The Excel import pipeline for users and registrations |
| `app/Services/Monitoring` | The cached live snapshot for each examination |
| `app/Services/Reports` | Reports and item analysis |
| `app/Policies`, `app/Support/Permissions.php` | Authorisation: roles map to permissions, and policies check them per record |
| `app/Support/RichText.php` | The HTML allow-list for rich content (symfony/html-sanitizer) |
| `app/Services/SettingsService.php`, `RuntimeConfigurator.php` | Settings stored in the database, encrypted secrets, runtime mail, Redis and single sign-on configuration |
| `resources/js` | `app.js` (shared helpers), `editor.js` (the TipTap editor, loaded only on editing pages), `math.js` (KaTeX, loaded only when a formula is present), `exam.js` (the candidate's examination client), `charts.js` |

## Papers

Every question belongs to one paper, and staff work on a paper as a whole. They create the paper, add sections and questions, preview it, check its readiness, then submit it for review. A reviewer approves the paper or returns it with a comment. Approved papers are locked. Changing one creates a new version (same code, `version + 1`), so every examination keeps pointing at the exact questions it delivered. Questions are re-used by copying them to another paper (one question, a selection, or the whole paper). There is no shared question bank, so editing one paper can never change another.

Rich content (question text, options, model answers, explanations, instructions) is written in a TipTap editor (ProseMirror) and cleaned on the server with an allow-list before it is saved. It is cleaned again when shown. Images uploaded in the editor are re-encoded, stored privately and served through an authorised route. Formulae are written as LaTeX (`\( … \)`) and rendered with KaTeX in the browser.

## Examination integrity

- **Server time decides.** The deadline is fixed when an attempt starts (`deadline_at`); the browser only shows a countdown. Saves that arrive after the deadline plus a short grace period are refused. The scheduler submits expired attempts every minute.
- **Every answer is written to the database** as one small update, guarded by a revision number so that a delayed request cannot overwrite a newer answer. The browser also keeps an unsent-answer backup and retries with back-off. Redis is never the only copy of an answer.
- **Answer keys never reach the candidate.** The examination payload contains only question and option IDs and text. Scoring happens on the server. Results and answer scripts are shown only after publication (`ResultService::visibleToStudent`).
- **The question set is frozen per attempt** (`attempt_questions`, including the shuffled option order).
- **Browser activity** (switching tabs, leaving the window or full screen) is recorded as information for invigilators, not as proof; a web page cannot lock down a computer. Automatic consequences happen only when an examination's policy sets them. Animations are switched off on the examination screen.

## On-device vision

The identity-photo check and the optional camera monitoring use MediaPipe Tasks Vision (`@mediapipe/tasks-vision`) with three small models served by the application itself (`public/vendor/mediapipe/`).

- **Analysis stays in the browser.** Frames and photos are analysed in a Web Worker (`resources/js/workers/vision.worker.js`); only face counts, boxes, object labels and head angles come back to the page (never landmarks or images). The worker refuses every request to another origin (`network-guard.js`), which also stops MediaPipe's usage metrics, and drops MediaPipe's routine console logging (`quiet-logs.js`). The only image ever uploaded is an evidence photo (below), on examinations that enable it.
- **Loaded only when needed.** `resources/js/vision.js` is imported on demand; pages without the photo form or a camera-monitored examination download none of it. The WebAssembly runtime is about 15 MB and is cached by the browser.
- **Photo check** (`photoCheck` in `resources/js/app.js`): no face, several faces, or a small or off-centre face produce a warning, with a face-centred crop offered. Staff can always upload the original; the server-side checks are unchanged.
- **Camera monitoring** (`resources/js/exam-camera.js`) analyses one frame every two seconds. It reports `camera_no_face` or `camera_multiple_faces` after five seconds, `camera_looking_away` (when enabled) after eight seconds, `camera_restored` with the duration, `camera_object` (phone, book or laptop, at most once per 30 s per label, when enabled), and `camera_on` or `camera_unavailable`. These events are in `AttemptActivityEvent::CAMERA_TYPES`, separate from `VIOLATION_TYPES`. By default they are only shown to invigilators. Two examination settings change that, in `ExamDeliveryService::recordActivity`: `camera_counts_as_violation` adds every counted alert (`CAMERA_COUNTED`: no face, several faces, looking away, object; never camera off) to the violation count and the activity policy, and `camera_max_alerts` submits the attempt (reason `camera_alerts`) after that many alerts. The candidate is warned on screen at each counted alert. Either setting makes the camera required (`Exam::cameraRequired()`): the start form needs `camera_ready`, set by the camera test once it has seen the candidate, and on the examination screen a camera-off state covers the questions until the camera is back.
- **Evidence photos** (`camera_evidence`). At an alert with a picture (`CAMERA_EVIDENCE`: no face, several faces, looking away, object) the browser keeps the frame; when the server's reply to the event says `evidence: true`, it uploads that JPEG to `attempt.snapshot`. The server accepts it only for a matching alert of that attempt from the last two minutes (also after that alert ended the attempt), at most `EXAM_CAMERA_EVIDENCE_MAX` per attempt, re-encodes it (removing metadata) and stores it on the private `local` disk under `camera-evidence/{exam}/{attempt}/` with its SHA-256 (`CameraSnapshot`). Staff who may monitor the attempt view it through `monitoring.snapshot` (every view audit-logged) and confirm it, which creates an incident and keeps the photo, or dismiss it, which deletes the photo. Candidates are never shown the photos or their review. `exams:prune-camera-evidence` (daily) deletes photos `EXAM_CAMERA_EVIDENCE_DAYS` after the examination ends unless confirmed into an incident, and removes files left by deleted examinations.
- **Looking away** (`camera_detect_looking_away`). With exactly one face in view, the Face Landmarker gives 3D face landmarks, from which the worker computes the head's turn (eye line) and tilt (forehead–chin line). The first five such frames set the candidate's usual position (median), which then follows slow posture changes; the alert (`direction`: sideways, down or up) is raised when the head stays more than 30° to the side or 25° down or up from it for eight seconds. Looking down within four seconds of a key press counts as typing and is ignored.
- **Limits.** Detection is approximate (lighting, camera angle, glasses), and it is not identity verification: no face recognition is done and none should be added with these models. The detector is also fooled by a covered or fake camera feed, and a tampered browser can withhold events and photos. Treat alerts as prompts for an invigilator to look; with evidence photos, a person decides from the picture.

## Live monitoring

Presence is a cache entry per attempt, written by heartbeats. The monitoring screen reads one cached snapshot per examination, rebuilt at most every few seconds from a few aggregate queries. Livewire refreshes it only while the browser tab is visible. The cost therefore grows with the number of monitoring screens, not with candidates × viewers. Identity photos help invigilators check who is sitting the examination. For camera-monitored examinations each writing candidate also shows a camera state (on, no face, several faces, looking away, off).

## Results

**What is scored.** Choosing an answer marks the question *for review*; the candidate saves it with *Save & Next* or *Save All Reviewed*. Only saved answers are scored: an answer still marked for review when the attempt is submitted (by the candidate, on time-out or by the system) scores 0 and cannot be marked by an examiner (`AttemptQuestion::isScorable`). Staff still see such answers, labelled "marked for review, not saved".

`Pending → Evaluating → Under review → (Verified) → Approved → Published`, plus `Withheld` and re-opening. Each step needs its own permission. Each examination sets how results are published: manually, at a scheduled time, or instantly (only when nothing needs manual marking). A published result gets a verification code that is printed on the result statement and can be checked by anyone at `/verify`. That page shows published results only.

## Errors

When `APP_DEBUG=false`, errors are shown on plain pages that do not use the database or the session. If the database cannot be reached, users get HTTP 503 with `Retry-After` (`App\Support\DatabaseErrors` and `bootstrap/app.php`) and the examination client gets JSON telling it to retry. Details go to the log only.

## Security

- No self-registration. Accounts come from administrators, imports, or single sign-on if it is switched on (creating unknown users is off by default). OIDC ID tokens are checked against the provider's keys, issuer, audience, expiry and nonce.
- Passwords use bcrypt. There are no default accounts.
- Secret settings are encrypted at rest and never sent back to the browser.
- Identity photos, editor images, attachments and imports are stored outside the web root and served only after an authorisation check, with `Cache-Control: private`.
- The maintenance page for the super administrator runs only an allow-list of Artisan commands, and every run is audited. There is no shell access.
- Sensitive actions (exports, answer-key access, result changes, profile changes) are written to the audit log, with sensitive values masked.

## Scalability

The design choices are aimed at thousands of candidates sitting at once:

- single-row answer updates with revision guards;
- presence kept in the cache;
- cached monitoring snapshots;
- evaluation run on the queue;
- rate-limited examination endpoints;
- indexes on the main access paths;
- optional Redis.

No load test has been run yet, so no capacity figure is claimed.

These scenarios are suggested before the first large examination (for example with k6 against a staging copy):

1. 2,000 candidates sign in within five minutes.
2. 2,000 candidates start the same examination within two minutes.
3. Every candidate saves every 20–30 seconds for an hour.
4. Most candidates submit in the last minute.
5. 20 monitoring screens are open during scenario 3.
