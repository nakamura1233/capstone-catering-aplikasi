FROM composer:2

# Image Composer sudah menyediakan PHP dan pdo_sqlite. Tambahkan driver MySQL
# untuk memakai runtime yang sama pada migrasi, Artisan, dan pengujian lokal.
RUN apk add --no-cache --virtual .mysql-build $PHPIZE_DEPS \
    && docker-php-ext-install pdo_mysql \
    && apk del .mysql-build
