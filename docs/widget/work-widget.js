// Work widget for iPhone, run by the Scriptable app (https://scriptable.app).
// Setup: docs/WIDGET.md. Shows the next shift, hours this week, net pay this
// month, and how many shifts are waiting for times. Tapping it opens the site.
//
// Sizes: small and medium home-screen widgets, and the rectangular lock-screen one.

const BASE_URL = "https://work.ugosullivan.com";
const KEY = "work_widget_token"; // the WIDGET_API_TOKEN, kept in the iOS Keychain

async function token() {
  if (Keychain.contains(KEY) && !(config.runsInApp && args.queryParameters.reset)) {
    return Keychain.get(KEY);
  }
  if (!config.runsInApp) {
    return null; // can't ask from inside a widget; run the script once in the app
  }
  const alert = new Alert();
  alert.title = "Work widget";
  alert.message = "Paste the WIDGET_API_TOKEN from the work site's environment.";
  alert.addSecureTextField("Token");
  alert.addAction("Save");
  alert.addCancelAction("Cancel");
  if ((await alert.present()) === -1) return null;
  const value = alert.textFieldValue(0).trim();
  Keychain.set(KEY, value);
  return value;
}

async function load(apiToken) {
  const request = new Request(`${BASE_URL}/api/widget/summary`);
  request.headers = { Authorization: `Bearer ${apiToken}`, Accept: "application/json" };
  request.timeoutInterval = 15;
  const body = await request.loadJSON();
  if (request.response.statusCode !== 200) {
    throw new Error(request.response.statusCode === 401 ? "Wrong token. Run the script in the app with ?reset=1." : `HTTP ${request.response.statusCode}`);
  }
  return body.data;
}

const amber = new Color("#f59e0b");
const muted = Color.dynamic(new Color("#6b7280"), new Color("#9ca3af"));

function text(stack, value, size, options = {}) {
  const t = stack.addText(String(value));
  t.font = options.bold ? Font.boldSystemFont(size) : Font.systemFont(size);
  if (options.color) t.textColor = options.color;
  t.lineLimit = 1;
  t.minimumScaleFactor = 0.7;
  return t;
}

function build(data, error) {
  const family = config.widgetFamily ?? "medium";
  const w = new ListWidget();
  w.url = `${BASE_URL}/admin/shifts`;
  w.refreshAfterDate = new Date(Date.now() + 15 * 60 * 1000);

  if (error || !data) {
    text(w, "Work", 13, { bold: true });
    text(w, error ?? "Open Scriptable to set the token", 11, { color: muted });
    return w;
  }

  const next = data.next_shift;
  const nextLine = next ? `${next.day} ${next.range}` : "No shifts booked";

  if (family === "accessoryRectangular") {
    text(w, next ? `${next.job} · ${nextLine}` : nextLine, 13, { bold: true });
    text(w, `${data.week.actual} of ${data.week.scheduled} this week`, 12);
    if (data.needs_times > 0) text(w, `${data.needs_times} to log`, 12);
    return w;
  }

  w.setPadding(14, 14, 14, 14);
  const header = w.addStack();
  text(header, "WORK", 11, { bold: true, color: amber });
  header.addSpacer();
  if (data.needs_times > 0) text(header, `${data.needs_times} to log`, 11, { bold: true, color: amber });

  w.addSpacer(6);
  text(w, nextLine, family === "small" ? 15 : 17, { bold: true });
  if (next) text(w, `${next.job} · ${next.hours}`, 12, { color: muted });
  w.addSpacer();

  const row = w.addStack();
  const week = row.addStack();
  week.layoutVertically();
  text(week, "This week", 11, { color: muted });
  text(week, `${data.week.actual} / ${data.week.scheduled}`, 14, { bold: true });

  if (family !== "small") {
    row.addSpacer();
    const month = row.addStack();
    month.layoutVertically();
    text(month, `${data.month.name} net`, 11, { color: muted });
    text(month, data.month.net, 14, { bold: true });
  }

  return w;
}

let data = null;
let error = null;
try {
  const apiToken = await token();
  if (apiToken) data = await load(apiToken);
} catch (e) {
  error = e.message;
}

const widget = build(data, error);
if (config.runsInWidget) {
  Script.setWidget(widget);
} else {
  await widget.presentMedium();
}
Script.complete();
