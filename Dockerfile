FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --ignore-platform-req=ext-mysqli

FROM php:8.5-apache
RUN apt-get update \
    && apt-get install -y --no-install-recommends libjpeg62-turbo-dev libpng-dev \
    && docker-php-ext-configure gd --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd mysqli \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php.ini /usr/local/etc/php/conf.d/phptournois.ini
COPY docker/apache.conf /etc/apache2/conf-enabled/phptournois.conf
RUN a2enmod headers
COPY . /var/www/html
COPY --from=vendor /app/vendor /var/www/html/vendor
COPY docker/config.php /var/www/html/config.php

# Seuls les dossiers de dépôt sont modifiables par le serveur web.
RUN mkdir -p images/album include/export matchs images/avatars/tmp \
    && rm -f install.php update.php \
    && chmod +x docker/entrypoint.sh \
    && chown -R www-data:www-data images/album images/avatars include/export matchs

HEALTHCHECK --interval=10s --timeout=5s --start-period=30s --retries=6 \
    CMD curl -fsS -o /dev/null http://127.0.0.1/ || exit 1
ENTRYPOINT ["/var/www/html/docker/entrypoint.sh"]
CMD ["apache2-foreground"]
