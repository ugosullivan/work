#!/bin/sh
# Runs inside the app container; called by `env.sh init` and `env.cmd init`
# so both OS entry points share one implementation. Safe to re-run.
# The repo root is mounted at /repo so the root .env can be updated.
set -eu
cd /var/www/html

if [ ! -f artisan ]; then
  echo "==> Scaffolding Laravel into app/"
  composer create-project --no-scripts --no-interaction --prefer-dist "laravel/laravel:^13.0" .
  # One env file (the root .env), no Node/Vite, one README at the repo root.
  rm -rf .env .env.example .npmrc package.json vite.config.js resources/css resources/js \
    README.md AGENTS.md CLAUDE.md
fi
rm -rf .git

echo "==> Composer install"
composer install --no-interaction --no-progress

if ! grep -q '"filament/filament"' composer.json; then
  echo "==> Installing Filament"
  composer require "filament/filament:^5.0" --no-interaction --no-progress
  php artisan filament:install --panels --no-interaction
fi

if ! grep -q '^APP_KEY=base64:' /repo/.env; then
  echo "==> Generating APP_KEY into the root .env"
  key="$(php artisan key:generate --show --no-interaction)"
  sed -i "s|^APP_KEY=.*|APP_KEY=${key}|" /repo/.env
  export APP_KEY="$key"
fi

echo "==> Migrating and seeding"
php artisan migrate --force
php artisan db:seed --force
echo "==> Done. Run 'up' and open http://localhost:8082/admin"
