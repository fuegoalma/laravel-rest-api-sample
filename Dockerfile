# Single multi-stage Dockerfile — one source of truth for the environment.
#
#   base : shared runtime (PHP extensions, Apache, Composer). Never used directly.
#   dev  : local development — code + vendor come from a bind mount (see
#          docker-compose.yml, `target: dev`); everything else is baked in so
#          the container starts instantly instead of installing Imagick on every
#          `up` like the old inline command did.
#   prod : self-contained, deployable image — production deps + app code baked
#          in, no volumes. Built by the CD pipeline (`target: prod`).

# ---- base: shared runtime -------------------------------------------------
# Pinned to 8.4 rather than 8.5 (the version this app is otherwise developed
# against): PHP 8.5's ext-dom added a hard build dependency on a bundled
# `lexbor` HTML5-parser extension that only supports static linking into a
# from-scratch PHP build — `docker-php-ext-install` (single-extension builds
# against the prebuilt php:8.5-apache image) cannot produce a loadable
# lexbor.so, and no system `liblexbor` package exists on Debian trixie yet.
# ext-dom is required at runtime by PHPUnit (it parses phpunit.xml). PHP 8.4
# ships dom/xml/SimpleXML/PDO built in already, sidestepping the issue
# entirely; revisit once upstream/Debian ships a fix.
FROM php:8.4-apache AS base

# System deps + PHP extensions (imagick for photo uploads, pdo_mysql/mysqli for
# DB, pcntl so the queue worker can shut down gracefully on SIGTERM; dom/xml
# needed by PHPUnit/Termwind/Pint are already bundled in this base image;
# unzip/git let Composer extract dist packages; cron runs the Laravel
# scheduler via the dedicated `cron` compose service).
RUN apt-get update \
    && apt-get install -y --no-install-recommends libmagickwand-dev unzip git cron \
    && printf '\n' | pecl install imagick \
    && docker-php-ext-enable imagick \
    && docker-php-ext-install pdo pdo_mysql mysqli pcntl \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Serve from public/ (Laravel document root) with .htaccess overrides allowed.
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -i 's|DocumentRoot /var/www/html|DocumentRoot /var/www/html/public|g' \
        /etc/apache2/sites-available/000-default.conf \
    && printf '<Directory /var/www/html/public>\n\
    AllowOverride All\n\
    Require all granted\n\
</Directory>\n' > /etc/apache2/conf-available/laravel.conf \
    && a2enconf laravel

# Composer (from the official composer image), available for both stages.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# ---- dev: local development ----------------------------------------------
# Nothing is copied in: docker-compose bind-mounts the project directory over
# /var/www/html, and `composer install` (with dev deps) is run by setup.sh.
# Extensions + Composer are already baked by `base`, so `docker-compose up` is
# fast and reproducible. Apache's default CMD (apache2-foreground) is inherited.
FROM base AS dev

# ---- prod: self-contained deployable image --------------------------------
FROM base AS prod

# Install production dependencies first (better layer caching), no dev tooling.
# --no-scripts skips artisan-dependent post-install hooks (key:generate,
# package:discover) — those run against the real env at container start instead.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist \
        --no-progress --no-scripts --optimize-autoloader

# Application code (vendor/tests/.env excluded via .dockerignore).
COPY . .

RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi

# The web server must be able to write storage + bootstrap/cache + uploads.
RUN chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

EXPOSE 80
