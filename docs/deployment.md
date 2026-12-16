# Deployment and operations

Install the application first ([installation.md](installation.md)). This page covers the web server, the background processes, updates and backups.

## Production checklist

- `APP_ENV=production`, `APP_DEBUG=false` and the correct `APP_URL`.
- Serve the site over HTTPS and set `SESSION_SECURE_COOKIE=true`.
- The document root is the `public/` directory only. `storage/`, `.env` and the source code must not be reachable from the web.
- Let the web server write only to `storage/` and `bootstrap/cache/`.
- Give the database user rights on the application database only.
- Run `php artisan optimize` after every deployment.
- Run the scheduler and a queue worker (see below).
- Set up and test backups.

## Web server

### Apache with PHP-FPM

```apache
<VirtualHost *:443>
    ServerName exams.example.org
    DocumentRoot /var/www/online-exam/public
    <Directory /var/www/online-exam/public>
        AllowOverride All
        Require all granted
        Options -Indexes +FollowSymLinks
    </Directory>
    <FilesMatch \.php$>
        SetHandler "proxy:unix:/run/php/php8.4-fpm.sock|fcgi://localhost"
    </FilesMatch>
    # TLS settings omitted
</VirtualHost>
```

### nginx with PHP-FPM

```nginx
server {
    listen 443 ssl http2;
    server_name exams.example.org;
    root /var/www/online-exam/public;
    index index.php;
    client_max_body_size 20m;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }
    location ~ /\.(?!well-known) { deny all; }
}
```

nginx's standard `mime.types` maps `.wasm` to `application/wasm` (since 1.21). On older versions add `types { application/wasm wasm; }`: without it, the on-device vision runtime loads more slowly and browsers log a warning. With Apache, `public/.htaccess` sets the type (it needs `AllowOverride All` and `mod_mime`).

### Windows (Apache with FastCGI)

When Apache already loads an older PHP through `mod_php`, run this site through `mod_fcgid` with PHP 8.4+ only inside its own virtual host:

```apache
Listen 8080
LoadModule fcgid_module modules/mod_fcgid.so
<VirtualHost *:8080>
    DocumentRoot "C:/sites/online-exam/public"
    <Directory "C:/sites/online-exam/public">
        Options -Indexes +FollowSymLinks +ExecCGI
        AllowOverride All
        Require all granted
        AddHandler fcgid-script .php
        FcgidWrapper "C:/php84/php-cgi.exe" .php
    </Directory>
    FcgidMaxRequestLen 20971520
    FcgidIOTimeout 120
</VirtualHost>
```

`php artisan serve` is for development only.

## Background processes (required)

| Process | Purpose | How to run it |
|---|---|---|
| Scheduler | Submits expired attempts, evaluates late answers, publishes scheduled results, cleans up | Every minute: `php artisan schedule:run` (cron on Linux; Task Scheduler on Windows) |
| Queue worker | Evaluates answers after submission, runs large imports, sends e-mail | `php artisan queue:work --tries=3 --max-time=3600`, kept running by systemd or Supervisor (Linux) or NSSM (Windows) |

Linux cron entry:

```cron
* * * * * www-data cd /var/www/online-exam && php artisan schedule:run >> /dev/null 2>&1
```

The *System health* page shows when the scheduler last ran and how many jobs are waiting. After each deployment run `php artisan queue:restart`.

## Redis (optional)

Install Redis. Then, in *Settings → Redis*, enter the connection details, press **Test connection** and choose what Redis should serve. If Redis becomes unreachable, the application uses the database drivers again. Examination answers are always written to the database; Redis only holds the cache, presence data and the queue.

## Deploying an update

```bash
php artisan down --refresh=15
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
npm ci && npm run build
php artisan optimize
php artisan queue:restart
php artisan up
```

Do not deploy while an examination is running.

## When the database is unreachable

With `APP_DEBUG=false`, users get a short "temporarily unavailable" page (HTTP 503 with `Retry-After`), and the examination client gets a JSON reply telling it to retry. Answers waiting in the browser stay queued and are sent again automatically. The error itself is written to `storage/logs`.

## Backups

- **Database:** back it up every night, for example `mysqldump --single-transaction --routines online_exam | gzip > online_exam-$(date +%F).sql.gz`. Keep copies off the server and test a restore regularly.
- **Files:** back up `storage/app/private`. It holds identity photos, question images and attachments, branding files, and import and export files.
- **`.env`:** keep a copy in a password manager or secrets store. Without the same `APP_KEY`, encrypted settings cannot be read.

Backups contain personal data and answer keys, so store them encrypted and restrict who can read them.
