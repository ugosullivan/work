# Work

Tracks shifts for each job: the rota you're given, what you actually worked, and the hours and pay that come from them. It uses the same Laravel, Filament and Docker setup as the Me Hub (me.ugosullivan.com), and exposes a small read-only API so the hub can show it in its **Work** section.

## How it works

1. **Jobs** (Jobs page): one per employer, with an hourly rate, a default break, whether breaks are paid, how long after a shift to remind you (default 20 minutes), and fixed **deductions** such as Caprinos' monthly insurance.
2. **Shifts** (Shifts page): add them by hand, **Copy a week**, or **Import CSV** ([docs/CSV.md](docs/CSV.md)). Imported shifts arrive as **drafts**: check them in the Drafts tab, then **Confirm**.
3. **After each shift** the site sends a push notification through ntfy ([docs/NOTIFICATIONS.md](docs/NOTIFICATIONS.md)):
   - **Worked as scheduled** logs it from the lock screen.
   - **Adjust times**, or tapping the notification, opens the shift's log page to enter when you started and finished, and any break.
   - **Missed** and **Cancelled** are on the shift's menu.
   - If you don't log it, a day after it ends it is logged as **worked as scheduled** automatically, so its hours and pay count in the totals. Mark it **Missed** or change its times if that's wrong.
4. **When you're paid**, use **Mark paid** on a worked shift, or select several and mark them together. The **Unpaid** tab lists worked shifts still to be paid. This is a record only: it doesn't change the totals.
5. **Totals** (Totals page): scheduled vs worked hours, days, the difference, expected and gross pay, deductions and net pay, per job and in total, for this or last week or month, this year, or custom dates.
6. **iPhone widget**: next shift, hours this week, net pay this month ([docs/WIDGET.md](docs/WIDGET.md)).

### Rules the numbers follow

- A shift belongs to the day it **starts**. An end time at or before the start is the next day (17:00–03:00).
- Times are Europe/London, and lengths are real time, so a night shift across a clock change is an hour shorter or longer.
- **Hours** are after the break. **Pay** adds the break back if the job pays breaks. A shift's own rate beats the job's.
- **Scheduled** counts scheduled, worked and missed shifts. Drafts and cancelled shifts count nowhere.
- **Difference** is worked minus scheduled, over shifts already logged as worked or missed.
- **Deductions** per week or month are taken once for each week or month with a worked shift, and counted on its first worked shift. So weeks add up to their month, and a month you don't work has no insurance.
- When you log times, each one goes on whichever day puts it nearest the scheduled time. So 03:40 after a 17:00–03:00 shift is the next morning.

## Layout

```
app/                         the Laravel project (mounted into the container)
  app/Models                 Job, Shift
  app/Support                ShiftCsv (import), WorkTotals (hours and pay), WorkPeriod, Format
  app/Filament               Jobs, Shifts (+ the Log shift page), Totals, the dashboard widget
  app/Http/Controllers/Api   hub API, widget API, the signed "Worked as scheduled" link
services/php/Dockerfile      one image, two targets: dev (bind mount) and prod (code baked in)
docker-compose.yml           production stack: app, scheduler, db. Dokploy uses only this file
docker-compose.override.yml  local-only extras: port 8082, live code mount, local DB folder
scripts/                     env.sh / env.cmd helpers (see Commands)
docs/                        DEPLOY, CSV, NOTIFICATIONS, WIDGET, and the widget script
```

## Commands

Use `scripts/env.sh <command>` on Linux/Mac and `scripts\env <command>` on Windows.

| Command | Does |
| --- | --- |
| `init` | Copy `.env.example` to `.env` if missing, build images, install packages, generate `APP_KEY`, migrate, seed the admin user. Safe to re-run. |
| `up` / `down` | Start / stop the stack. The app is at http://localhost:8082/admin (the hub uses 8080, placement 8081) |
| `shell` | Open a shell in the app container |
| `artisan <args>` | Run artisan in the app container, for example `artisan test` |
| `logs` | Follow logs |

Log in with `ADMIN_EMAIL` / `ADMIN_PASSWORD` from `.env`.

The scheduler container runs `shifts:remind` every minute and `shifts:complete` every 10 minutes.

## Hub API

The hub reads from these endpoints. Each request must send `Authorization: Bearer <HUB_API_TOKEN>`. If `HUB_API_TOKEN` is empty, the API is switched off. The limit is 60 requests a minute.

| Endpoint | Returns |
| --- | --- |
| `GET /api/hub/summary` | The standard summary every site returns. `stats`: worked this week, next shift, needs times, net pay this month. `agenda`: shifts in the next 14 days, and ended shifts still waiting for times. |
| `GET /api/hub/jobs` | `{ data: [{ id, name, hourly_rate, is_active }] }` |
| `GET /api/hub/shifts` | `{ data: [ ...shifts ], meta: { page, per_page, last_page, total } }`. Optional query: `from`, `to` (dates), `job` (id), `status[]=worked`, `needs_times=1`, `per_page` (max 100), `page` |
| `GET /api/hub/totals` | `{ data: { rows: [ ...per job ], total: {...} }, meta: { from, to } }`. Optional query: `from`, `to` (default this month), `job` |

To connect this site to the hub, open the hub's **Settings → Sites** page and add it with key `work`, this site's URL, and the same token. The hub then shows the stats on its dashboard, the agenda on its Calendar, and the shifts and totals under **Work**.

Other endpoints:

| Endpoint | Auth | Used by |
| --- | --- | --- |
| `GET /api/widget/summary` | `Bearer <WIDGET_API_TOKEN>` | the iPhone widget |
| `POST /api/shifts/{id}/confirm?expires=…&signature=…` | the signed URL itself | the reminder's "Worked as scheduled" button |

Try it locally:

```sh
curl -H "Authorization: Bearer $HUB_API_TOKEN" http://localhost:8082/api/hub/summary
```
