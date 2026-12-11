FROM composer:2 AS composer
WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-ansi --no-interaction --no-scripts --no-progress --no-autoloader --ignore-platform-reqs

COPY . /app
RUN composer dump-autoload --no-dev --optimize --no-ansi --no-interaction --ignore-platform-reqs

FROM node:22-alpine AS node
WORKDIR /app

COPY --from=composer /app /app

# The Vite build reads .env (VITE_* values are baked into the bundle) and downloads the fonts it self-hosts.
RUN npm ci --no-audit --no-fund
RUN npm run build

# FrankenPHP (Caddy with PHP built in) serves the app: a real multi-threaded server, unlike `php artisan serve`,
# which is PHP's single-process development server behind a thin wrapper. Classic mode (no worker), so nothing
# changes for the code: every request still boots the app afresh. The same image runs queue, scheduler and Reverb.
FROM dunglas/frankenphp:1-php8.5-alpine

RUN install-php-extensions pdo_mysql opcache pcntl bcmath \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'expose_php = Off\n' > "$PHP_INI_DIR/conf.d/zz-waypoint.ini"

COPY --from=composer /app /app
COPY --from=node /app/public/build /app/public/build
WORKDIR /app

# Files can arrive with owner-only permissions (depends on the checkout); the app runs as www-data.
RUN chmod -R a+rX /app \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chown -R www-data:www-data /config/caddy /data/caddy

# The base image ships a HEALTHCHECK on Caddy's admin port (2019). Only the web server runs Caddy, and its admin
# endpoint is off, so queue, scheduler and Reverb were always "unhealthy", and Sablier, which waits for the whole
# group to be healthy before it lets a request through, answered every visitor with a 500. The web server's own
# health check (GET /up) is set in docker-compose.yml.
HEALTHCHECK NONE

COPY deploy/app/entrypoint.sh /entrypoint.sh
RUN chmod 755 /entrypoint.sh

USER www-data

ENTRYPOINT ["/entrypoint.sh"]

# Plain HTTP on :80 (TLS is terminated in front of nginx). The binary may bind :80 as www-data (cap_net_bind_service).
CMD ["frankenphp", "php-server", "--root", "public", "--listen", ":80"]
