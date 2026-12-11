# One image for app and scheduler: nginx + php-fpm.
# "dev" expects ./app bind-mounted; "prod" bakes the code in.
FROM serversideup/php:8.3-fpm-nginx AS base

USER root
RUN install-php-extensions intl gd bcmath
COPY --chmod=755 services/php/storage-dirs.sh /etc/entrypoint.d/40-storage-dirs.sh
COPY --chmod=755 services/php/admin-user.sh /etc/entrypoint.d/60-admin-user.sh
USER www-data

FROM base AS dev

FROM base AS prod
ENV PHP_OPCACHE_ENABLE=1
COPY --chown=www-data:www-data app/ /var/www/html/
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-progress \
 && php artisan filament:assets
