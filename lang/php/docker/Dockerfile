# PHP for development and tests: the lowest supported version, with the PDO drivers of the supported databases
ARG PHP_VERSION=8.3
FROM php:${PHP_VERSION}-cli-alpine
RUN apk add --no-cache libpq \
 && apk add --no-cache --virtual .build postgresql-dev \
 && docker-php-ext-install pdo_mysql pdo_pgsql \
 && apk del .build
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_HOME=/tmp/composer
WORKDIR /app
