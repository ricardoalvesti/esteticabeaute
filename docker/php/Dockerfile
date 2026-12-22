FROM dunglas/frankenphp:1-php8.4

RUN install-php-extensions \
    pdo_pgsql pgsql redis intl zip bcmath pcntl opcache sodium gd exif

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-es.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Certificados A1 costumam vir em formato antigo (RC2/3DES), que o OpenSSL 3 só abre com o provedor "legacy".
# Liga o provedor sem trocar o resto da configuração do sistema.
RUN sed -i -e 's/^default = default_sect$/default = default_sect\nlegacy = legacy_sect/' \
           -e 's/^# activate = 1$/activate = 1\n\n[legacy_sect]\nactivate = 1/' /etc/ssl/openssl.cnf \
 && openssl list -providers | grep -q legacy
