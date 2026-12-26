# Configuration

Configuration comes from two places:

1. **`.env`** holds installation settings: the database, the URL, mail transport defaults and the brand defaults. Copy `.env.example` and fill it in. Never commit `.env`.
2. **Settings in the web interface** (super administrator → *Settings*) hold the organisation name, branding, examination defaults, mail, Redis and single sign-on. They are stored in the `settings` table and take precedence over `.env`. Secret values (SMTP password, Redis password, OIDC client secret) are encrypted with `APP_KEY` and are never sent back to the browser.

## `.env` reference

| Key | Default | Purpose |
|---|---|---|
| `APP_NAME` | `Online Examination` | Product name in titles, e-mails and the web app manifest |
| `APP_ENV` | `production` | Use `local` for development. `production` blocks demo data and requires `APP_DEBUG=false`. |
| `APP_DEBUG` | `false` | Must be `false` in production. When it is `false`, users see friendly error pages and never a stack trace. |
| `APP_URL` | — | The public URL, for example `https://exams.example.org` |
| `APP_KEY` | — | Created by `php artisan key:generate`. Changing it makes encrypted settings unreadable. |
| `APP_ORGANIZATION` | empty | The organisation printed on result statements and e-mails. It can be changed in Settings. |
| `APP_DISPLAY_TIMEZONE` | `UTC` | The time zone used to show and enter dates. Data is always stored in UTC. |
| `BRAND_COLOR_*` | neutral blue | Default colours (`PRIMARY`, `PRIMARY_DARK`, `SECONDARY`, `ACCENT`, `SIDEBAR`, `HEADER`). They can be changed in Settings → Branding. |
| `DB_*` | — | The database connection (`DB_CONNECTION=mysql` works for MariaDB too) |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | `database` | Redis can be switched on later in Settings |
| `SESSION_SECURE_COOKIE` | — | Set it to `true` when the site is served over HTTPS |
| `MAIL_*` | `log` | The default mail transport. SMTP can be set in Settings. |
| `EXAM_DEFAULT_DURATION` | `60` | Default duration in minutes for new papers |
| `EXAM_HEARTBEAT_SECONDS` | `30` | How often the exam client reports presence |
| `EXAM_SAVE_GRACE_SECONDS` | `10` | Seconds after the deadline in which in-flight answers are still accepted |
| `MEDIA_MAX_UPLOAD_KB` | `5120` | The largest image accepted by the question editor |
| `MEDIA_MAX_WIDTH` | `1600` | Editor images are resized to at most this width and re-encoded |
| `TRUSTED_PROXIES` | `127.0.0.1` | The addresses of reverse proxies whose `X-Forwarded-*` headers are trusted |

Run `php artisan optimize` after changing `.env` in production. It caches the configuration, so later `.env` changes need the command again.

## Settings in the web interface

| Group | Contents |
|---|---|
| General | Application name, organisation, time zone, date and time formats, page size, maintenance mode and message, session time-out |
| Branding | Logo, sign-in logo and background, favicon, colours, custom CSS (sanitised) |
| Examinations | Heartbeat interval, default duration, default instructions, the warning shown when a candidate leaves the window |
| Mail | SMTP host, port, encryption, user and password, sender, e-mail templates, with a test button |
| Redis | Host, port and password, with a test button. Choose whether Redis serves the cache, queue and sessions; the database drivers are used again if Redis is unreachable. |
| Single sign-on | OpenID Connect issuer, client ID and secret, claim mapping, whether existing accounts are linked by e-mail (on by default) or also by username (off by default; only for providers whose administrators assign usernames), and whether unknown users may be created (off by default) |

## Examination settings: camera monitoring

In each examination's form, under *Monitoring*:

| Setting | Default | Effect |
|---|---|---|
| Use the candidate's camera | Off | The start page shows a camera notice (checked on the computer only, no video recorded or stored, which photos are saved if evidence is on, what raises an alert). Candidates must agree to it (recorded on their timeline as "Agreed to camera monitoring") and pass the camera test before they can start; the examination's help panel explains the monitoring. During the examination one frame every two seconds is checked **in the candidate's browser**; invigilators see when no face or more than one face is in view for five seconds, and when the camera is off. No video is sent or stored. |
| Also report a phone, book or laptop | Off | Adds object detection (about every four seconds, on the CPU). Approximate: a clear sighting is reported at once, a weak one only when seen twice in a row. A hint for invigilators only. Needs more processing power on the candidate's computer. |
| Also report looking away from the screen | Off | Alerts when the candidate's head stays turned to the side, down or up for about 8 seconds, compared with their own usual position. Short glances and looking at the keyboard while typing are ignored. Approximate (glasses, a low camera or looking down to think can cause false alerts). Uses one more model (3.6 MB). |
| Save a photo as evidence at each camera alert | Off | One still photo per alert (no face, more than one face, looking away, an object) is uploaded and stored privately. Invigilators of the examination and administrators review each photo on the candidate's monitoring page: **Confirm** records an incident and keeps the photo; **Dismiss** deletes it. Candidates are not shown the photos, and the submitted page does not show violation details. |

Camera alerts (no face, more than one face, and looking away or objects when enabled) are **activity events**, like tab switches: they count toward the same *Warn candidate after*, *Action after* and *Action* settings. Camera off is not an event. Instead, using the camera makes a working camera **required**: the start button unlocks only after the camera test on the start page has seen the candidate, and if the camera goes off during the examination the screen is covered with a "Turn your camera on" message until it is back. The timer keeps running and the invigilator sees "Camera off". Detection makes mistakes (poor light, glasses, a face turned away); choose an action threshold that allows for that, and prefer flagging plus human review to automatic submission.

The help panel inside the examination tells candidates which alerts are used, that they count as activity events, and whether photos are saved. Each alert also shows an on-screen warning. If your rules require informing candidates before they start, do so in the examination's instructions text.

Installation-wide limits for evidence photos, in `.env`:

| Variable | Default | Meaning |
|---|---|---|
| `EXAM_CAMERA_EVIDENCE_DAYS` | 30 | Days after the examination ends before photos are deleted (by the scheduled `exams:prune-camera-evidence`, daily at 02:30). Photos confirmed into an incident are kept with it. |
| `EXAM_CAMERA_EVIDENCE_MAX` | 20 | Most photos stored per attempt. Later alerts are still recorded, without a photo. |

Photos of candidates are personal data. Before enabling evidence photos, agree the retention period, the notice wording and who may view the photos with your data-protection office, and make sure the scheduler runs.

## Roles and permissions

The roles and their default permissions are defined in `app/Support/Permissions.php` and created by `RolesAndPermissionsSeeder`. Administrators can change the permissions of each role under **Users → Roles**. The super administrator and student roles are protected.
