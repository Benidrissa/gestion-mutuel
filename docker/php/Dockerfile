# Image de DÉVELOPPEMENT uniquement (la production tourne sur un hébergement mutualisé, sans Docker).
# PHP 8.3 + Composer, avec les extensions qu'on trouve sur un hébergement mutualisé ordinaire.
# Volontairement sans intl ni gd : le code ne doit pas en dépendre.
FROM php:8.3-cli-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libzip-dev \
    && docker-php-ext-install pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_HOME=/tmp/composer \
    COMPOSER_CACHE_DIR=/tmp/composer-cache

WORKDIR /app
