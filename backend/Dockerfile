# ── Stage 1 : Installation des dépendances Composer ─────────────────────────
FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./

# Installe uniquement les dépendances de production, sans scripts
RUN composer install \
    --no-dev \
    --no-scripts \
    --no-autoloader \
    --ignore-platform-reqs \
    --prefer-dist \
    --quiet

COPY . .

# Génère l'autoloader optimisé
RUN composer dump-autoload --optimize --no-dev --no-scripts

# ── Stage 2 : Image de production PHP-FPM ───────────────────────────────────
FROM php:8.3-fpm-alpine

# Dépendances système (+ correctifs de sécurité Alpine à chaque build)
RUN apk upgrade --no-cache && apk add --no-cache \
        libpng-dev \
        libjpeg-turbo-dev \
        libwebp-dev \
        libzip-dev \
        postgresql-dev \
        oniguruma-dev \
        freetype-dev \
        libxml2-dev \
        icu-dev \
        espeak-ng \
    && docker-php-ext-configure gd \
        --with-freetype \
        --with-jpeg \
        --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        pdo \
        pdo_pgsql \
        pgsql \
        zip \
        gd \
        mbstring \
        exif \
        pcntl \
        bcmath \
        opcache \
        xml \
        intl

WORKDIR /var/www/html

# Copie le code + vendor depuis le stage 1
COPY --from=vendor /app .

# Création des dossiers de cache/storage manquants
RUN mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# Configuration OPcache pour la production
COPY docker/opcache.ini /usr/local/etc/php/conf.d/opcache.ini

# Entrypoint : migrations puis démarrage FPM
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 9000

ENTRYPOINT ["entrypoint.sh"]
CMD ["php-fpm"]
