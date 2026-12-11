#!/bin/sh
# Production only: create or update the admin user from ADMIN_EMAIL /
# ADMIN_PASSWORD on every start, so nobody has to run db:seed by hand.
# Runs after serversideup's 50-laravel-automations (migrations), and only
# in the app container (AUTORUN_ENABLED), not the scheduler.
if [ "${APP_ENV:-}" = "production" ] && [ "${AUTORUN_ENABLED:-}" = "true" ]; then
  echo "admin-user: syncing admin account from ADMIN_EMAIL"
  php /var/www/html/artisan db:seed --force \
    || echo "admin-user: WARNING could not seed the admin user (is ADMIN_EMAIL/ADMIN_PASSWORD set?)"
fi
