# Project Documentation & Time Log API Docs — 2026-12-11

### Phase 1: Project documentation, time-log API reference, biometric integration guide

- **Timestamp:** 2026-12-11 ~21:00 (+08:00)
- **Mode:** Agent
- **Persona(s) Active:** 🏗️ Tech Lead (lead) + ⚙️ Backend (API verification) + 🧪 QA
- **Files Modified/Created:**
  - `docs/README.md` — Created. Documentation index and quick links.
  - `docs/project-overview.md` — Created. Stack, architecture, directory layout, roles, modules, Inertia pages, conventions.
  - `docs/setup.md` — Created. Requirements, install, `.env` keys, database/seeders, run, scheduler/queue, production build, tests and QA scripts.
  - `docs/api-timelogs.md` — Created. Full time-log reference: data model, status machine, timezone rules, TimeLog object, employee `/api/time-log/*` endpoints with every precondition/error, external day-log and punch endpoints with validation, merge and idempotency rules, error reference, caveats.
  - `docs/biometric-integration.md` — Created. Bridge architecture, auth, device-user mapping, scan-type → `log_type` mapping, punch construction (UUID, UTC, overnight date), online/offline sending, verification, troubleshooting.
  - `docs/api-external.md` — Modified. Corrected inaccuracies against the code (see Issues) and linked to the new docs.
  - `README.md` — Modified. Replaced Laravel boilerplate with a TimeSync introduction, quick start and docs index; kept the QA Scenarios section unchanged.
- **Issues Encountered:**
  1. Biometric API: no biometric-specific code exists. The `/api/external/*` desktop API (punch-event model) is the integration point for biometric devices via a bridge app.
  2. `api-external.md` labelled bad credentials as `401 Unprocessable`; `AuthTokenController@issue` throws a `ValidationException` → `422`.
  3. `api-external.md` said to re-send "the same entry" with `clock_out` added. `ExternalTimeLogController@store` returns the stored row **without merging** when `device_log_id` already exists, so the clock-out would be silently dropped.
  4. `api-external.md` showed a per-entry error for an unknown `user_id` in a batch. `exists:users,id` is validated up front, so the whole batch returns `422`.
  5. `clock_out`/`lunch_end` rules are `after_or_equal` (docs said "after"); not enforced at all in batch mode.
  6. Verified at runtime (in-memory model, no DB writes) that a timestamp with a `+08:00` offset is stored with the offset dropped (8 h shift); only `Z`/UTC input is safe. Effective `APP_TIMEZONE` is UTC; payroll converts with `APP_LOCAL_TIMEZONE` (default Asia/Manila).
  7. Security observations (documented, not changed): any valid login can obtain an `external:timekeeping` token; tokens can write logs for any `user_id`; tokens never expire (`sanctum.expiration = null`).
- **Resolution:** Corrected `api-external.md` in place; documented actual behavior (idempotency, all-or-nothing validation, UTC requirement, overnight `date`, punch mapping, results ordering) in `api-timelogs.md` and `biometric-integration.md`; added a service-account/token-handling warning. No application code changed.
- **QA Checklist Result:**
  - JavaScript purity — N/A (no code changes) ✅
  - Backend integrity (routes, Form Requests, Policies, Resources, migrations, Services) — N/A, no backend changes ✅
  - Frontend integrity / Naming & Structure / store registration — N/A, no frontend changes ✅
  - UI/UX items — N/A ✅
  - Security: no secrets in docs (seeded admin password referenced by file, not copied) ✅; no guarded commands run (no migrate/seed/build/git) ✅
  - Docs accuracy: every documented endpoint, validation rule, status code and response shape cross-checked against `routes/api.php`, controllers, Form Requests, `TimeLogResource`, models and migrations ✅
  - Link check: all relative links and `#anchors` in `README.md` and `docs/*.md` resolve (scripted check, 0 problems) ✅
- **Next Steps:** Optional follow-ups for approval: (a) require a role/permission to issue external tokens, (b) convert offset timestamps to UTC in the external Form Requests, (c) set a Sanctum token expiration, (d) `docs/api-internal.md` covering the remaining internal `/api/*` endpoints.
