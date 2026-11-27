# NEXORA API for Render (free web service). PHP 8.3 + Apache, no local persistence needed:
# sessions, cache and rate limits live in PostgreSQL; logs go to stderr.
FROM php:8.3-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev libzip-dev unzip git \
 && docker-php-ext-install pdo_pgsql bcmath zip opcache \
 && a2enmod rewrite headers \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/nexora-apache.conf /etc/apache2/conf-available/nexora.conf
COPY docker/opcache.ini /usr/local/etc/php/conf.d/opcache.ini
RUN a2enconf nexora

WORKDIR /var/www/html

# Fail early with a clear message if the Laravel skeleton has not been merged yet (see apps/api/README.md).
COPY composer.json composer.loc[k] ./
RUN test -f composer.json && test -f composer.lock \
 || (echo "composer.json/composer.lock missing: run bootstrap, commit apps/api (without vendor/.env), then deploy." && exit 1)
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --prefer-dist

COPY . .
RUN composer dump-autoload --optimize --no-dev --no-interaction \
 && php artisan package:discover --ansi \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache \
 && chmod -R ug+rwX storage bootstrap/cache

COPY docker/entrypoint.sh /usr/local/bin/nexora-entrypoint

# Strip Windows line endings (CRLF breaks `set -eu` under dash), then make it executable.
RUN sed -i 's/\r$//' /usr/local/bin/nexora-entrypoint && chmod +x /usr/local/bin/nexora-entrypoint

EXPOSE 10000
ENTRYPOINT ["nexora-entrypoint"]
