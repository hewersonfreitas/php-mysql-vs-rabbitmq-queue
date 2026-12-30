FROM php:8.5.13-cli-trixie

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && docker-php-ext-install mysqli pcntl sockets \
    && rm -rf /var/lib/apt/lists/*

# The production settings keep function arguments, and so passwords, out of stack traces.
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_HOME=/tmp/composer

WORKDIR /app
