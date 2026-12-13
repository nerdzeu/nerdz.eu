# PHP 8.6 with the extensions nerdz.eu needs, to run `composer ci` locally
# on the same PHP as production and the CI:
#
#   tools/ci.sh            # composer install + composer ci
#   tools/ci.sh cs-fix     # any composer script
FROM php:8.6-cli

# PIE, the PHP extension installer that replaces pecl
COPY --from=ghcr.io/php/pie:bin /pie /usr/bin/pie

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libpng-dev libjpeg-dev libfreetype-dev libonig-dev libtool unzip git \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd mbstring pdo_pgsql \
    # apcu has no release that builds on PHP 8.6 yet (5.1.28 fails on the new
    # php_verror() signature): use its development branch until there is one.
    && pie install apcu/apcu:dev-master \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
