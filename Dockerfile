# Development, demonstration and test image. It is not hardened for production: see docs/deployment.md.
FROM php:8.4-cli AS php
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip libfreetype-dev libicu-dev libjpeg62-turbo-dev libpng-dev libwebp-dev libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" exif gd intl pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader

FROM node:22-slim AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY . .
# Tailwind also scans the framework's pagination views.
COPY --from=php /app/vendor/laravel/framework/src/Illuminate/Pagination vendor/laravel/framework/src/Illuminate/Pagination
RUN npm run build

FROM php
COPY . .
COPY --from=assets /app/public/build public/build
COPY --from=assets /app/public/vendor/mediapipe/wasm public/vendor/mediapipe/wasm
RUN cp .env.example .env \
    && composer dump-autoload --optimize \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chown www-data:www-data . # PHPUnit writes its result cache here
USER www-data
EXPOSE 8000
ENTRYPOINT ["sh", "/app/scripts/docker-entrypoint.sh"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--no-reload"]
