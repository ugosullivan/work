#!/bin/sh
# Entrypoint for the db container. Runs on EVERY start, before MySQL.
#
# MySQL's own MYSQL_USER/MYSQL_PASSWORD only apply when the data volume is
# first created. If a deploy ever ran before the env was filled in, the volume
# was left with no user or the wrong password and the app failed with
# "Access denied" forever. Instead, this hands MySQL an --init-file that makes
# the database and user match DB_DATABASE / DB_USERNAME / DB_PASSWORD each
# time it starts, so the env is always the source of truth.
set -eu

: "${DB_DATABASE:?DB_DATABASE is not set}"
: "${DB_USERNAME:?DB_USERNAME is not set}"
: "${DB_PASSWORD:?DB_PASSWORD is not set}"

# Values go straight into SQL, so allow only safe characters.
for value in "$DB_DATABASE" "$DB_USERNAME" "$DB_PASSWORD"; do
  case "$value" in
    *[!A-Za-z0-9_.-]*)
      echo "ensure-user: DB_DATABASE, DB_USERNAME and DB_PASSWORD may only use letters, digits, _ . - (use openssl rand -hex 24 for the password)" >&2
      exit 1
      ;;
  esac
done

cat > /tmp/ensure-user.sql <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_DATABASE}\`;
CREATE USER IF NOT EXISTS '${DB_USERNAME}'@'%' IDENTIFIED BY '${DB_PASSWORD}';
ALTER USER '${DB_USERNAME}'@'%' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON \`${DB_DATABASE}\`.* TO '${DB_USERNAME}'@'%';
SQL
chmod 644 /tmp/ensure-user.sql

exec docker-entrypoint.sh mysqld --init-file=/tmp/ensure-user.sql
