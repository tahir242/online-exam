# Installation

## Requirements

- PHP 8.3 or newer with the extensions `pdo_mysql`, `mbstring`, `openssl`, `gd`, `zip`, `xml`, `fileinfo`, `intl` and `curl`. `exif` is recommended so that photos taken on phones are rotated correctly.
- MariaDB 10.6+ or MySQL 8.
- Composer 2.
- Node 20+ to build the front-end assets. Node is not needed at runtime.
- A web server that runs PHP 8.3+: Apache with PHP-FPM or FastCGI, or nginx with PHP-FPM.
- Optional: Redis for cache, queue and sessions.

## Steps

```bash
git clone https://github.com/tahir242/online-exam.git && cd online-exam
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env
php artisan key:generate
```

Edit `.env`. At minimum set `APP_URL`, `APP_ORGANIZATION`, `APP_DISPLAY_TIMEZONE` and the `DB_*` values (see [configuration.md](configuration.md)). Create an empty database and a user with rights only on that database:

```sql
CREATE DATABASE online_exam CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'online_exam'@'localhost' IDENTIFIED BY '<a long random password>';
GRANT ALL PRIVILEGES ON online_exam.* TO 'online_exam'@'localhost';
```

Then run the installer:

```bash
php artisan app:install
```

The installer:

1. Checks the PHP version and extensions, `APP_KEY`, writable directories, the database connection, and that `APP_DEBUG` is off in production.
2. Runs the migrations. It never drops or empties tables.
3. Creates the roles and permissions.
4. Asks for the first super administrator's username, name, e-mail and password. Passwords must have at least 8 characters, including letters and numbers. In a non-interactive shell it generates a temporary password, prints it once, and requires the user to change it at first sign-in. When a super administrator already exists, no account is created.

The installer has no default accounts and no default passwords. Add `--demo` on a development machine to load demonstration data.

Next, set up the web server and the background processes described in [deployment.md](deployment.md).

## After installing

1. Sign in as the super administrator.
2. Under **Settings**, enter the organisation name and branding, and set up mail.
3. Under **Academic**, create the academic session, courses and groups. Then add students one at a time or by importing a list, and enroll them.
4. Under **Centres**, add the examination centres and their rooms.
5. Create staff accounts and give each one a role.
