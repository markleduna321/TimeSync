# Biometric Device Integration Guide

How to connect a biometric terminal (fingerprint, face, RFID/card) to TimeSync so that scans become time logs that payroll can read.

TimeSync does not talk to device hardware directly. A **bridge** — the TimeSync desktop timekeeping app or any small service that can read the device's attendance log — reads scans from the device and pushes them to the [External Time Log API](./api-timelogs.md#part-b--external-time-log-api-desktop--biometric).

```
┌──────────────┐   vendor SDK / LAN / USB   ┌──────────────────┐   HTTPS + Bearer token   ┌──────────────┐
│  Biometric   │ ─────────────────────────► │  Bridge app      │ ───────────────────────► │  TimeSync    │
│  terminal    │   (attendance records)     │  (desktop/agent) │  /api/external/...       │  server      │
└──────────────┘                            └──────────────────┘                          └──────────────┘
                                              local punch queue
                                              + user mapping
```

---

## 1. Prerequisites

| Item | Notes |
|---|---|
| A TimeSync account for the bridge | Use a dedicated service account (e.g. `kiosk-lobby@company.com`). Any valid login can obtain a device token, and that token can write logs for **every** employee — do not use a personal account. |
| HTTPS access from the bridge to the server | `https://<your-domain>/api/external/*` |
| Each employee exists in TimeSync | The API rejects unknown `user_id` values. |
| Biometric add-on is on | A super admin switches it on in *Admin > Users > Add-ons* and sets enough seats. While off, the whole API (except sign-in) returns `403 biometric_addon_disabled`. |
| Biometric ticked per employee | An admin ticks **Biometric terminal** in *Admin > Users > Clock-in Method* (one seat each). Punches for anyone else return `403 biometric_not_allowed`. |
| A way to read the device's attendance log | Vendor SDK, export file, or push protocol supported by the device. |

---

## 2. Authenticate the bridge

```http
POST /api/external/auth/token
Content-Type: application/json
Accept: application/json

{ "email": "kiosk-lobby@company.com", "password": "********", "device_name": "Lobby Kiosk 1" }
```

Store the returned `token` in the OS keystore / encrypted config and send it on every call:

```
Authorization: Bearer <token>
```

- Use a **unique, stable `device_name`** per terminal. Requesting a new token with the same name revokes the previous one.
- Tokens do not expire. Revoke with `DELETE /api/external/auth/token` when the device is retired or compromised.
- The token endpoint is limited to 10 requests/minute per IP.

Full details: [api-external.md → Authentication](./api-external.md#authentication).

---

## 3. Map device users to TimeSync users

Biometric devices identify people by their own enrollment number (PIN / badge / user ID). TimeSync identifies them by `users.id`.

1. Sync the employee list: `GET /api/external/users?page=N` (100 per page; follow `links.next` until `null`).
2. Keep a local mapping table on the bridge:

   | device_user_id | timesync_user_id | name |
   |---|---|---|
   | `0007` | `12` | Juan Dela Cruz |

3. Refresh the employee list on start-up and periodically (e.g. hourly) so new hires and schedule changes are picked up.
4. Scans from unmapped device users should stay in the local queue and be flagged for an admin — never guess a `user_id`.

> The `schedule` and `schedule_overrides` returned by `/users` let the bridge show shift info or decide the work `date` for overnight shifts (see step 5).

---

## 4. Map scan types to `log_type`

Use the **punch-event** endpoints. They match how biometric devices record data — one row per scan.

| Device state / key (common names) | TimeSync `log_type` |
|---|---|
| Check-In / Time In / `0` | `clock_in` |
| Check-Out / Time Out / `1` | `clock_out` |
| Break-Out / Lunch Out / `2` | `break_out` |
| Break-In / Lunch In / `3` | `break_in` |
| Overtime-In / Overtime-Out | Not supported as separate types — map to `clock_in` / `clock_out` or ignore, per company policy. Overtime is computed by payroll from the shift schedule. |

The server treats the **first** `break_out`/`break_in` pair of the day as the **lunch** break and any later pairs as short breaks. See the [mapping table](./api-timelogs.md#b2-punch-event-endpoints-recommended-for-biometric-devices).

If the device has no state keys (every scan is the same), the bridge must infer the type — for example the first scan of the work date is `clock_in`, the last is `clock_out`, and pairs in between are `break_out` / `break_in`. Only send the final `clock_out` once the shift is over, or re-infer and send a new punch later, because a later `clock_out` punch overwrites an earlier one.

---

## 5. Build each punch

```json
{
  "device_log_id": "a3c1f0d2-7e4b-4c1a-9f20-5d6e7f8a9b01",
  "user_id": 12,
  "date": "2026-08-07",
  "timestamp": "2026-08-07T00:02:00Z",
  "log_type": "clock_in"
}
```

| Field | How to produce it |
|---|---|
| `device_log_id` | Generate a UUID **once** when the scan is read and save it with the scan in the local queue. Re-use it on every retry — the server skips duplicates. A deterministic UUID (e.g. UUIDv5 of `deviceSerial + deviceUserId + scanTime`) also works and survives a bridge reinstall. |
| `user_id` | From the mapping table (step 3). |
| `timestamp` | Device time converted to **UTC** and formatted with a `Z` suffix. Do **not** send `+08:00` offsets — they are not converted. Device clocks drift; sync them with NTP. |
| `date` | The **local** work date of the shift. For overnight shifts (e.g. 22:00–06:00) use the date the shift **started** for every punch of that shift, including the clock-out after midnight. |
| `log_type` | From step 4. |

---

## 6. Send punches

**Online (real time)** — one request per scan:

```http
POST /api/external/time-logs/punch
```

- `201 {"result":"applied"}` or `200 {"result":"skipped"}` → mark the queue row as synced.
- `422` → do not retry unchanged; log `errors` and flag for review (bad mapping, invalid date, etc.).
- `401` / `403` → re-authenticate (step 2).
- `429`, `5xx`, timeouts, no network → keep in queue and retry with back-off.

**Offline / catch-up** — flush the queue in chunks of up to 500:

```http
POST /api/external/time-logs/punches
```

- The server sorts each batch by `timestamp`, so queue order does not matter.
- Validation is all-or-nothing: one invalid entry returns `422` for the whole batch. Remove or fix the offending index (e.g. `punches.17.user_id`) and resend.
- On `200`, match each `results[]` row by `device_log_id` and mark `applied` / `skipped` rows as synced. Keep `error` rows for retry.

Recommended bridge loop:

```
on start:
  ensure token
  GET /users (all pages) → refresh mapping
  flush queue via POST /time-logs/punches (≤500 per call)

on scan:
  build punch (uuid, user_id, date, UTC timestamp, log_type)
  append to local queue
  try POST /time-logs/punch → mark synced on 200/201

every N minutes:
  flush any unsynced punches
  refresh /users
```

---

## 7. Verify

1. Scan a test employee in and out on the device.
2. In TimeSync, open **Time → Timesheets** (admin/manager) or log in as the employee and open **My Time** / **Attendance**.
3. Confirm the times show in local time and that late/undertime is computed against the employee's schedule.
4. If times are off by exactly the timezone offset (e.g. 8 hours), the bridge is sending local time instead of UTC.

---

## 8. Troubleshooting

| Symptom | Likely cause | Fix |
|---|---|---|
| Times shifted by +8h / −8h | Timestamp not converted to UTC, or sent with `+08:00` | Convert to UTC and send with `Z` |
| Overnight shift split into two days | Clock-out sent with the next day's `date` | Use the shift start date for all punches of the shift |
| Clock-out missing although device shows it | Punch still in local queue, or failed validation | Check bridge queue/logs; resend |
| Whole batch rejected with `422` | One invalid entry (often unknown `user_id`) | Fix or drop the entry named in `errors` and resend |
| Lunch recorded as a short break | A `break_out` was already sent earlier that day | Make sure stray break keys are not pressed; correct via Attendance Corrections |
| `403 Forbidden` | Token lacks the `external:timekeeping` ability (not issued by the external token endpoint) | Issue a token via `/api/external/auth/token` |
| `403` with `biometric_addon_disabled` | The Biometric add-on is off | Ask a super admin to turn it on (*Admin > Users > Add-ons*); keep punches queued |
| `403` / batch entry with `biometric_not_allowed` | The employee does not have Biometric ticked | Ask an admin to tick it in the employee's Clock-in Method (needs a free seat), then resend |
| Wrong data already stored | — | Fix through **Attendance Corrections** in the web app rather than re-pushing |

---

## Related

- [api-timelogs.md](./api-timelogs.md) — full time-log API reference
- [api-external.md](./api-external.md) — token and user-sync endpoints
- [project-overview.md](./project-overview.md) — how time logs feed attendance and payroll
