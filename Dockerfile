# Production image for Render (or any container host). Local dev uses `composer setup`.
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs --no-interaction

FROM node:22-slim AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY . .
COPY --from=vendor /app/vendor ./vendor
RUN npm run build

FROM dunglas/frankenphp:1-php8.4
RUN install-php-extensions gd pdo_sqlite intl opcache \
    && apt-get update && apt-get install -y --no-install-recommends libcap2-bin \
    && setcap -r /usr/local/bin/frankenphp && rm -rf /var/lib/apt/lists/*
WORKDIR /app
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
RUN composer dump-autoload --optimize --no-dev --classmap-authoritative \
    && rm -f .env && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs database \
    && useradd --system --no-create-home app && chown -R app:app storage bootstrap/cache database /data /config \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
USER app
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr TRUSTED_PROXIES=* \
    SERVER_NAME=:8080 PORT=8080
EXPOSE 8080
ENTRYPOINT ["docker/start.sh"]
