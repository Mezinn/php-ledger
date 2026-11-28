FROM php:8.3-fpm-alpine

RUN apk add --no-cache icu-libs libpq gmp fcgi \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev postgresql-dev gmp-dev linux-headers \
    && docker-php-ext-install -j"$(nproc)" intl pdo_pgsql pcntl opcache gmp \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-www.conf

WORKDIR /var/www/html

# Dependencies first, so a code change doesn't rebuild the vendor layer.
COPY composer.json composer.lock symfony.lock ./
ARG COMPOSER_NO_DEV=0
RUN composer install --no-interaction --no-scripts --no-autoloader --prefer-dist \
    $( [ "$COMPOSER_NO_DEV" = "1" ] && echo --no-dev )

COPY . .
RUN composer dump-autoload --optimize \
    && mkdir -p var \
    && chown -R www-data:www-data var

USER www-data
