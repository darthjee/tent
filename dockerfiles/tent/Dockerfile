FROM darthjee/scripts:0.12.0 AS scripts

# Builds the setup wizard bundle (frontend/) that gets copied into the final
# image below. The frontend-src build context is frontend/ (see
# scripts/build_docker_image.sh's image_config()).
FROM node:22 AS frontend-build
WORKDIR /frontend
COPY --from=frontend-src package.json package-lock.json ./
RUN npm ci
COPY --from=frontend-src . .
RUN npm run build

FROM php:8.4-apache AS base

# Create app user and directory structure
RUN useradd -u 1000 app; \
    mkdir -p /home/app/; \
    chown app:app -R /var/www/html /home/app

COPY --from=scripts /home/scripts/sbin/deploy_frontend.sh /usr/sbin/

# Install necessary dependencies for Composer and PHP extensions
RUN apt-get update && apt-get install -y \
    unzip \
    git \
    curl rsync \
    libzip-dev \
    libjpeg62-turbo-dev \
    libpng-dev \
    telnet \
    $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-jpeg \
    && docker-php-ext-install zip pdo pdo_mysql gd exif; \
    a2enmod rewrite; \
    rm -rf /var/lib/apt/lists/*

# PHP runtime settings: production ini (display_errors off, log_errors on,
# upload limits), shipped from the tent-assets context.
COPY --chmod=0644 --from=tent-assets php/tent.ini /usr/local/etc/php/conf.d/tent.ini

# Apache configuration: the php module log level (keeps PHP deprecations in
# the error log), the access-log TENT_ACCESS_LOG_FORMAT presets, the
# error-log TENT_ERROR_LOG_FORMAT presets (no Referer by default), the server
# identity (no version in Server or error pages) and the tent.d drop-in
# directory. Written at build time (as root), since the image runs as app. The
# tent-assets build context is dockerfiles/tent.
# Load order (C locale) matters: zz-tent-1-overrides.conf includes tent.d and
# has to sort last, so a drop-in there can override any of these settings, and
# zz-tent-0-server-identity.conf sorts after the distribution's security.conf,
# so its values replace the defaults.
COPY --from=tent-assets apache/00-tent-0-php-log-level.conf /etc/apache2/conf-enabled/00-tent-0-php-log-level.conf
COPY --from=tent-assets apache/00-tent-access-log.conf /etc/apache2/conf-enabled/00-tent-access-log.conf
COPY --from=tent-assets apache/00-tent-error-log.conf /etc/apache2/conf-enabled/00-tent-error-log.conf
COPY --from=tent-assets apache/zz-tent-0-server-identity.conf /etc/apache2/conf-enabled/zz-tent-0-server-identity.conf
COPY --from=tent-assets apache/zz-tent-1-overrides.conf /etc/apache2/conf-enabled/zz-tent-1-overrides.conf
COPY --from=tent-assets apache/envvars-tent.sh /tmp/envvars-tent.sh
RUN set -eu; \
    cat /tmp/envvars-tent.sh >> /etc/apache2/envvars; \
    rm /tmp/envvars-tent.sh; \
    mkdir -p /etc/apache2/tent.d; \
    apache2ctl -t

USER app

WORKDIR /var/www/html

COPY source/ /var/www/html/

# The setup wizard writes configuration.json and the .configured lock marker
# as app, so that directory (only) has to be owned by it; the rest of the code
# stays owned by root. An explicit chown, since COPY --chown does not change
# the owner of an existing directory.
USER root
RUN chown app:app /var/www/html/configuration
USER app

# The setup wizard's built assets, served by Tent's setup-only static rules
# while unconfigured (source/source/static/setup/ at runtime, see
# source/source/index.php).
COPY --chown=app:app --from=frontend-build /frontend/dist /var/www/html/static/setup/

CMD ["apache2-foreground"]
