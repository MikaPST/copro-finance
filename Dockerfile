FROM php:8.5-apache-trixie

# L’image PHP inclut déjà PDO SQLite, mbstring, cURL, Argon2 et sodium.
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends libzip-dev libpng-dev libjpeg62-turbo-dev; \
    docker-php-ext-configure gd --with-jpeg; \
    docker-php-ext-install -j2 pdo_mysql mysqli zip gd; \
    apt-get purge -y libzip-dev libpng-dev libjpeg62-turbo-dev; \
    apt-get dist-clean; \
    cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"; \
    a2dismod status; \
    a2disconf other-vhosts-access-log; \
    printf 'Listen 8080\n' > /etc/apache2/ports.conf; \
    install -d -o www-data -g www-data -m 0700 /var/lib/copro-finance /var/lib/copro-finance/storage \
        /var/lib/origine /var/lib/origine/storage; \
    install -d -o www-data -g www-data -m 0711 /run/secrets /run/db-admin; \
    printf '%s\n' '#!/bin/sh' 'exec php /var/www/copro-finance/docker/prepare.php --code' > /usr/local/bin/copro-code; \
    chmod 0755 /usr/local/bin/copro-code

ENV APACHE_RUN_DIR=/tmp/apache2/run \
    APACHE_PID_FILE=/tmp/apache2/run/apache2.pid \
    APACHE_LOCK_DIR=/tmp/apache2/lock \
    COPRO_FINANCE_DOCKER=1

WORKDIR /var/www/copro-finance
COPY LICENSE NOTICE.md ./
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/copro-finance.ini /usr/local/etc/php/conf.d/zz-copro-finance.ini
COPY app/ app/
COPY bin/ bin/
COPY migrations/ migrations/
COPY wordpress-integration/copro-finance-connect/ wordpress-integration/copro-finance-connect/
COPY public/ public/
COPY docker/health.php docker/smoke.php docker/prepare.php docker/
COPY docker/launch.c /tmp/copro-launch.c
RUN cc -std=c11 -O2 -Wall -Wextra -Werror -o /usr/local/bin/copro-start /tmp/copro-launch.c \
    && rm /tmp/copro-launch.c \
    && mv /usr/local/bin/php /usr/local/bin/php-real \
    && ln -s copro-start /usr/local/bin/php

RUN chmod -R u=rwX,go=rX /var/www/copro-finance \
    && install -d -o www-data -g www-data -m 0700 "$APACHE_RUN_DIR" "$APACHE_LOCK_DIR" \
    && COPRO_FINANCE_PROXY_CIDR=127.0.0.1/32 apache2ctl -t
USER www-data
RUN php docker/health.php --build

EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=8s --start-period=20s --retries=3 CMD ["php","docker/health.php"]
CMD ["copro-start"]
