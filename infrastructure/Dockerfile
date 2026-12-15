FROM php:8.4-cli-alpine
RUN apk add --no-cache libpq unzip \
 && apk add --no-cache --virtual .build postgresql-dev \
 && docker-php-ext-install pdo_pgsql \
 && apk del .build
RUN apk add --no-cache --virtual .coverage-build $PHPIZE_DEPS linux-headers \
 && pecl install pcov-1.0.12 \
 && apk del .coverage-build
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /app
COPY start.sh /start.sh
CMD ["sh", "/start.sh"]
