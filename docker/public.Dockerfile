FROM composer:2@sha256:d301f89c4b4af25be5c735b80cac42e3caaa06c638006b10fa81ab39c4d92646 AS composer
FROM php:8.4-fpm-alpine@sha256:ff9e382560ae37f74671aacae0803d72bb60604a6b06e196be4adc3bf80a9b5c AS php
RUN apk add --no-cache libpng libjpeg-turbo \
    && apk add --no-cache --virtual .build-deps libpng-dev libjpeg-turbo-dev \
    && docker-php-ext-configure gd --with-jpeg \
    && docker-php-ext-install -j2 gd \
    && apk del .build-deps
WORKDIR /var/www/html

FROM php AS packages
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY backend/composer.* ./
RUN composer install --prefer-dist --no-interaction --no-scripts --no-plugins --no-dev --no-autoloader --no-progress
COPY backend/ ./
RUN mkdir -p storage/framework/views storage/framework/cache/data storage/framework/sessions storage/logs storage/app/private bootstrap/cache \
    && composer dump-autoload --no-dev --classmap-authoritative \
    && composer check-platform-reqs --no-dev

FROM packages AS test
RUN touch .env && composer install --prefer-dist --no-interaction --no-progress --no-plugins

FROM php AS app
COPY --from=packages /var/www/html /var/www/html
COPY docker/public/php.ini /usr/local/etc/php/conf.d/zz-arena.ini
COPY docker/public/fpm.conf /usr/local/etc/php-fpm.d/zzz-arena.conf
COPY --chmod=0555 docker/public/start.sh /usr/local/bin/arena
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && rm -rf tests phpunit.xml database/seeders database/factories \
    && chown -R www-data:www-data storage/app
USER 82:82
ENTRYPOINT ["arena"]

FROM node:24-alpine@sha256:deb5d6677935319519001805859a80efb24b45a7e9e291f574809f3b938eba6f AS frontend
WORKDIR /app
RUN npm install --ignore-scripts -g pnpm@11.25.0
COPY frontend/package.json frontend/pnpm-lock.yaml frontend/pnpm-workspace.yaml ./
RUN pnpm install --ignore-scripts --frozen-lockfile
COPY frontend/ ./
ARG VITE_ARENA_SSE=false
ENV VITE_ARENA_PUBLIC=true
RUN pnpm build

FROM nginx:stable-alpine@sha256:83cc137be6094da4a311e2882a048eb15d463ff06250f4c05dd611d27468bdce AS nginx

FROM nginx AS discord
COPY docker/public/discord.conf /etc/discord.conf
USER 101:101
ENTRYPOINT ["nginx", "-c", "/etc/discord.conf", "-g", "daemon off;"]

FROM nginx AS web
COPY --from=frontend /app/dist /srv/www
COPY docker/public/nginx.conf /etc/arena.conf
COPY --chmod=0555 docker/public/web.sh /usr/local/bin/arena-web
USER 101:101
ENTRYPOINT ["arena-web"]
