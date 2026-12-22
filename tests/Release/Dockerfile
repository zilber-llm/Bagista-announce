FROM node:24-bookworm-slim AS node_runtime
FROM php:8.4-cli
RUN apt-get update && apt-get install -y --no-install-recommends git unzip chromium libicu-dev libzip-dev libpng-dev libonig-dev libcurl4-openssl-dev libxml2-dev && docker-php-ext-install -j4 calendar intl mbstring pdo_mysql zip gd curl bcmath dom simplexml xml xmlwriter && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

COPY --from=node_runtime /usr/local/bin/node /usr/local/bin/node
COPY --from=node_runtime /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm && npm install --prefix /opt/announce-browser --no-fund --no-audit playwright-core@1.62.1
