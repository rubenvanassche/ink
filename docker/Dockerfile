# syntax=docker/dockerfile:1.7

# The production image of the familieframe server. Build it from the root of the
# repository, because the image also carries the design pictures for the preview:
#
#   docker build -f docker/Dockerfile --build-arg FAMILIEFRAME_VERSION="$(git rev-parse --short HEAD)" .
#
# deploy/README.md explains how the image runs on the NAS.

# Base images are pinned by tag and digest. Update both together.
ARG FRANKENPHP_IMAGE=dunglas/frankenphp:1.14.1-php8.5.13-trixie@sha256:5d79780df5aabf790f6812481b2515a209a5a9a16d6a9515b7e727f3a1dc30f7
ARG NODE_IMAGE=node:24.23.0-trixie-slim@sha256:83079001d4ca6bf276035aa1c7b819b9542fc87a858a4fdc52ccc014bbf92143
ARG COMPOSER_IMAGE=composer:2.11.3@sha256:5b2137f112f939a92788ceb5e55f54859d9dbf467a44037cf7760bdda949f365

FROM ${COMPOSER_IMAGE} AS composer

FROM ${NODE_IMAGE} AS node


# PHP with the extensions the app needs. GD decodes the photos (JPEG, PNG, WebP) and writes
# the PNG previews. intl formats numbers (Number::fileSize on the preview index). SQLite and
# OPcache are already in the base image. pcntl lets artisan commands stop cleanly when
# Docker stops the container.
FROM ${FRANKENPHP_IMAGE} AS php

RUN install-php-extensions calendar gd intl pcntl \
    && rm -rf /tmp/* /var/lib/apt/lists/*


# Composer packages without the development packages. The application code comes later,
# so this layer only rebuilds when composer.lock changes.
FROM php AS vendor

RUN apt-get update \
    && apt-get install --yes --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app/server

COPY server/composer.json server/composer.lock ./

RUN --mount=from=composer,source=/usr/bin/composer,target=/usr/bin/composer \
    composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader


# Puppeteer for Browsershot, without the Chrome download: Chrome runs in its own container.
FROM node AS node-modules

WORKDIR /app/server

COPY server/package.json server/package-lock.json server/.npmrc ./

RUN npm ci --omit=dev --omit=optional --ignore-scripts --no-audit --no-fund


FROM php AS app

ARG FAMILIEFRAME_VERSION=dev

# Node runs Browsershot's script. Browsershot also calls `npm root -g` on every render, and
# treats the error of a missing npm as a failed connection to Chrome, so npm comes along.
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/npm
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-familieframe.ini
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY docker/entrypoint.sh /usr/local/bin/familieframe-entrypoint

WORKDIR /app/server

# The base image ships a demo page in /app/public.
RUN rm -rf /app/public

COPY --from=vendor /app/server/vendor ./vendor
COPY --from=node-modules /app/server/node_modules ./node_modules
COPY server/ ./

# The preview shows the design next to a frame (DesignImages reads ../design/png).
# prepare-data-disk copies the example config.yaml from server/resources, copied above.
COPY design/png /app/design/png

# The storage folders inside the image hold nothing that must survive: logs go to stderr,
# and sessions, compiled views and the config cache are rebuilt on every start. They are
# writable for every user, because the compose file picks the user id (PUID and PGID).
RUN --mount=from=composer,source=/usr/bin/composer,target=/usr/bin/composer \
    composer dump-autoload --no-dev --optimize --no-interaction \
    && php artisan package:discover --ansi \
    && mkdir -p storage/app/private storage/app/public storage/app/frames \
        storage/framework/cache/data storage/framework/sessions storage/framework/views \
        storage/logs bootstrap/cache \
    && chmod -R a+rwX storage bootstrap/cache \
    && mkdir -p /tmp/caddy/config /tmp/caddy/data \
    && chmod -R a+rwX /tmp/caddy \
    && chmod a+rx /usr/local/bin/familieframe-entrypoint

# The base image keeps Caddy's state in /data and /config. /data is the data folder of the
# app here, so Caddy keeps its (unused) state in /tmp instead.
ENV XDG_CONFIG_HOME=/tmp/caddy/config \
    XDG_DATA_HOME=/tmp/caddy/data \
    HOME=/tmp \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    FAMILIEFRAME_DATA_PATH=/data \
    FAMILIEFRAME_VERSION=${FAMILIEFRAME_VERSION}

LABEL org.opencontainers.image.source="https://github.com/rubenvanassche/ink" \
      org.opencontainers.image.title="familieframe" \
      org.opencontainers.image.version="${FAMILIEFRAME_VERSION}"

# Not root. The compose file sets the user to the owner of the data folder on the NAS.
USER 1000:1000

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=120s --retries=3 \
    CMD curl --fail --silent --show-error --output /dev/null http://127.0.0.1:8080/up || exit 1

ENTRYPOINT ["familieframe-entrypoint"]

CMD ["web"]
