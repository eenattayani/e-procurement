# syntax=docker/dockerfile:1
# Dibangun dari akar proyek: docker compose -f deploy/docker/compose.yml build

FROM php:8.4-fpm-bookworm AS base
RUN apt-get update \
    && apt-get install -y --no-install-recommends libfreetype6-dev libicu-dev libjpeg62-turbo-dev libpng-dev libwebp-dev libzip-dev unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" bcmath exif gd intl opcache pcntl pdo_mysql zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/* /tmp/pear \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY deploy/docker/php/app.ini $PHP_INI_DIR/conf.d/zz-app.ini
COPY deploy/docker/php/fpm.conf /usr/local/etc/php-fpm.d/zz-app.conf
WORKDIR /var/www/html

FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader
COPY . .
RUN mkdir -p bootstrap/cache storage/app/documents storage/app/private storage/app/public storage/app/backup storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && composer dump-autoload --no-dev --optimize

# Tema Filament dibangun dari CSS di folder vendor.
FROM node:22-bookworm-slim AS assets
WORKDIR /build
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund
COPY --from=vendor /var/www/html ./
RUN npm run build

FROM base AS app
COPY --from=vendor --chown=www-data:www-data /var/www/html ./
COPY --from=assets --chown=www-data:www-data /build/public/build ./public/build
COPY deploy/docker/php/entrypoint.sh /usr/local/bin/app-entrypoint
RUN chmod 755 /usr/local/bin/app-entrypoint
USER www-data
VOLUME /var/www/html/storage/app
ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm"]

FROM nginx:1.28-alpine AS web
COPY deploy/docker/nginx/app.conf /etc/nginx/app.conf
COPY --from=app /var/www/html/public /var/www/html/public

# Klien MySQL harus seversi dengan servernya. rclone mengirim cadangan ke S3, SFTP, Google Drive, dan sejenisnya.
FROM mysql:8.4 AS backup
RUN microdnf install -y findutils gzip openssl tar && microdnf clean all
COPY --from=rclone/rclone:1 /usr/local/bin/rclone /usr/local/bin/rclone
COPY deploy/backup /opt/backup
RUN chmod 755 /opt/backup/*.sh
ENTRYPOINT []
CMD ["/opt/backup/schedule.sh"]
