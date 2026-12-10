# STAGE 1: Download dependensi PHP via Composer
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
    --ignore-platform-reqs \
    --no-interaction \
    --no-plugins \
    --no-scripts \
    --prefer-dist

# STAGE 2: PHP-FPM Runtime (PHP 8.4 kompatibel dengan ^8.3 di composer.json)
FROM php:8.4-fpm-alpine

WORKDIR /var/www/html

# Install dependensi sistem & ekstensi PHP untuk Laravel dan PhpSpreadsheet
RUN apk add --no-cache \
    postgresql-dev \
    libzip-dev \
    zip \
    unzip \
    libpng-dev \
    libjpeg-turbo-dev \
    freetype-dev \
    oniguruma-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo pdo_pgsql zip bcmath gd mbstring

# Copy vendor dari Stage 1
COPY --from=vendor /app/vendor ./vendor

# Copy semua file proyek Laravel
COPY . .

# Set hak akses folder storage dan cache
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache \
    && chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

EXPOSE 9000

CMD ["php-fpm"]
