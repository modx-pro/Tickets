FROM php:8.2-cli

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip curl default-mysql-client bison re2c libicu-dev \
        libpng-dev libjpeg-dev libfreetype6-dev libzip-dev libonig-dev libxml2-dev libcurl4-openssl-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mysqli gd zip intl ftp \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

ENV COMPOSER_PROCESS_TIMEOUT=0 \
    COMPOSER_NO_INTERACTION=1 \
    COMPOSER_NO_AUDIT=1

WORKDIR /work
