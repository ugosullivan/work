# Deploying to Dokploy

## How it works

- Dokploy runs only `docker-compose.yml`. `docker-compose.override.yml` is for local development and is ignored.
- `services/php/Dockerfile` builds the `prod` target. It copies `app/` into the image, runs `composer install --no-dev` and publishes Filament's assets. No bind mounts are used.
- Three containers run (the app one also creates or updates the admin user on start):
  - `app`: nginx + php-fpm on port 8080. On start it runs migrations and caches config, routes and views (`AUTORUN_ENABLED`).
  - `scheduler`: `php artisan schedule:work`. It runs `shifts:remind` every minute, which sends the "Log your shift" notifications. It also runs `shifts:complete` every 10 minutes, which logs shifts still unlogged a day after they end as worked as scheduled. If this container is down, no reminders go out.
  - `db`: MySQL 8.4, stored in the `mysqldb` volume. On every start, `services/mysql/ensure-user.sh` creates or updates the app user and database from `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD`.
- Uploaded files and logs are stored in the `storage` volume.
- `.env` is never committed. In Dokploy, the **Environment** tab becomes that file.

## First deploy

1. Push the repo:
   ```sh
   git remote add origin https://github.com/ugosullivan/work.git
   git branch -M main
   git push -u origin main
   ```
2. In Dokploy, open **Create Service → Compose**. Choose GitHub as the source, select the repo and the `main` branch, and set the compose path to `./docker-compose.yml`.
3. In the **Environment** tab, paste `.env.example` and change these values:
   ```env
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://work.ugosullivan.com
   APP_KEY=base64:...        # generate locally: scripts/env.sh artisan key:generate --show
   DB_PASSWORD=<openssl rand -hex 24>   # letters, digits, _ . - only
   ADMIN_EMAIL=<you>
   ADMIN_PASSWORD=<strong random>
   HUB_API_TOKEN=<openssl rand -hex 32>   # the hub uses the same value (Settings → Sites)
   WIDGET_API_TOKEN=<openssl rand -hex 32>   # a different value, for the iPhone widget (docs/WIDGET.md)
   NTFY_URL=https://ntfy.ugosullivan.com
   NTFY_TOKEN=tk_...                        # the "work" ntfy user's token (docs/NOTIFICATIONS.md)
   NTFY_TOPIC=work
   ```
   `HUB_API_TOKEN` and `WIDGET_API_TOKEN` must be different, so you can revoke one without the other.
4. In the **Domains** tab, add your domain with service `app`, port `8080` and HTTPS on. Point the domain's DNS A record at the server.
5. Click **Deploy**.
6. The admin user is created from `ADMIN_EMAIL` / `ADMIN_PASSWORD` each time the `app` container starts (`services/php/admin-user.sh`), so changing the password only needs a redeploy. Look for `admin-user:` lines in the `app` logs. To run it by hand, open a terminal on the `app` container:
   ```sh
   cd /var/www/html && php artisan db:seed --force   # the terminal opens in /, not the app folder
   ```
7. Log in at `https://work.ugosullivan.com/admin`, then set up two-factor authentication from your profile.
8. Add your jobs under **Jobs**: Caprinos with its £9 rate and an **Insurance** deduction, **Per month worked**, then the Poole job.
9. In the hub, add the site under **Settings → Sites** with key `work` and the `HUB_API_TOKEN`.
10. Send a test notification from the `app` container: `cd /var/www/html && php artisan ntfy:test`.

## Updating

Push to `main`, then click **Deploy**. You can turn on **Autodeploy** so every push deploys on its own. Migrations run automatically on start.

## Gotchas

- Fill in the **Environment** tab before the first deploy. If `DB_DATABASE`, `DB_USERNAME` or `DB_PASSWORD` is empty, the deploy stops with a "Set DB_... in the environment" error and nothing gets half-created.
- You can change `DB_PASSWORD` later. The next deploy updates the MySQL user to match, so "Access denied for user" after a deploy is no longer expected. If it does happen, check the `db` container logs for `ensure-user:` lines.
- Don't delete the `mysqldb` volume. It holds all your data.
- Back up the database from Dokploy's **Volume Backups**, or run `mysqldump` from the `db` container.
