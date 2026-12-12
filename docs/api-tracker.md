# Desktop Tracker API — AsuraTrack

API for the **AsuraTrack** desktop app (Windows / macOS). Each employee signs in on their own computer; every request acts only on that employee.

**Base URL:** `https://<your-domain>/api/tracker`
**Headers:** `Authorization: Bearer <token>` · `Content-Type: application/json` · `Accept: application/json`

> This is separate from the kiosk/biometric API in [api-external.md](./api-external.md). Kiosk tokens (`external:timekeeping`) can write logs for any employee and are **rejected** here; desktop tokens (`tracker:employee`) are rejected on `/api/external/*`. Neither kind of token works on the internal `/api/*` routes used by the TimeSync web app (`403`, `code: "api_token_not_allowed"`). See [api-timelogs.md](./api-timelogs.md) for how punches become time logs.

---

## Contents

- [Rules that apply to every request](#rules-that-apply-to-every-request)
- [Authentication](#authentication)
- [Bootstrap](#bootstrap)
- [Punches](#punches)
- [Activity intervals](#activity-intervals)
- [Idle logs](#idle-logs)
- [Screenshots](#screenshots)
- [Recommended sync workflow](#recommended-sync-workflow)
- [Error reference](#error-reference)

---

## Rules that apply to every request

| Rule | Detail |
|---|---|
| Self-scoped | The employee is always the token owner. Sending `user_id` is a `422` validation error. |
| AsuraTrack add-on must be on | A super admin switches it on in *Admin > Users > Add-ons*. While off, sign-in is refused and existing tokens get `403`, `code: asuratrack_addon_disabled`. |
| Desktop App must be allowed | An admin must tick **Desktop App** in *Admin > Users > Clock-in Method* (one AsuraTrack seat each). Unticking it blocks existing tokens immediately (`403`, `code: desktop_clock_in_disabled`). |
| Employees only | Only users with the `employee` role can use the app. |
| UTC timestamps | Send ISO 8601 with a `Z` suffix. Other offsets are not converted. |
| Work date | `date` is the **local shift-start date** (`APP_LOCAL_TIMEZONE`, default Asia/Manila). For a 22:00–06:00 shift every punch, including the 06:00 clock-out, uses the start date. |
| Idempotency | Punches use `device_log_id`; activity, idle and screenshots use `client_uuid`. Re-sending the same id is skipped, so retries are safe. |
| Payroll | Punches write the same `time_logs` / `time_log_punches` rows as web and biometric clock-ins. Activity, idle time and screenshots are stored separately and never change time logs or pay. |

---

## Authentication

### POST `/auth/token`

No `Authorization` header. Limited to 10 requests per minute per IP.

```json
{ "email": "juan.dela.cruz@company.com", "password": "secret", "device_name": "MARK-LAPTOP" }
```

**`200 OK`**

```json
{ "token": "7|abc…", "user": { "id": 12, "name": "Juan Dela Cruz", "email": "juan.dela.cruz@company.com" } }
```

Store the token with the OS keystore (`electron.safeStorage`). **One active session per employee:** issuing a token revokes the employee's earlier desktop tokens (kiosk tokens are not affected).

| Status | When |
|---|---|
| `422` | Wrong email or password (`errors.email`) |
| `403` | AsuraTrack add-on off; not an employee; still on the temporary password (sign in to the web app first); Desktop App not allowed |
| `429` | Rate limit |

### DELETE `/auth/token`

Revokes the current token. **`204 No Content`.** Flush the local queues first.

---

## Bootstrap

### GET `/bootstrap`

Call on start-up, every 15 minutes, and after reconnecting. **`200 OK`**:

```json
{
  "data": {
    "user": { "id": 12, "first_name": "Juan", "last_name": "Dela Cruz", "name": "Juan Dela Cruz", "email": "juan@company.com" },
    "workspace": { "name": "TimeSync", "url": "https://skybridge.example.com" },
    "app_local_timezone": "Asia/Manila",
    "server_time": "2026-12-12T01:00:00.000000Z",
    "local_date": "2026-12-12",
    "has_stale_open_time_log": false,
    "tracker_settings": {
      "screenshot_interval_minutes": 10, "screenshot_blur": false, "multi_monitor_mode": "active",
      "idle_threshold_minutes": 5, "auto_pause_minutes": 15, "early_clock_in_minutes": 30
    },
    "clock_in_methods": { "user_id": 12, "allow_web": false, "allow_biometric": true, "allow_desktop": true, "updated_at": "…" },
    "schedule": { "work_days": ["Mon","Tue","Wed","Thu","Fri"], "shift_start": "08:00", "shift_end": "17:00", "time_by_day": [], "schedule_type": "standard", "…": "…" },
    "schedule_overrides": [ { "date": "2026-12-24", "promotes_to_workday": false, "demotes_to_restday": true, "shift_start": null, "shift_end": null, "note": "…", "…": "…" } ],
    "break_config": { "break_allowed": true, "break_count": 2, "break_duration_minutes": 15, "lunch_duration_minutes": 60, "…": "…" },
    "today_time_log": { "id": 841, "date": "2026-12-12", "status": "active", "…": "…" },
    "open_time_log": { "id": 841, "date": "2026-12-12", "status": "active", "…": "…" }
  }
}
```

| Field | Notes |
|---|---|
| `tracker_settings` | Already resolved (employee override → team override → company default). `screenshot_interval_minutes: 0` means screenshots are off. |
| `schedule_overrides` | From yesterday to 30 days ahead. Check these before `time_by_day` and the default shift. |
| `today_time_log` | The log for `local_date`, or `null`. Same shape as the [TimeLog object](./api-timelogs.md#the-timelog-object). |
| `open_time_log` | A shift clocked in within the last 16 hours and not clocked out (may be yesterday's overnight shift), or `null`. |
| `has_stale_open_time_log` | `true` when the employee's latest open log is older than 16 hours. Do not offer new punches; ask the employee to file an Attendance Correction. |
| `server_time` | Compare with the device clock; warn the employee if they differ by more than 2 minutes. |

---

## Punches

### POST `/punches`

1–100 punches. They are processed in timestamp order, so an offline queue can be sent in any order.

```json
{
  "client_time": "2026-12-12T01:00:03Z",
  "punches": [
    { "device_log_id": "0b6c…", "date": "2026-12-12", "timestamp": "2026-12-12T00:02:00Z", "log_type": "clock_in", "is_realtime": true }
  ]
}
```

| Field | Required | Notes |
|---|---|---|
| `client_time` | — | The device clock (UTC) when the request was sent. Used to detect clock drift on offline punches. |
| `punches.*.device_log_id` | ✅ | UUID, generated once per punch and reused on retries |
| `punches.*.date` | ✅ | Local shift-start date. Must be the timestamp's local date or the day before. |
| `punches.*.timestamp` | ✅ | UTC |
| `punches.*.log_type` | ✅ | Prefer the explicit types `clock_in`, `clock_out`, `lunch_start`, `lunch_end`, `break_start`, `break_end`. Explicit lunch and short-break events are stored in the existing `time_log_punches` enum as `break_out` / `break_in`, but folded by their explicit type, so a short break before lunch stays a short break. The legacy `clock_in`, `break_out`, `break_in`, `clock_out` values remain supported for existing clients; their first break pair is still treated as lunch and later pairs as short breaks. |
| `punches.*.is_realtime` | — | `true` when sent at the moment of the punch |

**Clock-skew protection**

- Real-time punches more than **2 minutes** from the server clock are refused for that entry (`code: clock_skew`). Ask the employee to fix the computer clock.
- Offline punches are accepted. If `client_time` is more than 2 minutes from the server clock, or a punch is in the future, the punch is **flagged** and a warning appears in the Work Activity drawer for managers.

The desktop app must enforce the same rules as the web My Time page (one lunch, break quota from completed short breaks and `break_config`, no duplicate clock-in, no clock-out while on lunch, and close an open short break before clocking out). On a short break, the app may send `break_end` or `clock_out`; the server automatically closes that open break at the clock-out timestamp. Explicit punches retain their requested types in the batch response; stored `time_log_punches.log_type` remains the existing four-value enum.

**`200 OK`** (unwrapped)

```json
{
  "applied": 1, "skipped": 0, "failed": 0,
  "results": [
    { "device_log_id": "0b6c…", "log_type": "clock_in", "date": "2026-12-12", "status": "ok", "result": "applied", "flagged": false, "time_log_status": "active" }
  ],
  "current_time_log": { "id": 841, "date": "2026-12-12", "status": "active" }
}
```

| Result | Meaning | Desktop action |
|---|---|---|
| `status: ok`, `result: applied` | Stored | Mark synced |
| `status: ok`, `result: skipped` | Already received | Mark synced |
| `status: error`, `code: invalid_date` | `date` is not the shift-start date | Do not retry unchanged; log it |
| `status: error`, `code: clock_skew` | Real-time punch too far from server time | Fix the clock, then resend |
| `status: error`, `code: failed` | Server error | Retry later |

`results` are in timestamp order — match them by `device_log_id`. Validation of the request shape is all-or-nothing (`422`).

---

## Activity intervals

### POST `/activity/batch`

Up to 200 one-minute buckets. Send every 5 minutes and on clock-out. **Counts only** — never keystrokes, typed text or clipboard contents.

```json
{
  "intervals": [
    { "client_uuid": "c1…", "date": "2026-12-12", "recorded_at": "2026-12-12T01:00:00Z",
      "keyboard_count": 42, "mouse_count": 18, "activity_percent": 76,
      "active_app": "Google Chrome", "window_title": "TimeSync — Timesheets", "is_idle": false }
  ]
}
```

| Field | Rules |
|---|---|
| `keyboard_count`, `mouse_count` | Integers 0–100000 |
| `activity_percent` | 0–100 |
| `active_app` | ≤ 150 characters |
| `window_title` | ≤ 255 characters (truncate on the device) |

**`200 OK`** (unwrapped)

```json
{ "accepted": 1, "skipped": 0, "current_time_log": { "id": 841, "date": "2026-12-12", "status": "active" } }
```

If `current_time_log` is `null` or `clocked_out`, the shift was closed elsewhere (web or biometric terminal): stop monitoring.

---

## Idle logs

### POST `/idle-logs`

Up to 50 idle blocks.

```json
{
  "idle_logs": [
    { "client_uuid": "d4…", "date": "2026-12-12", "started_at": "2026-12-12T02:00:00Z", "ended_at": "2026-12-12T02:12:00Z",
      "duration_minutes": 12, "resolution": "resumed", "note": "Phone call" }
  ]
}
```

`resolution`: `resumed`, `switched_to_break`, `auto_paused`. `ended_at` must be on or after `started_at`; `note` ≤ 255 characters. Response has the same shape as activity. Idle blocks appear on **Idle Reports** and are never deducted from pay.

---

## Screenshots

Images go straight from the desktop to the private Cloudflare R2 bucket; TimeSync only issues short-lived signed URLs.

### POST `/screenshots/presign`

```json
{ "client_uuid": "e7…", "date": "2026-12-12", "captured_at": "2026-12-12T01:10:00Z",
  "screen_index": 0, "mime_type": "image/webp", "is_blurred": true, "activity_percent": 70 }
```

**`201 Created`** (new) or **`200 OK`** (retry for the same `client_uuid`)

```json
{
  "data": {
    "screenshot_id": 3051, "client_uuid": "e7…", "status": "pending",
    "upload_url": "https://<account>.r2.cloudflarestorage.com/<bucket>/…&X-Amz-Signature=…",
    "upload_headers": { "Content-Type": "image/webp" },
    "expires_at": "2026-12-12T01:15:00.000000Z"
  }
}
```

Upload with `PUT upload_url`, the body being the image bytes and the `Content-Type` header from `upload_headers`. The URL expires after **5 minutes**; request a new one if it does. The storage path is chosen by the server (`{R2_PREFIX}/screenshots/{user_id}/{date}/{client_uuid}.webp`) and is never accepted from the client. If the upload already completed, the response has `status: uploaded` and no `upload_url`.

| Status | When |
|---|---|
| `422` | Screenshots are turned off for the employee (`screenshot_interval_minutes: 0`), or the `client_uuid` belongs to someone else |
| `503` | R2 is not configured on the server — keep the file queued |

### POST `/screenshots/confirm`

```json
{ "screenshot_id": 3051 }
```

**`200 OK`** — `data.status: "uploaded"`. The server checks the object exists in R2 and records its size. Delete the local file after this succeeds.

| Status | When |
|---|---|
| `422` | Object not found in R2 — upload again with a fresh presigned URL |
| `404` | Not your screenshot |

Only `uploaded` screenshots appear in the Work Activity drawer. Employees can view but never delete them.

---

## Recommended sync workflow

```
Start / reconnect
  ├─ POST /auth/token (first run only; token kept in the OS keystore)
  ├─ GET  /bootstrap  → settings, schedule, overrides, break rules, open shift
  └─ Flush queues in this order:
       1. POST /punches              (≤100 per call)
       2. POST /activity/batch       (≤200) and POST /idle-logs (≤50)
       3. Screenshots: presign → PUT to R2 → confirm → delete local file

While online
  ├─ Each punch → POST /punches with is_realtime: true (retry every 30 s if it fails)
  ├─ Every 5 min (and on clock-out) → activity + idle batches
  ├─ Every 15 min → GET /bootstrap
  └─ Stop monitoring when current_time_log is null or clocked_out

Sign out
  └─ Flush all queues, then DELETE /auth/token
```

---

## Error reference

| Status | Meaning |
|---|---|
| `200` / `201` | Success (`201`: new screenshot row) |
| `204` | Token revoked |
| `401` | Missing, invalid or revoked token |
| `403` | Not a desktop token (`code: tracker_token_required`), AsuraTrack add-on off (`code: asuratrack_addon_disabled`), desktop app no longer allowed (`code: desktop_clock_in_disabled`), or not eligible at sign-in |
| `404` | Resource is not yours or does not exist |
| `422` | Validation failed — see `errors` |
| `429` | Too many token requests |
| `503` | Screenshot storage not configured |
