# Online Examination System

[![CI](https://github.com/tahir242/online-exam/actions/workflows/ci.yml/badge.svg)](https://github.com/tahir242/online-exam/actions/workflows/ci.yml)
[![License: GPL v2+](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](LICENSE)
[![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-777BB4.svg)](https://www.php.net/)
[![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20.svg)](https://laravel.com/)
[![Contributor Covenant](https://img.shields.io/badge/Contributor%20Covenant-2.1-4baaaa.svg)](CODE_OF_CONDUCT.md)

**A free, self-hosted examination platform for schools, colleges, universities and testing centres** — paper authoring with review and versioning, scheduling across centres, secure exam delivery, live invigilation, marking and verifiable results.

> **Status:** early public release (`0.x`). It is used in development and testing; expect changes between minor versions. See the [changelog](CHANGELOG.md).

![Candidate exam screen with question navigator and timer](public/images/exam-help/overview.png)

[Features](#features) · [Quick start](#quick-start-development) · [Documentation](#documentation) · [Contributing](#contributing) · [Roadmap](https://github.com/tahir242/online-exam/issues)

An open-source system for running online and on-site examinations. Staff write papers and add questions to them, take the papers through review and approval, schedule examinations at one or more centres, register and seat candidates, monitor examinations live, mark answers and publish results that anyone can verify.

**Papers are at the centre of the system.** Every question belongs to one paper. A paper moves through *Draft → Under review → Approved → Archived*. Only a draft paper that no candidate has seen can be edited; any other change makes a new version, so a delivered paper never changes.

- **Stack:** Laravel 13, PHP 8.4+, MariaDB 10.6+ or MySQL 8, Blade with Livewire 4 and Alpine, Tailwind CSS 4, Vite, TipTap and KaTeX for questions, OpenSpout for Excel files. Redis and OpenID Connect sign-in are optional.
- **Roles:** super administrator, administrator, coordinator, examiner, invigilator and student. Permissions can be changed per role.
- **Licence:** GPL-2.0-or-later (see [LICENSE](LICENSE) and [third-party notices](docs/third-party.md)).

## Features

| Area | What it does |
|---|---|
| Papers | Sections, MCQs (single or multiple answers, options A–D plus more), short and long answers, rich text with images and formulae, reordering by drag and drop, duplication, copying questions between papers, previews, mark checks, review comments, versions |
| Excel | Import a paper from a workbook with a preview first (append or replace; duplicates skipped or kept), and export questions, marks, answer keys or a complete re-importable workbook. Answer keys go only to staff with the *answer keys* permission. |
| Academic records | Courses, academic sessions, groups, student profiles and enrollments with their history; enroll students one at a time, by pasting a list or by promoting a whole group |
| Centres | Centres with rooms, seat capacities and staff; an examination can run at several centres |
| Examinations | Scheduling, eligibility, candidate registration (one student, a course or an import), automatic seat allocation, attendance lists |
| Delivery | Server-side timing, autosave with retries, offline protection, full-screen and tab-switch policies, accessible keyboard navigation |
| Monitoring | Live view per examination with identity photos, presence, progress, flags and incidents; optional on-device camera monitoring (no face / several faces / looking away / phone seen) that never sends video, with optional evidence photos reviewed by invigilators and an optional camera violation policy |
| Identity photos | On-device face check on upload, with a suggested face-centred crop |
| Results | Automatic scoring of MCQs, manual marking with history, review → approval → publication, printable result statements with a verification code checked at `/verify` |

## Quick start (development)

Requires PHP 8.4+, Composer, Node 20+ and an empty MariaDB/MySQL database.

```bash
composer install
npm install
cp .env.example .env          # then set APP_URL and DB_* (Windows: copy .env.example .env)
php artisan key:generate
php artisan app:install --demo
npm run dev
php artisan serve
```

`app:install` checks the environment, runs the migrations, creates the roles and asks for the first super administrator. With `--demo` it also loads demonstration data (it refuses to do this when `APP_ENV=production`). The demo accounts are listed at the top of `database/seeders/DemoDataSeeder.php`.

In another terminal run `php artisan queue:work` and `php artisan schedule:work`.

### With Docker

Needs only Docker with Compose. This starts the application with demonstration data, its database, the queue worker and the scheduler at <http://localhost:8000>:

```bash
docker compose up --build
```

`docker compose down --volumes` stops it and deletes its data. The containers are for development and demonstration, not production.

## Documentation

| Document | Contents |
|---|---|
| [docs/installation.md](docs/installation.md) | Requirements and first installation |
| [docs/configuration.md](docs/configuration.md) | Every `.env` setting and the settings in the web interface |
| [docs/deployment.md](docs/deployment.md) | Web server, background processes, updates and backups |
| [docs/database.md](docs/database.md) | Database design and its main rules |
| [docs/architecture.md](docs/architecture.md) | Structure of the code, examination integrity and monitoring |
| [docs/paper-workbook.md](docs/paper-workbook.md) | The Excel format for importing and exporting papers |
| [docs/responsible-ai.md](docs/responsible-ai.md) | How generative AI is used, human oversight, records and the EU AI Act |
| [docs/third-party.md](docs/third-party.md) | Libraries used and their licences |
| [docs/archiving.md](docs/archiving.md) | Long-term preservation: GitHub Archive Program, Software Heritage, Internet Archive |
| [CONTRIBUTING.md](CONTRIBUTING.md) · [SECURITY.md](SECURITY.md) · [SUPPORT.md](SUPPORT.md) | How to contribute, report a vulnerability or get help |

## Tests

Create an empty test database named `online_exam_test` (see `phpunit.xml`; set `DB_USERNAME`/`DB_PASSWORD` in your environment if they differ from `.env`), then run:

```bash
php artisan test              # unit + feature tests
vendor/bin/pint --test        # code style
```

Or run the tests with Docker, with no PHP or database of your own: `docker compose run --build --rm test`.

Unit tests in `tests/Unit` need no database. `tests/Feature/RouteSmokeTest.php` opens every page as every role against the demo data.

## Useful commands

| Command | Purpose |
|---|---|
| `php artisan app:install` | First installation (safe to re-run; it never deletes data) |
| `php artisan app:create-admin` | Add another super administrator |
| `php artisan exams:finalize` | Submit expired attempts, evaluate answers and publish scheduled results. The scheduler runs it every minute. |

## Contributing

Contributions of all sizes are welcome — code, documentation, translations, testing and bug reports.

- New here? Look for issues labelled [`good first issue`](https://github.com/tahir242/online-exam/labels/good%20first%20issue) or [`help wanted`](https://github.com/tahir242/online-exam/labels/help%20wanted).
- Read [CONTRIBUTING.md](CONTRIBUTING.md) and the [Code of Conduct](CODE_OF_CONDUCT.md).
- Questions go to [Discussions](https://github.com/tahir242/online-exam/discussions); vulnerabilities go through [SECURITY.md](SECURITY.md).

## Versioning and releases

The project follows [Semantic Versioning](https://semver.org/). Every release is a `vX.Y.Z` tag; the [Release workflow](.github/workflows/release.yml) builds a ready-to-deploy zip (Composer dependencies and compiled assets included) with a SHA-256 checksum, and the notes come from [CHANGELOG.md](CHANGELOG.md).

## Licence

GPL-2.0-or-later. See [LICENSE](LICENSE). If you use the project in research, GitHub's *Cite this repository* button uses [CITATION.cff](CITATION.cff).
