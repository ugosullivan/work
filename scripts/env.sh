#!/bin/sh
# Linux/Mac entry point. Same commands as scripts/env.cmd.
set -eu
cd "$(dirname "$0")/.."

cmd="${1:-}"
[ $# -gt 0 ] && shift

case "$cmd" in
  init)
    [ -f .env ] || cp .env.example .env
    mkdir -p app volumes/state/mysql
    docker compose build
    docker compose run --rm -v "$PWD:/repo" app sh /repo/scripts/init.sh
    ;;
  up)      docker compose up -d ;;
  down)    docker compose down ;;
  shell)   docker compose exec app bash ;;
  artisan) docker compose exec app php artisan "$@" ;;
  logs)    docker compose logs -f "$@" ;;
  *)
    echo "Usage: scripts/env.sh {init|up|down|shell|artisan <args>|logs}"
    exit 1
    ;;
esac
