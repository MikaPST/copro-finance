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
    install -d -o www-data -g www-data -m 0700 /var/lib/origine /var/lib/origine/storage

ENV APACHE_RUN_DIR=/tmp/apache2/run \
    APACHE_PID_FILE=/tmp/apache2/run/apache2.pid \
    APACHE_LOCK_DIR=/tmp/apache2/lock \
    ORIGINE_DOCKER=1 \
    ORIGINE_PORTAL=http://127.0.0.1:8080 \
    ORIGINE_PROXY_CIDR=127.0.0.1/32 \
    ORIGINE_CONFIG=/var/lib/origine/local.php \
    ORIGINE_STORAGE=/var/lib/origine/storage \
    ORIGINE_INSTALL_TOKEN_FILE=/run/secrets/installation

WORKDIR /var/www/origine
COPY LICENSE NOTICE.md ./
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/origine.ini /usr/local/etc/php/conf.d/zz-origine.ini
COPY app/ app/
COPY bin/ bin/
COPY migrations/ migrations/
COPY wordpress-integration/copro-finance-connect/ wordpress-integration/copro-finance-connect/
COPY public/ public/
COPY docker/health.php docker/smoke.php docker/prepare.php docker/

RUN chmod -R u=rwX,go=rX /var/www/origine && mkdir -p "$APACHE_RUN_DIR" "$APACHE_LOCK_DIR" && apache2ctl -t
USER www-data
RUN php docker/health.php --build

EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=8s --start-period=20s --retries=3 CMD ["php","docker/health.php"]
CMD ["apache2-foreground"]
