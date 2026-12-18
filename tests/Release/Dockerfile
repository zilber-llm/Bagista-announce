FROM php:8.4-cli
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libicu-dev libzip-dev libpng-dev libonig-dev libcurl4-openssl-dev libxml2-dev && docker-php-ext-install -j4 calendar intl mbstring pdo_mysql zip gd curl bcmath dom simplexml xml xmlwriter && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
