# CampusConnect API — production image for Render
FROM php:8.3-cli-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        curl \
        dnsutils \
        stunnel4 \
        libzip-dev \
        libpng-dev \
        libonig-dev \
        libicu-dev \
        ca-certificates \
    && docker-php-ext-configure intl \
    && docker-php-ext-install -j$(nproc) pdo_mysql zip bcmath intl opcache \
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
    && chmod +x docker/entrypoint.sh \
    && chown -R www-data:www-data storage bootstrap/cache \
    && mkdir -p /var/log/campusconnect

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    MYSQL_ATTR_SSL_CA=/var/www/html/certs/railway-mysql-ca.pem \
    MYSQL_ATTR_SSL_VERIFY_SERVER_CERT=true

# Render injects PORT; default for local docker runs
ENV PORT=8000
EXPOSE 8000

HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
  CMD curl -fsS "http://127.0.0.1:${PORT:-8000}/up" || exit 1

ENTRYPOINT ["/var/www/html/docker/entrypoint.sh"]
CMD ["sh", "-c", "php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan serve --host=0.0.0.0 --port=${PORT}"]
