# syntax=docker/dockerfile:1.7
#
# M3een production images (phase 9). One build, three images:
#   --target app   PHP-FPM: the web app, the queue worker and the scheduler
#   --target web   nginx with the built front-end assets
#   --target ssr   Node: Inertia server-side rendering (bootstrap/ssr only)
# See docs/deployment.md.

ARG PHP_VERSION=8.3
ARG NODE_VERSION=22

# Empty by default. A local build with no access to GitHub's zip downloads
# can pass a filled Composer cache: --build-context composer-cache=~/.cache/composer/files
FROM scratch AS composer-cache

FROM node:${NODE_VERSION}-bookworm-slim AS node

FROM php:${PHP_VERSION}-fpm-bookworm AS base
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends libpq5 libicu72 libzip4 procps libpq-dev libicu-dev libzip-dev unzip; \
    docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql intl zip bcmath pcntl opcache exif; \
    pecl install redis; \
    docker-php-ext-enable redis; \
    apt-get purge -y libpq-dev libicu-dev libzip-dev; \
    apt-get autoremove -y; \
    rm -rf /var/lib/apt/lists/* /tmp/pear
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html

# ---- build: PHP dependencies, then the Vite build (which runs artisan) ----
FROM base AS build
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm
ENV COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_CACHE_DIR=/tmp/composer-cache
COPY composer.json composer.lock ./
RUN --mount=type=bind,from=composer-cache,target=/tmp/composer-seed \
    mkdir -p /tmp/composer-cache/files && cp -r /tmp/composer-seed/. /tmp/composer-cache/files/ 2>/dev/null || true; \
    composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN cp .env.example .env \
    && composer dump-autoload --optimize --no-dev \
    && php artisan key:generate --force \
    && npm run build:ssr \
    && rm -rf node_modules .env /tmp/composer-cache

# ---- app: PHP-FPM runtime ----
FROM base AS app
RUN rm /usr/bin/composer \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php/m3een.ini "$PHP_INI_DIR/conf.d/zz-m3een.ini"
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-m3een.conf
COPY docker/php/entrypoint.sh /usr/local/bin/m3een-entrypoint
COPY --from=build --chown=www-data:www-data /var/www/html /var/www/html
RUN chmod +x /usr/local/bin/m3een-entrypoint \
    && rm -rf storage/logs/* bootstrap/cache/*.php \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
ENTRYPOINT ["m3een-entrypoint"]
CMD ["php-fpm"]
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD php -r 'exit(@fsockopen("127.0.0.1", 9000) ? 0 : 1);' || exit 1

# ---- web: nginx serving the built assets, PHP requests go to app:9000 ----
FROM nginx:stable-bookworm AS web
COPY docker/nginx/nginx.conf /etc/nginx/nginx.conf
COPY docker/nginx/m3een.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx/cloudflare-real-ip.conf /etc/nginx/cloudflare-real-ip.conf
COPY --from=build /var/www/html/public /var/www/html/public
HEALTHCHECK --interval=30s --timeout=5s --retries=3 CMD curl -fsS -o /dev/null http://127.0.0.1/nginx-health || exit 1

# ---- ssr: renders the first page view to HTML for search engines and
# faster first paint. The bundle carries its own dependencies (vite.config.ts
# ssr.noExternal), so this image holds only Node and bootstrap/ssr. It needs
# no secrets: the app sends it page props and gets HTML back.
FROM node:${NODE_VERSION}-bookworm-slim AS ssr
WORKDIR /srv/ssr
COPY --from=build --chown=node:node /var/www/html/bootstrap/ssr ./bootstrap/ssr
USER node
ENV NODE_ENV=production
EXPOSE 13714
CMD ["node", "bootstrap/ssr/app.js"]
HEALTHCHECK --interval=30s --timeout=5s --retries=3 \
    CMD node -e "fetch('http://127.0.0.1:13714/health').then(r=>process.exit(r.ok?0:1)).catch(()=>process.exit(1))"
