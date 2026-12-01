# Image unique : FrankenPHP = serveur web (Caddy) + PHP 8.3 dans un seul conteneur.
FROM dunglas/frankenphp:1-php8.3

# Extensions PHP nécessaires : MySQL, intl (dates/formatage), zip (composer), opcache (perf).
RUN install-php-extensions pdo_mysql intl zip opcache

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/php/app.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/app-entrypoint

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    SERVER_NAME=":80"

WORKDIR /app

# Dépendances d'abord (couche mise en cache tant que composer.lock ne change pas).
COPY composer.json composer.lock symfony.lock ./
RUN composer install --prefer-dist --no-progress --no-interaction --no-scripts --no-autoloader

# Puis le code.
COPY . .
RUN composer dump-autoload --no-interaction

ENTRYPOINT ["app-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
