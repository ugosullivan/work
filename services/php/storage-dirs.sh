#!/bin/sh
# Production only: the "storage" volume can start empty on a new server,
# so make sure Laravel's folders exist before anything writes to them.
if [ "${APP_ENV:-}" = "production" ]; then
  mkdir -p \
    /var/www/html/storage/app/public \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs
  chmod -R ug+rwX /var/www/html/storage
fi
