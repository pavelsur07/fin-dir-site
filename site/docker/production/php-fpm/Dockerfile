FROM php:8.4.27-fpm-alpine3.24@sha256:8193f7c711715c88452ebe51d4ee7769172a3fa917446a8820cf84192da2c555 AS php-base

ENV APP_ENV=prod
ENV APP_DEBUG=0
ENV TZ=Europe/Moscow

WORKDIR /app

RUN set -eux; \
    apk add --no-cache \
        tzdata \
        libzip \
        libpq \
        libpng \
        libjpeg-turbo \
        libwebp; \
    apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        libzip-dev \
        libpq-dev \
        libpng-dev \
        libjpeg-turbo-dev \
        libwebp-dev; \
    docker-php-ext-configure gd --with-webp --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pgsql \
        zip \
        bcmath \
        gd \
        exif; \
    apk del --no-network .build-deps; \
    rm -rf /tmp/pear /tmp/pear-build-*; \
    addgroup -g 1000 -S app; \
    adduser -u 1000 -S -G app app

COPY docker/common/php/conf.d/common.ini /usr/local/etc/php/conf.d/zz-common.ini
COPY docker/production/php/conf.d/production.ini /usr/local/etc/php/conf.d/zz-production.ini
COPY docker/production/php/conf.d/opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini
COPY docker/common/php/fpm/www.conf /usr/local/etc/php-fpm.d/zz-www.conf


FROM php-base AS vendor

ENV COMPOSER_ALLOW_SUPERUSER=1
ENV COMPOSER_NO_INTERACTION=1

COPY --from=composer:2.8.5 /usr/bin/composer /usr/local/bin/composer

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --prefer-dist \
    --optimize-autoloader \
    --classmap-authoritative \
    --no-interaction \
    --no-progress \
    --no-scripts

COPY . .

RUN composer dump-autoload \
    --no-dev \
    --classmap-authoritative \
    --no-interaction \
    --no-scripts \
 && composer check-platform-reqs --no-dev \
 && rm -rf /root/.composer/cache /tmp/cache


FROM php-base AS runtime

COPY --from=vendor --chown=app:app /app /app

# public/uploads -- точка монтирования тома site_uploads. Пустой именованный том
# при первом подключении копирует отсюда владельца app, иначе php-fpm не сможет писать.
RUN mkdir -p /app/var/cache /app/var/log /app/public/uploads/posts \
 && chown -R app:app /app/var /app/public/uploads

EXPOSE 9000

USER app

CMD ["php-fpm", "-F"]
