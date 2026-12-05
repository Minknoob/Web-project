# ---------- 1) Build frontend (Vite) ----------
FROM node:20-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
# WebSocket phía trình duyệt dùng đúng host + cổng của trang đang mở (Apache chuyển tiếp /app tới
# Reverb, xem docker/apache-reverb.conf) nên KHÔNG đặt cổng riêng và không hardcode host.
ARG VITE_REVERB_APP_KEY=noteapp-key
ENV VITE_REVERB_APP_KEY=$VITE_REVERB_APP_KEY
RUN npm run build

# ---------- 2) PHP dependencies ----------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs

# ---------- 3) Runtime: Apache + PHP ----------
FROM php:8.3-apache
RUN printf 'upload_max_filesize=5M\npost_max_size=55M\n' > /usr/local/etc/php/conf.d/uploads.ini
RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev libpng-dev libjpeg-dev libfreetype6-dev libsqlite3-dev unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_sqlite pdo_mysql gd zip pcntl \
    && a2enmod rewrite proxy proxy_http proxy_wstunnel headers \
    && rm -rf /var/lib/apt/lists/*

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

COPY docker/apache-reverb.conf /etc/apache2/conf-enabled/reverb-proxy.conf

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build
RUN composer dump-autoload --optimize --no-dev --no-scripts \
    && chmod +x docker/entrypoint.sh \
    && chown -R www-data:www-data storage bootstrap/cache database

ENTRYPOINT ["docker/entrypoint.sh"]
CMD ["apache2-foreground"]
