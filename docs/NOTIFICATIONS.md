# Shift reminders (ntfy)

After every scheduled shift, the site sends a **Log your shift** push notification through your self-hosted ntfy server, the one set up in the hub's `docs/NOTIFICATIONS.md`.

- **When:** the job's **Remind me after the shift ends** minutes after the scheduled end (default 20). The scheduler checks every minute, and each shift is reminded once. Moving a shift's times resets that, so it reminds after the new end.
- **Not reminded:** drafts, shifts you've already logged, and shifts that ended more than a day ago. That way an old rota imported late doesn't send a burst of notifications.
- **Buttons:**
  - **Worked as scheduled** logs the shift from the lock screen. It calls a signed link that works for 7 days, only for that shift, and only to log it as worked as scheduled. If you've already logged the shift, it changes nothing.
  - **Adjust times**, or tapping the notification, opens the shift's log page. You need to be logged in to the site on your phone.

## Setup

1. On the `ntfy` container, create a write-only user for this site:
   ```sh
   ntfy user add work                      # any password; the site only uses the token
   ntfy access work 'work*' write-only
   ntfy token add --label=work work        # prints tk_..., which is NTFY_TOKEN
   ```
2. In this site's Dokploy **Environment** tab, set the following, then redeploy:
   ```env
   NTFY_URL=https://ntfy.ugosullivan.com
   NTFY_TOKEN=tk_...
   NTFY_TOPIC=work
   ```
3. In the ntfy app on your iPhone, subscribe to topic `work` on `https://ntfy.ugosullivan.com`.
4. Test it from the `app` container:
   ```sh
   cd /var/www/html && php artisan ntfy:test
   ```

## Gotchas

- **No reminders at all.** Check that the `scheduler` container is running, and look at its logs for `Reminded:` lines. Then run `php artisan shifts:remind` by hand on the `app` container.
- **The "Worked as scheduled" button does nothing, or shows an error.** A 403 means the link is older than 7 days, or `APP_KEY` or `APP_URL` changed since it was sent. Log the shift from the site instead.
- **Reminders arrive at the wrong time.** Times are Europe/London. Check the shift's times and the job's reminder minutes.
