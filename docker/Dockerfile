FROM php:8.4-cli
RUN docker-php-ext-install bcmath \
    && apt-get update && apt-get install -y --no-install-recommends git unzip python3 \
    && pecl install pcov xdebug \
    && rm -rf /var/lib/apt/lists/*
# pcov (coverage) and xdebug (profiling) are installed but not enabled by default (they slow PHP down):
#   php -d extension=pcov vendor/bin/phpunit --coverage-text
#   php -d zend_extension=xdebug -d xdebug.mode=profile bench/profile.php
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
