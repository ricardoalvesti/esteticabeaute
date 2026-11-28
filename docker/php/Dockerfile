FROM dunglas/frankenphp:1-php8.4

RUN install-php-extensions \
    pdo_pgsql pgsql redis intl zip bcmath pcntl opcache sodium gd exif

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-es.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
