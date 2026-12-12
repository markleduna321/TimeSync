# Time Log API Reference

This document covers every API that reads or writes employee time logs in TimeSync.

| Surface | Base URL | Auth | Used by |
|---|---|---|---|
| [Employee Time Log API](#part-a--employee-time-log-api) | `/api/time-log` | Sanctum session cookie (SPA) | The TimeSync web app (**My Time** page) |
| [External Time Log API](#part-b--external-time-log-api-desktop--biometric) | `/api/external/time-logs` | Sanctum bearer token, ability `external:timekeeping` | Desktop timekeeping app, biometric terminals / bridge software |

> For token issuance and the employee sync endpoints (`/api/external/auth/token`, `/api/external/users`) see [api-external.md](./api-external.md).
> For a step-by-step guide on connecting a biometric device, see [biometric-integration.md](./biometric-integration.md).

---

## Contents

- [Core Concepts](#core-concepts)
  - [Data model](#data-model)
  - [Status values](#status-values)
  - [Timezones](#timezones)
  - [The TimeLog object](#the-timelog-object)
- [Part A — Employee Time Log API](#part-a--employee-time-log-api)
- [Part B — External Time Log API (Desktop / Biometric)](#part-b--external-time-log-api-desktop--biometric)
  - [Day-log endpoints](#b1-day-log-endpoints)
  - [Punch-event endpoints](#b2-punch-event-endpoints-recommended-for-biometric-devices)
- [Error Reference](#error-reference)
- [Known Behaviors & Caveats](#known-behaviors--caveats)

---

## Core Concepts

### Data model

| Table | Purpose |
|---|---|
| `time_logs` | **One row per user per date** (`UNIQUE(user_id, date)`). This is the row payroll, attendance, timesheets and reports read. |
| `time_log_punches` | Raw punch events received from the external punch endpoints. One row per event, keyed by a unique `device_log_id`. Acts as an audit trail and idempotency ledger. |

`time_logs` columns relevant to the API:

| Column | Type | Notes |
|---|---|---|
| `user_id` | FK → `users.id` | |
| `date` | date | The work date. For overnight shifts this is the date the shift **started**. |
| `clock_in` / `clock_out` | datetime (UTC) | |
| `lunch_start` / `lunch_end` | datetime (UTC) | The single lunch break per day. |
| `breaks` | JSON array | Additional short breaks: `[{ "start": ISO8601, "end": ISO8601 \| null }]` |
| `status` | string | See [Status values](#status-values). Always computed server-side. |
| `device_log_id` | UUID, nullable, unique | Last `device_log_id` applied by the external day-log endpoints. |

### Status values

| Value | Meaning |
|---|---|
| `active` | Clocked in and working |
| `on_lunch` | `lunch_start` set, `lunch_end` empty |
| `on_break` | Last entry in `breaks` has a `start` but no `end` |
| `clocked_out` | `clock_out` is set |

Typical employee lifecycle:

```
(no row) ──clock-in──► active ──lunch-start──► on_lunch ──lunch-end──► active
                         │  ▲                                            │
              break-start│  │break-end                                   │clock-out
                         ▼  │                                            ▼
                       on_break ────────────clock-out──────────────► clocked_out
```

### Timezones

- **All datetimes are stored and returned in UTC.** Responses use ISO 8601 with microseconds and a `Z` suffix, e.g. `2026-08-07T00:02:00.000000Z`.
- Payroll, attendance and correction logic convert stored times to the business timezone from `APP_LOCAL_TIMEZONE` (default `Asia/Manila`) when computing late, undertime, night differential and overtime.
- **External clients must send UTC timestamps with a `Z` suffix.** Timestamps with a non-UTC offset (e.g. `+08:00`) are **not** converted — the offset is discarded and the wall-clock value is stored as if it were UTC, which shifts the punch by the offset. Convert to UTC on the device before sending.
- `date` is always the **local** calendar work date (`YYYY-MM-DD`), not the UTC date.

### The TimeLog object

Returned by every Employee endpoint and by `POST /api/external/time-logs` (wrapped in `data`).

```json
{
  "id": 841,
  "date": "2026-08-07",
  "clock_in": "2026-08-07T00:02:00.000000Z",
  "clock_out": "2026-08-07T09:05:00.000000Z",
  "lunch_start": "2026-08-07T04:00:00.000000Z",
  "lunch_end": "2026-08-07T05:00:00.000000Z",
  "breaks": [
    { "start": "2026-08-07T02:00:00Z", "end": "2026-08-07T02:15:00Z" }
  ],
  "status": "clocked_out",
  "total_worked_minutes": 468
}
```

| Field | Type | Notes |
|---|---|---|
| `id` | integer | |
| `date` | `YYYY-MM-DD` | Work date |
| `clock_in`, `clock_out`, `lunch_start`, `lunch_end` | ISO 8601 UTC \| null | |
| `breaks` | array | Stored exactly as received/created; `[]` if none |
| `status` | string | See [Status values](#status-values) |
| `total_worked_minutes` | integer \| null | `null` when there is no `clock_in`. Otherwise `(clock_out or now) − clock_in − completed lunch − completed breaks`, floored at `0`. While still clocked in, it is a live running total. |

---

## Part A — Employee Time Log API

Used by the TimeSync web app ([`resources/js/features/timekeeping/timelogApi.js`](../resources/js/features/timekeeping/timelogApi.js)). Every endpoint acts on **the authenticated user's own log for today** — there is no way to target another user.

**Base URL:** `/api/time-log`
**Auth:** `auth:sanctum` with the stateful session cookie. Requests must include the `X-XSRF-TOKEN` header (sent automatically by `fetchBaseQuery` with `credentials: 'include'`). Bearer tokens are refused (`403`, `code: "api_token_not_allowed"`); third-party clients must use the [External API](#part-b--external-time-log-api-desktop--biometric) or the [Desktop Tracker API](./api-tracker.md).
**Body:** None. All `POST` actions take no parameters — the action is implied by the endpoint and the server clock (`now()`) is used as the timestamp.

| Method | Endpoint | Precondition | Result |
|---|---|---|---|
| `GET` | `/today` | — | Today's TimeLog |
| `GET` | `/history` | — | Paginated TimeLogs for a month |
| `POST` | `/clock-in` | User has the `employee` role; no log exists for today | Creates log, status `active` |
| `POST` | `/clock-out` | Status `active` or `on_break` | Sets `clock_out`, status `clocked_out` |
| `POST` | `/lunch-start` | Status `active`; lunch not yet taken | Sets `lunch_start`, status `on_lunch` |
| `POST` | `/lunch-end` | Status `on_lunch` | Sets `lunch_end`, status `active` |
| `POST` | `/break-start` | Status `active`; breaks enabled; break quota not used | Appends break, status `on_break` |
| `POST` | `/break-end` | Status `on_break` | Closes last break, status `active` |

`clock-in` returns `201 Created` (a new day row); every other successful action returns `200 OK`. Both use `{ "data": <TimeLog> }`.

If an admin has turned off **TimeSync Web** in the user's Clock-in Method (Admin > Users > Clock-in Method), every `POST` action returns:

```json
{ "message": "Web clock-in is disabled for your account. Please use the biometric terminal or the AsuraTrack desktop app.", "code": "web_clock_in_disabled" }
```

with status `403`. `GET /today` and `GET /history` are unaffected. Kiosk/biometric punches follow the separate **Biometric** tick and the Biometric add-on (see [Part B](#part-b--external-time-log-api-desktop--biometric)).

---

### GET `/api/time-log/today`

Returns the current user's log for today.

**Response `200`** — `{ "data": <TimeLog> }`

If the user has not clocked in today:

```json
{ "data": { "status": null, "date": null } }
```

---

### GET `/api/time-log/history`

Returns the current user's logs for a calendar month, newest first.

| Query param | Format | Default | Notes |
|---|---|---|---|
| `month` | `YYYY-MM` | Current month | An invalid value falls back to the current month. |
| `page` | integer | `1` | 31 records per page (a month always fits on one page). |

**Response `200`** — standard Laravel paginated resource collection:

```json
{
  "data": [ { "id": 841, "date": "2026-08-07", "...": "..." } ],
  "links": { "first": "...", "last": "...", "prev": null, "next": null },
  "meta": { "current_page": 1, "last_page": 1, "per_page": 31, "total": 18, "...": "..." }
}
```

---

### POST `/api/time-log/clock-in`

| Status | Body | When |
|---|---|---|
| `201` | `{ "data": <TimeLog> }` | Clock-in recorded |
| `403` | `{ "message": "Only employees can clock in." }` | User lacks the `employee` role |
| `409` | `{ "message": "Already clocked in today." }` | A log already exists for today |

### POST `/api/time-log/clock-out`

If the user is `on_break`, the open break is closed automatically at the same instant before clocking out.

| Status | Body | When |
|---|---|---|
| `200` | `{ "data": <TimeLog> }` | Clock-out recorded |
| `422` | `{ "message": "No active clock-in found for today." }` | No log, or status is not `active`/`on_break` (e.g. still `on_lunch` or already `clocked_out`) |

### POST `/api/time-log/lunch-start`

| Status | Body | When |
|---|---|---|
| `200` | `{ "data": <TimeLog> }` | Lunch started |
| `409` | `{ "message": "Lunch already started today." }` | Lunch was already taken today |
| `422` | `{ "message": "Must be clocked in to start lunch." }` | Status is not `active` |

### POST `/api/time-log/lunch-end`

| Status | Body | When |
|---|---|---|
| `200` | `{ "data": <TimeLog> }` | Lunch ended |
| `422` | `{ "message": "Not currently on lunch." }` | Status is not `on_lunch` |

### POST `/api/time-log/break-start`

Break rules come from the user's break configuration (`/api/break-config/me`): `break_allowed` and `break_count`.

| Status | Body | When |
|---|---|---|
| `200` | `{ "data": <TimeLog> }` | Break started |
| `403` | `{ "message": "Breaks are not enabled for your account." }` | No break config or `break_allowed = false` |
| `422` | `{ "message": "Must be clocked in to start a break." }` | Status is not `active` |
| `422` | `{ "message": "Maximum break count reached for today." }` | Completed breaks ≥ `break_count` |

### POST `/api/time-log/break-end`

| Status | Body | When |
|---|---|---|
| `200` | `{ "data": <TimeLog> }` | Break ended |
| `422` | `{ "message": "Not currently on a break." }` | Status is not `on_break` |
| `422` | `{ "message": "No open break found." }` | The last break is already closed |

---

## Part B — External Time Log API (Desktop / Biometric)

**Base URL:** `https://<your-domain>/api/external`
**Headers:**

```
Authorization: Bearer <token>
Content-Type: application/json
Accept: application/json
```

Obtain the token with `POST /api/external/auth/token` — see [api-external.md → Authentication](./api-external.md#authentication). All endpoints below require the `external:timekeeping` token ability.

> **Biometric add-on.** Every endpoint below returns `403` with `code: "biometric_addon_disabled"` while a super admin has the **Biometric** add-on switched off (*Admin > Users > Add-ons*). When it is on, writes are accepted only for employees with **Biometric terminal** ticked in their Clock-in Method: a single request for anyone else returns `403` with `code: "biometric_not_allowed"`, and in batches only that entry fails (`"status": "error", "code": "biometric_not_allowed"`). Re-sent duplicates are still answered as before.

> ⚠️ A token can write time logs for **any** `user_id`. Treat device tokens like admin credentials: issue them from a dedicated service account, use one `device_name` per device, store them in a secure keystore, and revoke them (`DELETE /auth/token`) when a device is retired. Tokens do not expire on their own (`sanctum.expiration = null`).

There are two write models. Pick one per device and do not mix them for the same user/day.

| Model | Endpoints | Best for |
|---|---|---|
| **Punch events** *(recommended)* | `POST /time-logs/punch`, `POST /time-logs/punches` | Biometric terminals and any device that records one row per scan |
| **Day log** | `POST /time-logs`, `POST /time-logs/batch` | Clients that already assemble a full day record locally |

---

### B.1 Day-log endpoints

#### POST `/api/external/time-logs`

Creates or updates the `time_logs` row identified by `user_id + date`.

**Request**

```json
{
  "device_log_id": "550e8400-e29b-41d4-a716-446655440000",
  "user_id": 12,
  "date": "2026-08-07",
  "clock_in": "2026-08-07T00:02:00Z",
  "clock_out": "2026-08-07T09:05:00Z",
  "lunch_start": "2026-08-07T04:00:00Z",
  "lunch_end": "2026-08-07T05:00:00Z",
  "breaks": [
    { "start": "2026-08-07T02:00:00Z", "end": "2026-08-07T02:15:00Z" }
  ]
}
```

| Field | Type | Required | Validation |
|---|---|---|---|
| `device_log_id` | UUID | — | `uuid`. Idempotency key — see below. |
| `user_id` | integer | ✅ | Must exist in `users` |
| `date` | `YYYY-MM-DD` | ✅ | Local work date |
| `clock_in` | ISO 8601 UTC | — | |
| `clock_out` | ISO 8601 UTC | — | `after_or_equal:clock_in` (only checked when both are sent) |
| `lunch_start` | ISO 8601 UTC | — | |
| `lunch_end` | ISO 8601 UTC | — | `after_or_equal:lunch_start` (only checked when both are sent) |
| `breaks` | array | — | `breaks.*.start` required when `breaks.*.end` is present |

**Merge rules**

- Only fields that are present **and non-empty** are written. Omitted or `null` fields never clear existing data, so partial updates are safe.
- `breaks`, when sent, **replaces** the whole stored array. Send the complete list every time.
- `status` is recomputed after merging: `clocked_out` → `on_break` → `on_lunch` → `active` (first match wins).

**Idempotency (`device_log_id`)**

- If a `time_logs` row already has this `device_log_id`, the stored record is returned with `200` and **the payload is ignored**.
- Therefore every distinct update needs a **new** UUID. Example: send the clock-in with UUID *A*; when the employee clocks out, send the same `user_id`/`date` with `clock_out` and UUID *B*. Re-sending *A* will never apply a clock-out.
- Omitting `device_log_id` disables the duplicate check; the payload is always merged.

**Responses**

| Status | Body | When |
|---|---|---|
| `201` | `{ "data": <TimeLog> }` | A new day row was created |
| `200` | `{ "data": <TimeLog> }` | Existing row updated, or duplicate `device_log_id` |
| `422` | `{ "message": "...", "errors": { "field": ["..."] } }` | Validation failed |

---

#### POST `/api/external/time-logs/batch`

Flushes up to **200** day-log entries. Each entry follows the same merge and idempotency rules as the single endpoint.

```json
{
  "logs": [
    { "device_log_id": "550e8400-e29b-41d4-a716-446655440000", "user_id": 12, "date": "2026-08-05", "clock_in": "2026-08-05T00:05:00Z", "clock_out": "2026-08-05T09:00:00Z" },
    { "device_log_id": "660f9500-f39c-52e5-b827-557766551111", "user_id": 15, "date": "2026-08-05", "clock_in": "2026-08-04T23:58:00Z" }
  ]
}
```

| Field | Validation |
|---|---|
| `logs` | Required array, 1–200 items |
| `logs.*` | Same fields as the single endpoint. `after_or_equal` ordering rules are **not** enforced in batch mode. |

**Validation is all-or-nothing.** If any entry fails validation (e.g. an unknown `user_id`), the whole request is rejected with `422` and nothing is written. Errors are keyed by index, e.g. `"logs.1.user_id"`.

Once validation passes, entries are processed independently; a runtime failure on one entry does not stop the others.

**Response `200`**

```json
{
  "accepted": 2,
  "failed": 0,
  "results": [
    { "device_log_id": "550e8400-e29b-41d4-a716-446655440000", "user_id": 12, "date": "2026-08-05", "id": 842, "status": "ok" },
    { "device_log_id": "660f9500-f39c-52e5-b827-557766551111", "user_id": 15, "date": "2026-08-05", "id": 843, "status": "ok" }
  ]
}
```

A runtime failure appears as `{ ..., "status": "error", "message": "<reason>" }` with no `id`. `device_log_id` is omitted from a result row when it was not sent. Duplicates report `"status": "ok"` with the existing `id`.

---

### B.2 Punch-event endpoints (recommended for biometric devices)

Each scan is sent as one event. The server stores it in `time_log_punches` and folds it into the day's `time_logs` row.

**`log_type` → `time_logs` mapping**

| `log_type` | Condition on the day row | Effect | New status |
|---|---|---|---|
| `clock_in` | any | `clock_in = timestamp` (overwrites) | `active` |
| `clock_out` | any | `clock_out = timestamp` (overwrites) | `clocked_out` |
| `break_out` | `lunch_start` empty | `lunch_start = timestamp` | `on_lunch` |
| `break_out` | `lunch_start` already set | append `{ "start": timestamp, "end": null }` to `breaks` | `on_break` |
| `break_in` | lunch open (`lunch_start` set, `lunch_end` empty) | `lunch_end = timestamp` | `active` |
| `break_in` | otherwise | set `end` on the most recent open entry in `breaks` | `active` |

In short: the **first** break pair of the day is the lunch break; every later pair is a short break.

#### POST `/api/external/time-logs/punch`

**Request**

```json
{
  "device_log_id": "550e8400-e29b-41d4-a716-446655440000",
  "user_id": 12,
  "date": "2026-08-07",
  "timestamp": "2026-08-07T00:02:00Z",
  "log_type": "clock_in"
}
```

| Field | Type | Required | Validation |
|---|---|---|---|
| `device_log_id` | UUID | ✅ | `uuid`. Unique per punch — generate once when the scan happens and reuse it on every retry. |
| `user_id` | integer | ✅ | Must exist in `users` |
| `date` | `YYYY-MM-DD` | ✅ | Local work date (shift start date for overnight shifts) |
| `timestamp` | ISO 8601 UTC | ✅ | Moment of the scan |
| `log_type` | enum | ✅ | `clock_in`, `break_out`, `break_in`, `clock_out` |

**Responses**

| Status | Body | When |
|---|---|---|
| `201` | `{ "status": "ok", "result": "applied" }` | Punch stored and applied |
| `200` | `{ "status": "ok", "result": "skipped" }` | `device_log_id` already received — nothing changed |
| `422` | `{ "message": "...", "errors": { ... } }` | Validation failed |

Storing the punch and updating the day row happen in one database transaction.

---

#### POST `/api/external/time-logs/punches`

Flushes up to **500** punches (offline queue). Punches are **sorted by `timestamp` before processing**, so the queue can be sent in any order.

```json
{
  "punches": [
    { "device_log_id": "a3c1f0d2-0000-4000-8000-000000000001", "user_id": 12, "date": "2026-08-05", "timestamp": "2026-08-05T00:01:00Z", "log_type": "clock_in" },
    { "device_log_id": "a3c1f0d2-0000-4000-8000-000000000002", "user_id": 12, "date": "2026-08-05", "timestamp": "2026-08-05T04:00:00Z", "log_type": "break_out" },
    { "device_log_id": "a3c1f0d2-0000-4000-8000-000000000003", "user_id": 12, "date": "2026-08-05", "timestamp": "2026-08-05T05:00:00Z", "log_type": "break_in" },
    { "device_log_id": "a3c1f0d2-0000-4000-8000-000000000004", "user_id": 12, "date": "2026-08-05", "timestamp": "2026-08-05T09:05:00Z", "log_type": "clock_out" }
  ]
}
```

| Field | Validation |
|---|---|
| `punches` | Required array, 1–500 items |
| `punches.*` | Same fields and rules as the single punch endpoint |

**Validation is all-or-nothing** (`422`, errors keyed like `"punches.3.log_type"`). After validation, each punch runs in its own transaction; a failure on one does not affect the rest.

**Response `200`**

```json
{
  "applied": 4,
  "skipped": 0,
  "failed": 0,
  "results": [
    { "device_log_id": "a3c1f0d2-...-000000000001", "user_id": 12, "date": "2026-08-05", "log_type": "clock_in",  "status": "ok", "result": "applied" },
    { "device_log_id": "a3c1f0d2-...-000000000002", "user_id": 12, "date": "2026-08-05", "log_type": "break_out", "status": "ok", "result": "applied" },
    { "device_log_id": "a3c1f0d2-...-000000000003", "user_id": 12, "date": "2026-08-05", "log_type": "break_in",  "status": "ok", "result": "applied" },
    { "device_log_id": "a3c1f0d2-...-000000000004", "user_id": 12, "date": "2026-08-05", "log_type": "clock_out", "status": "ok", "result": "applied" }
  ]
}
```

`results` is returned in **timestamp order**, not request order — match rows by `device_log_id`. A failed row has `"status": "error"`, a `"message"`, and no `result`.

---

## Error Reference

| Status | Meaning | Surfaces |
|---|---|---|
| `200 OK` | Success / update / idempotent duplicate | All |
| `201 Created` | Web clock-in; new day row (day-log) or applied punch | All |
| `401 Unauthorized` | Missing/invalid session or bearer token | All |
| `403 Forbidden` | Token lacks `external:timekeeping`; Biometric add-on off (`biometric_addon_disabled`) or employee not ticked for Biometric (`biometric_not_allowed`); or employee rule (not an employee, breaks disabled, web clock-in turned off) | All |
| `409 Conflict` | Already clocked in / lunch already taken | Employee |
| `419` | Missing/expired CSRF token on a session request | Employee |
| `422 Unprocessable Entity` | Validation failed, or action not allowed in the current status | All |
| `429 Too Many Requests` | Rate limit exceeded (`/auth/token`: 10/min) | External |

Error bodies always include `message`; validation errors also include `errors` keyed by field.

---

## Known Behaviors & Caveats

1. **UTC only for external timestamps.** Offsets other than `Z` are dropped, not converted (see [Timezones](#timezones)).
2. **Overnight shifts.** Send every punch of a shift with the shift's **start** date as `date`, even if `clock_out` happens after midnight. Using the next day's date creates a second, incomplete day row.
3. **Day-log idempotency skips updates.** A repeated `device_log_id` on `/time-logs` returns the stored row without merging — use a new UUID per update.
4. **No status guards on external writes.** External endpoints do not enforce the employee state machine (e.g. a `clock_out` punch is accepted even without a `clock_in`, and a `clock_out` does not auto-close an open break). Devices should send punches in a sensible order; payroll treats whatever is stored as the source of truth.
5. **Duplicate scans overwrite.** A second `clock_in` or `clock_out` punch for the same day overwrites the earlier value (last write wins in timestamp order for batches). Filter accidental double scans on the device if the first scan should win.
6. **Employee API "today".** `/api/time-log/*` uses the server's current date in `APP_TIMEZONE`. Keep `APP_TIMEZONE` aligned with how dates are expected to roll over for web clock-ins.
7. **Corrections.** Mistakes in stored logs are fixed through **Attendance Corrections** (`/api/attendance/corrections`) in the web app, not by re-pushing from devices.
