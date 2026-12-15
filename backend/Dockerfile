# CampusConnect API — production image for Render
FROM php:8.3-cli-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        curl \
        dnsutils \
        libzip-dev \
        libpng-dev \
        libonig-dev \
        libicu-dev \
        ca-certificates \
    && docker-php-ext-configure intl \
    && docker-php-ext-install -j$(nproc) pdo_mysql zip bcmath intl opcache pcntl \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copy app (certs included for Railway MySQL CA pinning)
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-scripts \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader

COPY . .

RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi || true \
    && chmod +x docker/entrypoint.sh docker/run_proxy.sh \
    && chown -R www-data:www-data storage bootstrap/cache \
    && mkdir -p /var/log/campusconnect

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    MYSQL_ATTR_SSL_CA=/var/www/html/certs/railway-mysql-ca.pem \
    MYSQL_ATTR_SSL_VERIFY_SERVER_CERT=true \
    PHP_CLI_SERVER_WORKERS=4

# Render injects PORT; default matches Render web services
ENV PORT=10000
EXPOSE 10000

# /up must be DB-independent and answer quickly after listen
HEALTHCHECK --interval=15s --timeout=3s --start-period=20s --retries=5 \
  CMD curl -fsS --max-time 3 "http://127.0.0.1:${PORT:-10000}/up" || exit 1

ENTRYPOINT ["/var/www/html/docker/entrypoint.sh"]
# Main process: HTTP server (entrypoint exec's this after starting proxy supervisor)
CMD ["sh", "-c", "exec php artisan serve --host=0.0.0.0 --port=${PORT:-10000} --no-reload"]
