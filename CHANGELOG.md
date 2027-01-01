# Changelog

All notable changes to this project are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).
While the version is `0.x`, minor releases may contain breaking changes; they are always listed under **Changed** or **Removed**.

## [Unreleased]

## [0.5.1] - 2027-01-01

### Security
- Livewire updated to 4.4.14 (GHSA-cj62-77f8-5j8p, critical: remote code execution through paginated components).
- email-validator updated to 4.0.7 (GHSA-gqww-hx7q-rvqm: SMTP command injection; GHSA-8fc8-4g95-gg3h: high CPU use on long domain labels).
- OpenSpout updated to 5.21.0 (GHSA-pq3h-25qj-3r5g, GHSA-7g7f-p94m-g5hm, GHSA-2fvc-2hc6-3v92: crafted XLSX and ODS files could exhaust memory or CPU).
- PHPMailer updated to 7.5.3 (GHSA-p23h-7qxh-jj2j: endless loop with some character sets) and Predis to 3.9.0 (GHSA-76pm-m236-89rf: replies on persistent connections could leak between requests).
- Laravel updated to 13.49.0, with league/commonmark 2.12.0 (GHSA-5gh6-chcf-gvwv) and Carbon 3.17.0 (GHSA-5cvh-686p-h46c, GHSA-3hfg-7jjg-93f8): denial of service through crafted text.
- ws updated to 8.23.4 (GHSA-rx28-c24h-x234, GHSA-w7p6-25gg-jppr, GHSA-8862-65x6-997w, GHSA-25qv-j4h4-x525: denial of service). It is used only by a development tool and is not part of the release zip.

## [0.5.0] - 2026-12-26

### Added
- Docker Compose set-up for development and demonstration (`docker compose up --build`) and for running the tests (`docker compose run --build --rm test`).

### Changed
- Single sign-on no longer links existing accounts by username unless *Also link by username* is turned on. **Upgrading:** accounts that are already linked keep working. If your provider's administrators assign the usernames, turn the setting on under Settings → Single sign-on. To review earlier links, look for `auth.oidc_linked` in the audit log.

### Fixed
- `php artisan app:install` no longer stops with "There is no role named `super-admin`" on an empty database.
- GitHub source archives include `.github`, so the CI and Dependabot configuration is no longer missing from them.

### Security
- Single sign-on links an existing account by username only when the new setting *Also link by username* is on (off by default). A provider that lets people choose their username could otherwise give them someone else's account, including an administrator's.
- OpenSpout updated to 5.16.2 (GHSA-84qc-g7hh-cwgg: a crafted XLSX or ODS file could exhaust memory) and league/commonmark to 2.11.2 (GHSA-3jp3-hwvj-8g9p: crafted Markdown could exhaust memory).
- Predis updated to 3.8.2 (GHSA-694h-p8j6-pw4j: TLS settings were not applied to discovered cluster and replication nodes).

## [0.4.0] - 2026-12-21

### Added
- AI providers (Settings → AI): Ollama, OpenAI, Anthropic, Gemini and Grok, each with a base URL, encrypted API key, default model, timeout, on/off switch and connection test. All providers and both features are off by default. Further providers need one adapter class and an entry in `config/ai.php`.
- Generate papers with AI: describe the paper in your own words and the setup (title, time, sections, question types, counts, marks, difficulty, questions per topic) is filled in for checking. Numbers the instructions do not state are pointed out, total marks are calculated, and a setup that no longer matches changed instructions must be updated or confirmed. A help button offers a template and an example for the instructions. Questions are generated in the background, checked against the requested structure and reviewed by the author, who adds the chosen ones to a new or existing draft paper. Papers still need the normal review and approval.
- Suggested marks for written answers, with confidence, rationale and marks per criterion. Suggestions never change a score: an examiner accepts, changes or dismisses them. Each criterion quotes the answer; marks whose quotation is not in the answer are flagged, for example when a candidate writes instructions to the AI. The candidate's name, username and registration number are not sent to the provider.

### Changed
- **Upgrading:** run `php artisan migrate` (one new migration, which also adds the AI providers) and restart the queue worker. Generation and suggested marks need a running worker; Settings → AI warns when none is processing the requests.

### Security
- Guzzle updated to 8.8.1 (GHSA-jxpx-53gf-mvvw: the `Proxy` request header could be used as the HTTP proxy on CLI application servers).

## [0.3.0] - 2026-12-16

### Added
- Optional "looking away" camera alert per examination: raised when the candidate's head stays turned to the side, down or up for about 8 seconds compared with their own usual position (head angle from MediaPipe Face Landmarker, computed in the browser). Looking at the keyboard while typing is ignored. Works with evidence photos like the other alerts.
- Camera consent: camera-monitored examinations show a notice on the start page (the picture is checked on the candidate's computer only; no video is recorded, sent or stored; which photos are saved, who sees them and when they are deleted; what raises an alert). The camera test and the start need the candidate's agreement, which is recorded on their timeline.
- Invigilators can reopen an attempt that was submitted (for example by mistake) or submitted automatically, before any examiner marking or result review. Saved answers are kept, automatic marks are cleared, extra minutes can be given, and an incident is recorded.

### Changed
- **Upgrading:** run `php artisan migrate` (two new migrations). The second removes the per-examination settings "Count camera alerts as violations" and "Submit after N camera alerts" (columns `camera_counts_as_violation` and `camera_max_alerts`); review the activity settings of camera-monitored examinations afterwards.
- Camera alerts are now ordinary activity events: no face, more than one face, looking away and objects count toward the examination's *Warn candidate after*, *Action after* and *Action* settings, like tab switches.
- Camera monitoring now requires a working camera: candidates can start only after the camera test sees them, and if the camera goes off the examination screen is covered until it is back. Camera off is never counted and never submits an attempt (before, a denied camera could end an examination).
- The exam form puts browser activity and camera settings in one *Monitoring* section: what is watched, then what happens.
- The candidate's monitoring page shows the timeline (newest first), incidents and camera evidence in tabs, with paging. Evidence photos appear as thumbnails, newest first, filtered by review state. Seeing thumbnails is audit-logged once an hour per person and photo; opening a full photo is logged every time.
- Releases are marked as pre-releases only when the tag has a suffix (for example `v1.2.0-rc.1`); `v0.x` versions are full releases.

### Fixed
- The evidence photo viewer showed the previous photo under the next alert's details while the next photo loaded, and changed size while loading.
- Reopening an attempt now checks the marking and result rules again after locking the attempt, so a mark saved at the same moment blocks it.
- Camera options left out of an examination update are saved as off.

### Security
- Symfony components updated to 8.2.2 (CVE-2026-149619, CVE-2026-149620 and CVE-2026-149621 in `symfony/routing`, and other advisories for 8.2.1).

## [0.2.0] - 2026-12-16

### Added
- On-device identity-photo check: warns when an uploaded photo has no face, several faces, or a small or off-centre face, and offers a face-centred crop. Advisory; staff can upload the original.
- Optional camera monitoring per examination: no face, several faces, camera off and (optionally) phone, book or laptop seen are shown to invigilators. Detection runs in the browser with MediaPipe.
- Optional camera evidence photos: one still photo per camera alert, stored privately with its SHA-256, reviewed by invigilators (confirm into an incident or dismiss and delete; never shown to candidates), and deleted after `EXAM_CAMERA_EVIDENCE_DAYS` (default 30) by the scheduled `exams:prune-camera-evidence`.
- Live monitoring shows how many camera photos wait for review, per candidate and in total; a candidate's page lists them compactly and opens each in a viewer (keyboard ← → and Esc) to confirm or dismiss.
- Optional camera policy per examination: count camera alerts as violations, and/or submit the attempt after a number of camera alerts (submission reason `camera_alerts`). Off by default; candidates are told on the instructions page and warned at each alert.

### Changed
- **Upgrading:** run `php artisan migrate` (two new migrations); on nginx, serve `.wasm` files as `application/wasm` (see `docs/deployment.md`). Make sure the scheduler runs, for `exams:prune-camera-evidence`.
- The candidate's submitted page no longer shows why an attempt was submitted (other than time running out) or any violation details.
- Staff pages show readable submission reasons (for example "camera alert limit reached"); the attempt statistic "Browser events" is now "Violations".
- Releases request Software Heritage archiving.
- Dependencies updated: PHPUnit 13.5, Livewire 4.4.12, symfony/html-sanitizer 8.2.1, spatie/laravel-permission 8.6.1, firebase/php-jwt 7.3.0, Vite 8.4.2, and GitHub Actions (checkout v7, cache v6, setup-node v7).

### Fixed
- Identity-photo check: the form was not submitted after the check (`this.$el.submit is not a function`).
- Apache served `.wasm` files without the `application/wasm` type, so browsers fell back to slower WebAssembly loading; `public/.htaccess` now sets it.

### Security
- MediaPipe runs in a Web Worker that blocks requests to other origins, so its built-in usage metrics are never sent.
- Every view of a camera evidence photo is written to the audit log; photos are served with `Cache-Control: private, no-store`.

## [0.1.0] - 2026-12-14

First public release.

### Added
- Papers with sections, MCQ (single/multiple answer), short and long questions, rich text, images and KaTeX formulae.
- Paper workflow: Draft → Under review → Approved → Archived, with versions so a delivered paper never changes.
- Excel import/export of papers with preview, plus user and registration imports.
- Academic records: courses, sessions, groups, student profiles and enrollments.
- Examination centres with rooms, seat capacity and automatic seat allocation.
- Exam delivery with server-side timing, autosave, offline protection and full-screen/tab-switch policies.
- Live monitoring with presence, progress, flags and incidents.
- Automatic MCQ scoring, manual marking, result approval/publication and public result verification at `/verify`.
- Roles (super administrator, administrator, coordinator, examiner, invigilator, student) with editable permissions.
- Optional OpenID Connect sign-in and Redis.
- `app:install` and `app:create-admin` commands.
- Community health files, issue/PR templates, CI and release workflows.

[Unreleased]: https://github.com/tahir242/online-exam/compare/v0.5.1...HEAD
[0.5.1]: https://github.com/tahir242/online-exam/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/tahir242/online-exam/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/tahir242/online-exam/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/tahir242/online-exam/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/tahir242/online-exam/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/tahir242/online-exam/releases/tag/v0.1.0
