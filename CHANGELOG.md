# Changelog

All notable changes to this project are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).
While the version is `0.x`, minor releases may contain breaking changes; they are always listed under **Changed** or **Removed**.

## [Unreleased]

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
