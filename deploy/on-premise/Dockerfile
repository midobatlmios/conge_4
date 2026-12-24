# The app on a client's own server (T14). Built from the repository's root:
# see compose.yaml. Two images: "app" (PHP-FPM, also the scheduler) and "web"
# (Nginx, with the static files).

FROM php:8.4-fpm-alpine AS php
RUN apk add --no-cache freetype libjpeg-turbo libpng libwebp libzip \
    && apk add --no-cache --virtual .build $PHPIZE_DEPS freetype-dev libjpeg-turbo-dev libpng-dev libwebp-dev libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" bcmath exif gd pdo_mysql zip \
    && apk del .build
WORKDIR /var/www/html

# PHP packages, without the development tools.
FROM php AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
RUN mkdir -p bootstrap/cache storage/framework/views storage/framework/cache/data storage/framework/sessions storage/logs \
    && composer dump-autoload --no-dev --optimize --no-interaction

# The frontend. Tailwind also reads the class names used in vendor's pagination views.
FROM node:22-slim AS frontend
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.ts tsconfig.json ./
COPY resources resources
COPY public public
COPY --from=vendor /var/www/html/vendor/laravel/framework/src/Illuminate/Pagination vendor/laravel/framework/src/Illuminate/Pagination
COPY --from=vendor /var/www/html/vendor/tightenco/ziggy vendor/tightenco/ziggy
RUN npm run build

FROM php AS app
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY deploy/on-premise/php/app.ini "$PHP_INI_DIR/conf.d/zz-app.ini"
COPY deploy/on-premise/php/pool.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY deploy/on-premise/docker-entrypoint.sh /usr/local/bin/app-entrypoint
COPY --from=vendor /var/www/html /var/www/html
COPY --from=frontend /build/public/build public/build
# The code belongs to root: the app can only write in storage/ and bootstrap/cache/.
RUN rm -rf deploy && chmod 755 /usr/local/bin/app-entrypoint \
    && mkdir -p storage/app/private storage/fonts \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm"]

FROM nginx:1.28-alpine AS web
COPY public /var/www/html/public
COPY --from=frontend /build/public/build /var/www/html/public/build
COPY deploy/on-premise/nginx/app.inc deploy/on-premise/nginx/tls.inc /etc/nginx/
