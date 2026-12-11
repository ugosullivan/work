# iPhone widget

The widget shows your next shift, hours worked this week out of hours scheduled, net pay this month, and how many shifts are waiting for times. Tapping it opens the Shifts page. It runs in the free **Scriptable** app and reads `GET /api/widget/summary` with its own token, `WIDGET_API_TOKEN`, which is separate from the hub's token.

## Setup

1. Set `WIDGET_API_TOKEN` in the site's Dokploy environment (`openssl rand -hex 32`) and redeploy. If it's empty, the widget API is off.
2. Install **Scriptable** from the App Store.
3. In Scriptable, tap **+**, name the script **Work**, and paste in [widget/work-widget.js](widget/work-widget.js). If the site isn't at `https://work.ugosullivan.com`, change `BASE_URL` at the top.
4. Run the script once in the app. It asks for the token and saves it in the iOS Keychain, not in the script. Then it shows a preview.
5. On the home screen, long-press, tap **+**, choose **Scriptable**, and add a small or medium widget. Long-press it, tap **Edit Widget** and pick the **Work** script.
6. Optional: on the lock screen, add Scriptable's rectangular widget and pick **Work** the same way.

iOS decides when widgets refresh. The script asks for every 15 minutes, but in practice it's often less frequent.

## Changing the token

Change `WIDGET_API_TOKEN` and redeploy. Then in Scriptable run the script with the `reset` parameter: long-press it, choose **Share** or **Copy URL**, and open `scriptable:///run/Work?reset=1`. Paste the new token when asked.

## What it reads

```json
{
  "data": {
    "week": { "actual": "10h", "scheduled": "30h", "actual_minutes": 600, "scheduled_minutes": 1800, "days_worked": 1 },
    "month": { "name": "December", "gross_pay": 90, "deductions": 25, "net_pay": 65, "net": "£65.00" },
    "next_shift": { "job": "Caprinos", "day": "Tomorrow", "range": "17:00–03:00", "hours": "10h", "starts_at": "…", "ends_at": "…" },
    "needs_times": 1
  }
}
```
