# syntax=docker/dockerfile:1
# Basis PHP 8.3 dengan Apache; tahap lain memakai ulang ekstensi dan konfigurasi ini.
FROM php:8.3-apache-bookworm AS php-base

# Pasang pustaka sistem dan ekstensi PDF, PostgreSQL, gambar, ZIP, Unicode, antrean, dan cache opcode.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates curl git unzip libpq-dev libzip-dev libpng-dev \
        libjpeg62-turbo-dev libfreetype6-dev libonig-dev libicu-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql gd zip mbstring intl bcmath pcntl opcache \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Jalankan aplikasi dari webroot internal; hanya direktori public yang dilayani Apache.
WORKDIR /var/www/html
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/researchmate.ini
COPY docker/entrypoint.sh /usr/local/bin/researchmate-entrypoint
RUN chmod +x /usr/local/bin/researchmate-entrypoint

# Instal dependency produksi dari lockfile sebelum menyalin source agar layer dependency dapat di-cache.
FROM php-base AS dependencies
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY . .
# Siapkan direktori tulis dan buat autoloader produksi setelah source aplikasi tersedia.
RUN mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --no-dev --classmap-authoritative \
    && composer check-platform-reqs --no-dev

# Bangun aset CSS/JS terpisah agar Node dan node_modules tidak dibawa ke image produksi.
FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY resources resources
COPY public public
COPY vite.config.js ./
# Tailwind memerlukan sumber komponen vendor saat memindai kelas yang digunakan aplikasi.
COPY --from=dependencies /var/www/html/vendor vendor
RUN npm run build

# Gabungkan kode PHP, dependency produksi, dan aset build dengan kepemilikan pengguna web.
FROM php-base AS app
COPY --from=dependencies --chown=www-data:www-data /var/www/html /var/www/html
COPY --from=assets --chown=www-data:www-data /app/public/build public/build
RUN mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache
# Entrypoint menyiapkan storage; perintah bawaan menjalankan Apache di foreground.
ENTRYPOINT ["researchmate-entrypoint"]
CMD ["apache2-foreground"]

# Image pengujian menambahkan dependency development dan berjalan sebagai www-data.
FROM app AS test
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN composer install --no-interaction --prefer-dist \
    && touch .env \
    && chown -R www-data:www-data bootstrap/cache
USER www-data
CMD ["composer", "ci:check"]

# Target akhir produksi memakai aplikasi tanpa dependency pengujian.
FROM app AS runtime
