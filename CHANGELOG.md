# Changelog

All notable changes to this project are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).
While the version is `0.x`, minor releases may contain breaking changes; they are always listed under **Changed** or **Removed**.

## [Unreleased]

### Added
- On-device identity-photo check: warns when an uploaded photo has no face, several faces, or a small or off-centre face, and offers a face-centred crop. Advisory; staff can upload the original.
- Optional camera monitoring per examination: no face, several faces, camera off and (optionally) phone, book or laptop seen are shown to invigilators. Detection runs in the browser with MediaPipe.
- Optional camera evidence photos: one still photo per camera alert, stored privately with its SHA-256, reviewed by invigilators (confirm into an incident or dismiss and delete; never shown to candidates), and deleted after `EXAM_CAMERA_EVIDENCE_DAYS` (default 30) by the scheduled `exams:prune-camera-evidence`.
- Optional camera policy per examination: count camera alerts as violations, and/or submit the attempt after a number of camera alerts (submission reason `camera_alerts`). Off by default; candidates are told on the instructions page and warned at each alert.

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

[Unreleased]: https://github.com/tahir242/online-exam/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/tahir242/online-exam/releases/tag/v0.1.0
