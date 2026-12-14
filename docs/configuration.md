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
| Single sign-on | OpenID Connect issuer, client ID and secret, claim mapping, and whether unknown users may be created (off by default) |

## Roles and permissions

The roles and their default permissions are defined in `app/Support/Permissions.php` and created by `RolesAndPermissionsSeeder`. Administrators can change the permissions of each role under **Users → Roles**. The super administrator and student roles are protected.
