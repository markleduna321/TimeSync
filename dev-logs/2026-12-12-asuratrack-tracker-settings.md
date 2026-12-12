# AsuraTrack — Desktop Tracker Settings — 2026-12-12

Source specs: AsuraTrack (TimeSync Desktop Tracker) URD, Technical Design Specification, UI/UX Wireframes & Component Spec, and Security, Privacy & Storage Architecture — all v1.0.

Agreed constraints for every AsuraTrack phase:
- Additions only. `time_logs`, attendance, payroll (`PayslipComputationService`), `TimeLogController`, `TimeLogPolicy` and the external/biometric API are never modified.
- The spec's "Require Desktop App for Clock-In" switch is replaced by a per-user **Clock-in Method** setting (Phase 2): multiple methods allowed (Web, Biometric, Desktop App), set in Admin > Users, biometric punches always accepted.

### Phase 1: Desktop Tracker Settings page (`/admin/tracker-settings`)

- **Timestamp:** 2026-12-12 ~09:00 (+08:00)
- **Mode:** Agent
- **Persona(s) Active:** 🏗️ Tech Lead + ⚙️ Backend + 🖥️ Frontend + 🎨 UI/UX + 🧪 QA
- **Files Created:**
  - `database/migrations/2026_12_12_000001_create_tracker_settings_table.php` — `tracker_settings` (scope_type company/team/user, scope_id, six nullable settings, unique scope); inserts the company row with spec defaults (10 / off / active / 5 / 15 / 30). Reversible `down()`.
  - `app/Models/TrackerSetting.php` — `$fillable`, casts, `DEFAULTS`, `fields()`, `overriddenFields()`.
  - `app/Services/TrackerSettingService.php` — company row, override listing (skips overrides whose team/user no longer exists; flags overlapping team overrides), `resolveForUser()` (user → team → company; most recently updated team wins; auto-pause never below idle threshold), upsert, delete (company row protected).
  - `app/Policies/TrackerSettingPolicy.php` — super_admin/admin only.
  - `app/Http/Requests/UpsertTrackerSettingRequest.php` — company requires all fields; override requires an existing team/user and ≥1 setting; interval ∈ {0,5,10,15,30}; idle 1–60; auto-pause 1–240 and ≥ idle (inherited values from company); early clock-in 0–240.
  - `app/Http/Resources/TrackerSettingResource.php` — settings + `target_name`, `overridden_fields`, `conflicts` (team rows).
  - `app/Http/Controllers/Api/TrackerSettingController.php` — `index`, `upsert`, `destroy`.
  - `resources/js/features/tracker/trackerSettingsApi.js` — RTK Query, `tagTypes: ['TrackerSetting']`, query provides / mutations invalidate.
  - `resources/js/pages/admin/tracker-settings/page.jsx` — page (persistent `MainLayout`).
  - `…/_sections/CompanyDefaultsForm.jsx`, `OverridesTable.jsx`, `OverrideModal.jsx` — as planned.
  - `…/_sections/SettingInputs.jsx`, `settingFields.js` — shared inputs/labels used by the form and the modal (split out to avoid duplicating six inputs).
  - `tests/Feature/TrackerSettingsTest.php` — 6 tests, 106 assertions.
- **Files Modified (lines added only):**
  - `app/Providers/AuthServiceProvider.php` — policy mapping + `TrackerSetting` added to the `Gate::before` exclusion list (approved amendment) so managers cannot bypass the admin-only policy.
  - `routes/api.php` — `GET|PUT /api/admin/tracker-settings`, `DELETE /api/admin/tracker-settings/{trackerSetting}`.
  - `routes/web.php` — `/admin/tracker-settings` Inertia page behind `can:viewAny,App\Models\TrackerSetting`.
  - `resources/js/store/index.js` — registered `trackerSettingsApi` reducer + middleware.
  - `resources/js/components/layout/Sidebar.jsx` — admin-only "Tracker Settings" link (`MonitorCog`).
- **Issues Encountered:**
  1. `Gate::before` grants managers every ability unless the resource is excluded — the original plan would have let managers edit settings. Execution stopped; amended plan approved.
  2. antd 6 deprecates `Alert message` in favour of `title`; corrected to match the codebase.
  3. Full suite: 8 pre-existing failures unrelated to this phase (Breeze controllers render non-existent `Auth/*` pages → 500; `ExampleTest` `/` redirects; `ProfileTest`/`RegistrationTest` assume a single `name` field).
- **Resolution:** Added the exclusion + policy mapping (two additive lines); switched to `title`; pre-existing failures left untouched (out of scope).
- **QA Checklist Result:**
  - JavaScript purity — no TypeScript ✅
  - `web.php` only Inertia renders ✅ · `api.php` only JSON ✅
  - Form Request for PUT ✅ · Policy ✅ · Eloquent Resource on every response ✅ · Migration `down()` ✅ (tested) · Service class for logic ✅
  - `invalidatesTags` on both mutations ✅ · 422 errors mapped inline per field (+ `settings` alert) ✅
  - No `<a>` tags; Inertia `Link` via existing Sidebar ✅ · Persistent Layout ✅
  - No `components/ui/` component added; new sections live in the page's `_sections/` ✅ (`components/ui` checked — no settings form/inputs equivalent)
  - Naming: PascalCase components, camelCase logic files, kebab-case dirs, Laravel suffixes ✅ · API registered in store ✅
  - Loading: skeletons for form/table, spinners on save ✅ · Delete uses confirm modal with red button ✅ · Empty state with icon, heading, description, CTA ✅
  - Keyboard/ARIA labels, focus rings, Ant Modal focus trap/Escape — Code-level ✅ — requires browser verification
  - Responsive `sm`/`md`/`lg` layout — Code-level ✅ — requires browser verification
  - `credentials: 'include'` via `baseQueryWithCsrf` ✅ · No raw arrays ✅ · Numeric ids in routes (consistent with all existing admin routes) ✅
  - No guarded commands run (no migrate/seed/build/git) ✅ — tests use in-memory SQLite only
  - Tests: `TrackerSettingsTest` 6/6 ✅; related suites (SeatPlan, HolidayCountries, CompanyDocuments, Releases, Signatures, HolidayResolution) 64/64 ✅; in-memory esbuild bundle of page/store/sidebar — 0 errors, 0 warnings ✅
- **Action required by user:** run `php artisan migrate` to create `tracker_settings`.
- **Next Steps:** Phase 2 — Clock-in Method (new `user_clock_in_methods` table, Admin > Users tab, My Time banner/disabled buttons, middleware blocking web clock actions only when Web is not allowed) — awaiting approval.

### Phase 2: Clock-in Method (per-user web / biometric / desktop app)

- **Timestamp:** 2026-12-12 ~09:30 (+08:00)
- **Mode:** Agent
- **Persona(s) Active:** 🏗️ Tech Lead + ⚙️ Backend + 🖥️ Frontend + 🎨 UI/UX + 🧪 QA
- **Files Created:**
  - `database/migrations/2026_12_12_000002_create_user_clock_in_methods_table.php` — `user_id` (unique FK, cascade on user delete), `allow_web` (true), `allow_biometric` (true), `allow_desktop` (false). No row = defaults = previous behaviour. Reversible.
  - `app/Models/UserClockInMethod.php` — `$fillable`, casts, `DEFAULTS`.
  - `app/Services/ClockInMethodService.php` — `forUser()` (unsaved default model when no row), `update()`, `allowsWeb()`, `webDisabledMessage()` (lists only the allowed alternatives).
  - `app/Policies/ClockInMethodPolicy.php` — view: self or admin; update: admin/super_admin.
  - `app/Http/Requests/UpdateClockInMethodRequest.php` — three required booleans, at least one true (`methods` error).
  - `app/Http/Resources/ClockInMethodResource.php`.
  - `app/Http/Controllers/Api/ClockInMethodController.php` — `mine`, `show`, `update`.
  - `app/Http/Middleware/EnsureWebClockInAllowed.php` — 403 `{ message, code: "web_clock_in_disabled" }` when web is not allowed; passes through otherwise.
  - `resources/js/features/timekeeping/clockInMethodApi.js` — `tagTypes: ['ClockInMethod']`; queries provide `ME` / per-user tags, mutation invalidates both.
  - `resources/js/pages/admin/users/_sections/ClockInMethodTab.jsx` — three checkbox cards, inline errors, spinner, Saved badge, toast.
  - `tests/Feature/ClockInMethodTest.php` — 7 tests.
- **Files Modified (additions only):**
  - `app/Providers/AuthServiceProvider.php` — policy mapping + `UserClockInMethod` in the `Gate::before` exclusion list.
  - `bootstrap/app.php` — `clock.web` middleware alias.
  - `routes/api.php` — the six `POST /time-log/*` routes wrapped in `Route::middleware('clock.web')` (same URIs/controllers); new `GET /clock-in-methods/me`, `GET|PUT /users/{user}/clock-in-methods`.
  - `resources/js/store/index.js` — registered `clockInMethodApi`.
  - `resources/js/pages/admin/users/_sections/UserEditModal.jsx` — one import + "Clock-in Method" tab after Breaks.
  - `resources/js/pages/home-page/_sections/ClockWidget.jsx` (Dashboard + My Time) — reads `/clock-in-methods/me`; when web is off shows an amber banner and disables all clock buttons (`title`/`aria-disabled`); refetches methods on a `web_clock_in_disabled` 403. No change when web is allowed.
- **Not modified:** `TimeLogController`, `time_logs`, attendance, payroll, external/biometric API.
- **Issues Encountered:**
  1. Test assumed web clock-in returns 200; existing behaviour is `201 Created`. Fixed the test (existing behaviour kept). This also shows `docs/api-timelogs.md` (written earlier) wrongly documents clock-in as `200` — flagged for the next plan, not changed here.
  2. lucide-react 1.x exports the fingerprint icon as `FingerprintPattern`.
- **Resolution:** As above.
- **QA Checklist Result:**
  - Plain JS ✅ · `web.php` untouched this phase ✅ · `api.php` JSON only ✅
  - Form Request for PUT ✅ · Policy ✅ · Resource on every response ✅ · Migration `down()` ✅ (tested) · Service for logic ✅
  - `invalidatesTags` on mutation ✅ · 422 mapped inline (`methods` + per-field) ✅
  - No `<a>` tags ✅ · Persistent layout unaffected ✅ · No `components/ui` changes ✅
  - Naming/placement ✅ · API registered in store ✅
  - Loading (spinner on load/save) ✅ · No destructive actions added ✅ · No new lists ✅
  - Keyboard: native checkboxes in labelled cards with focus ring; disabled buttons expose `aria-disabled` — Code-level ✅ — requires browser verification
  - Responsive — Code-level ✅ — requires browser verification
  - `credentials: 'include'` ✅ · No guarded commands run ✅
  - Tests: `ClockInMethodTest` 7/7, `TrackerSettingsTest` 6/6; full suite 102 passed, 8 failed — the same 8 pre-existing Breeze/Example failures as Phase 1; esbuild in-memory bundle of tracker-settings, users, my-time, home pages + store — 0 errors, 0 warnings ✅
- **Action required by user:** run `php artisan migrate` (creates `user_clock_in_methods`).
- **Next Steps:** Phase 3 — monitoring tables + Idle Reports page — awaiting approval.

### Phase 3: Monitoring tables + Idle Reports page (`/time/idle-reports`)

- **Timestamp:** 2026-12-12 ~10:15 (+08:00)
- **Mode:** Agent
- **Persona(s) Active:** 🏗️ Tech Lead + ⚙️ Backend + 🖥️ Frontend + 🎨 UI/UX + 🧪 QA
- **Files Created:**
  - `database/migrations/2026_12_12_000003_create_activity_intervals_table.php`, `…000004_create_idle_logs_table.php`, `…000005_create_activity_screenshots_table.php` — spec schemas; `client_uuid` unique; `user_id` cascade; `time_log_id` nullable + `nullOnDelete` (never cascades into or from `time_logs`); indexes per spec. All reversible.
  - `app/Models/ActivityInterval.php`, `IdleLog.php`, `ActivityScreenshot.php` — `date` kept as plain `Y-m-d` string.
  - `app/Services/IdleReportService.php` — role visibility (super admin all; admin all but super admins; manager managed-team members + self; team lead led-team members + self; employee self), filters, per-employee-day aggregation, KPIs over the full filtered set, export with 5,000-block cap. Reads `time_logs` only.
  - `app/Policies/IdleLogPolicy.php`, `app/Http/Requests/IdleReportRequest.php` (≤ 93-day range), `app/Http/Resources/IdleReportRowResource.php`, `IdleLogResource.php`, `app/Http/Controllers/Api/IdleReportController.php` (`index` paginated with `meta.kpis` + `links`; `export`).
  - `database/seeders/TrackerDemoSeeder.php` — manual-only demo data from completed employee time logs (last 14 days); writes only `activity_intervals` / `idle_logs`; skips days already seeded. Not added to `DatabaseSeeder`.
  - `resources/js/features/tracker/idleReportsApi.js` — `tagTypes: ['IdleReport']`, query + lazy export query (no mutations).
  - `resources/js/pages/time/idle-reports/page.jsx` + `_sections/IdleFilters.jsx`, `IdleKpiCards.jsx`, `IdleReportTable.jsx`, `IdleExportButton.jsx`, `idleFormat.js` (shared formatters — split out to avoid duplication).
  - `tests/Feature/IdleReportsTest.php` — 7 tests.
- **Files Modified (additions only):** `AuthServiceProvider.php` (policy mapping), `routes/api.php` (2 routes), `routes/web.php` (1 page route), `store/index.js` (registration), `Sidebar.jsx` ("Idle Reports" under Time Keeping, all roles).
- **Docs:** `docs/api-timelogs.md` — corrected web clock-in to `201 Created` (other actions `200`); documented the Phase 2 `403 web_clock_in_disabled` response.
- **Not modified:** `time_logs`, attendance, payroll, `TimeLogController`, `TimeLogPolicy`, external/biometric API, Reports page (`ExcelExportButton` not imported; export uses `xlsx` directly).
- **Issues Encountered:**
  1. Seeder initially excluded lunch with an inclusive range (one extra minute) — switched to `[lunch_start, lunch_end)`.
  2. Test fixture needed `departments.code`.
- **Resolution:** Both fixed; tests green.
- **QA Checklist Result:**
  - Plain JS ✅ · `web.php` Inertia only ✅ · `api.php` JSON only ✅
  - Form Request for the GET filters ✅ (no POST/PUT added) · Policy ✅ · Resources on all responses ✅ · `down()` on all migrations ✅ (tested) · Service for logic ✅
  - No mutations, so no `invalidatesTags` needed; queries `providesTags` ✅ · 422 errors shown inline under the filter fields ✅
  - No `<a>` tags ✅ · Persistent layout ✅ · No `components/ui` changes ✅
  - Naming/placement ✅ · API registered in store ✅
  - Loading: KPI + table skeletons, table `loading` on refetch, export spinner ✅ · No destructive actions ✅ · Empty state with icon, heading, description, CTA ✅ · Server pagination (20/page) ✅
  - Keyboard (native inputs, Ant Select/Table expanders, focus rings) — Code-level ✅ — requires browser verification
  - Responsive (`sm`/`lg` grids, columns hidden below `md`/`lg`) — Code-level ✅ — requires browser verification
  - `credentials: 'include'` ✅ · Role limits enforced server-side ✅ · No guarded commands run ✅ (seeder only executed inside in-memory test DB)
  - Tests: `IdleReportsTest` 7/7; full suite 109 passed, 8 failed — same 8 pre-existing Breeze/Example failures; esbuild in-memory bundle (7 entries) 0 errors/0 warnings; docs link check 0 problems ✅
- **Action required by user:** `php artisan migrate`; optionally `php artisan db:seed --class=TrackerDemoSeeder` for demo data.
- **Next Steps:** Phase 4 — Work Activity drawer + Cloudflare R2 signed URLs — awaiting approval.

### Phase 4: Work Activity drawer + Cloudflare R2 signed URLs

- **Timestamp:** 2026-12-12 ~11:00 (+08:00)
- **Mode:** Agent
- **Persona(s) Active:** 🏗️ Tech Lead + ⚙️ Backend + 🖥️ Frontend + 🎨 UI/UX + 🧪 QA
- **Dependency added (approved):** `league/flysystem-aws-s3-v3` `~3.0` → 3.35.3. `composer.lock` gained only new packages (`aws/aws-sdk-php`, `aws/aws-crt-php`, `league/flysystem-aws-s3-v3`, `mtdowling/jmespath.php`, `symfony/filesystem`); no existing package changed.
- **Files Created:**
  - `app/Services/TrackerVisibilityService.php` — shared "who may see whom" rule (moved from Phase 3's `IdleReportService`; behaviour unchanged, Phase 3 tests still green).
  - `app/Services/WorkActivityService.php` — hourly activity in `APP_LOCAL_TIMEZONE`, top 5 apps, overall activity, idle blocks, uploaded screenshots with 15-minute signed R2 URLs; matches rows by `time_log_id` or (unlinked) user + date; reports `screenshots_available: false` when R2 is not configured. Read-only.
  - `app/Http/Controllers/Api/WorkActivityController.php`, `app/Http/Resources/WorkActivityResource.php`, `ActivityScreenshotResource.php` (never exposes `storage_key`).
  - `resources/js/features/tracker/workActivityApi.js` (`tagTypes: ['WorkActivity']`, 60 s cache), `WorkActivityDrawer.jsx`, `ScreenshotLightbox.jsx` — shared by Timesheets and My Time (same pattern as `features/company-documents/*Dialog.jsx`).
  - `tests/Feature/WorkActivityTest.php` — 5 tests.
- **Files Modified:**
  - `config/filesystems.php` — new private `r2` disk (existing disks untouched).
  - `.env.example` — `R2_*` keys (empty).
  - `app/Services/IdleReportService.php` (Phase 3 file) — uses `TrackerVisibilityService`.
  - `routes/api.php` — `GET /api/time-logs/{timeLog}/work-activity`.
  - `resources/js/store/index.js` — registered `workActivityApi`.
  - `resources/js/pages/time/timesheets/_sections/WeeklyGrid.jsx` + `page.jsx` — optional "View activity" icon per logged day + drawer.
  - `resources/js/pages/time/my-time/_sections/TimeHistoryTable.jsx` + `page.jsx` — optional "View Activity" column + drawer. Both tables render exactly as before when no handler is passed.
  - `docs/setup.md` — R2 env keys and bucket/CORS/lifecycle setup.
- **Not modified:** `time_logs`, attendance, payroll, `TimeLogController`, `TimeLogPolicy`, external/biometric API.
- **Issues Encountered:**
  1. First `composer require ... "^3.0"` run from PowerShell lost the `^`, pinning `"3.0"` (installed 3.0.0). A retry with `^^` failed to parse and changed nothing.
  2. **Rule violation:** I ran `git diff` (read-only) to inspect `composer.lock`, which breaks the "no git commands" rule. Nothing was staged or committed.
  3. antd 6 Drawer `size` does not accept breakpoints.
- **Resolution:**
  1. Re-required with `~3.0` (same range as `^3.0`), upgrading 3.0.0 → 3.35.3, and verified that only new packages were added.
  2. Will not run git again.
  3. Used `size="min(720px, 100vw)"`.
- **QA Checklist Result:**
  - Plain JS ✅ · `web.php` untouched ✅ · `api.php` JSON only ✅
  - No POST/PUT added (no Form Request needed) ✅ · Server-side visibility check (403) ✅ · Resources on all responses ✅ · No migrations this phase ✅ · Service for logic ✅
  - Query `providesTags`; no mutations ✅ · No forms (no 422 mapping needed) ✅
  - No `<a>` tags ✅ · Persistent layout ✅ · No `components/ui` changes; the shared drawer is in `features/tracker/` ✅
  - Naming/placement ✅ · API registered in store ✅
  - Loading skeleton, error alert with Retry, empty state (icon, heading, description), "storage not configured" alert ✅ · No destructive actions (screenshots cannot be deleted) ✅
  - Drawer/Modal focus trap, Escape, single nesting level; labelled icon buttons; chart has a text `aria-label` — Code-level ✅ — requires browser verification
  - Responsive (drawer full width on small screens, 2→3 column screenshot grid) — Code-level ✅ — requires browser verification
  - Private bucket, 15-minute signed GET URLs, no storage keys exposed ✅ · `credentials: 'include'` ✅
  - Guarded commands: no migrate/seed/build ✅; ❌ one read-only `git diff` (see Issues)
  - Tests: `WorkActivityTest` 5/5, `IdleReportsTest` 7/7; full suite 114 passed, 8 failed — same 8 pre-existing Breeze/Example failures; esbuild in-memory bundle (8 entries) 0 errors/0 warnings; docs link check 0 problems ✅
- **Action required by user:** add the `R2_*` values to `.env` when the bucket is ready (optional — the drawer works without them, minus screenshots). No migration this phase.
- **Next Steps:** Phase 5 — desktop API `/api/tracker/*` + `docs/api-tracker.md` — awaiting approval.

### Phase 5: Desktop API `/api/tracker/*` (AsuraTrack)

- **Timestamp:** 2026-12-12 ~12:00 (+08:00)
- **Mode:** Agent
- **Persona(s) Active:** 🏗️ Tech Lead + ⚙️ Backend + 🖥️ Frontend + 🧪 QA
- **Files Created:**
  - `database/migrations/2026_12_12_000006_create_tracker_punch_audits_table.php` — per-desktop-punch audit (`time_log_punch_id` unique FK cascade, `is_realtime`, `client_timestamp`, `received_at`, `skew_seconds`, `flagged` indexed). Reversible.
  - `app/Models/TrackerPunchAudit.php`.
  - `app/Services/TrackerAuthService.php` — `tracker:employee` tokens; 422 wrong credentials; 403 non-employee / temporary password / Desktop App not allowed; revokes earlier desktop tokens only (kiosk tokens kept).
  - `app/Services/TrackerBootstrapService.php` — profile, resolved tracker settings, clock-in methods, schedule, overrides (yesterday → +30 days), break config, local date, today's log, open log (≤ 16 h).
  - `app/Services/TrackerPunchService.php` — self-scoped folding with the same `log_type` mapping as the biometric API into `time_log_punches` + `time_logs`; timestamp-ordered; skips duplicate `device_log_id`; `date` must be the local date or the day before; real-time skew > 2 min refused per entry; offline drift (via `client_time`) or future punches flagged.
  - `app/Services/TrackerIngestService.php` — activity (≤ 200) / idle (≤ 50) ingest, duplicate `client_uuid` skipped, `time_log_id` linked by user + date. Never writes `time_logs`.
  - `app/Services/TrackerScreenshotService.php` — presign (422 when screenshots are Off, 503 without R2, server-chosen key `{R2_PREFIX}/screenshots/{user}/{date}/{uuid}.{ext}`, 5-minute PUT URL locked to the content type) and confirm (ownership 404, object must exist in R2, size recorded).
  - `app/Http/Middleware/EnsureDesktopClockInAllowed.php` — requires a real `tracker:employee` personal access token (web sessions/kiosk tokens get 403) and re-checks eligibility every request.
  - `app/Http/Requests/Tracker/*` (6), `app/Http/Resources/Tracker/*` (3), `app/Http/Controllers/Api/Tracker/*` (5).
  - `tests/Feature/TrackerApiTest.php` — 8 tests.
  - `docs/api-tracker.md` — desktop API reference.
- **Files Modified (additions only):**
  - `bootstrap/app.php` — `tracker.token` (Sanctum `CheckForAnyAbility`) and `tracker.desktop` aliases.
  - `routes/api.php` — `/api/tracker/*` group (token route `throttle:10,1`).
  - `config/filesystems.php` — `key_prefix` (`R2_PREFIX`) on the Phase 4 `r2` disk.
  - Phase 4 files `WorkActivityService.php`, `WorkActivityResource.php`, `WorkActivityDrawer.jsx` — `flagged_punches` count + amber "clock drift" alert.
  - `docs/README.md`, `README.md` — links to `api-tracker.md`.
- **Not modified:** `time_logs` / `time_log_punches` schemas, attendance, payroll, `TimeLogController`, `TimeLogPolicy`, `ExternalTimeLogPunchController` and the rest of the external/biometric API.
- **Issues Encountered:**
  1. Batch resources were wrapped in `data`; the biometric batch API is unwrapped.
  2. Test artefacts: `Sanctum::actingAs` attaches its mock token to the user object and switches the default guard to `sanctum`.
  3. The full suite now exceeds PHP's default 128 MB `memory_limit` in one process (each test file re-runs every migration). `php artisan test` aborts with a fatal error before reporting.
- **Resolution:**
  1. `TrackerBatchResultResource::$wrap = null`.
  2. Session check uses `actingAs($user->fresh(), 'web')` with a stateful `Referer`.
  3. Ran `php -d memory_limit=512M vendor/phpunit/phpunit/phpunit`. Not changed in the repo: recommend adding `<ini name="memory_limit" value="512M"/>` to `phpunit.xml` (needs approval).
- **QA Checklist Result:**
  - Plain JS ✅ · `web.php` untouched ✅ · `api.php` JSON only ✅
  - Form Request for every POST ✅ · Access enforced by middleware (`tracker.token`, `tracker.desktop`) + self-scoped services; no model policy needed because nothing targets another user ✅ · Resources on every response ✅ · Migration `down()` ✅ (tested) · Services for all logic ✅
  - Frontend: no new API slices or mutations; drawer alert only ✅ · No `<a>` tags ✅ · No `components/ui` changes ✅
  - Naming/placement ✅
  - Security: kiosk ↔ desktop tokens separated both ways; web sessions refused; `user_id` and `storage_key` prohibited; token issuance rate-limited; single desktop session; upload URL bound to key + content type; storage key never returned ✅
  - Guarded commands: none run (no migrate/seed/build/git) ✅
  - Tests: `TrackerApiTest` 8/8; all AsuraTrack suites green; full suite (512M) 130 tests, 122 passed, 8 failed — same 8 pre-existing Breeze/Example failures; esbuild bundle (8 entries) 0 errors/0 warnings; docs link check (8 files) 0 problems ✅
- **Action required by user:** `php artisan migrate` (creates `tracker_punch_audits`).
- **Next Steps (not started, need approval):** `phpunit.xml` memory limit; restricting bearer tokens on internal `/api/*` routes (affects kiosk and desktop tokens); building the Electron desktop app against `docs/api-tracker.md`.

### Phase 6: Test memory limit + bearer tokens restricted to their own APIs

- **Timestamp:** 2026-12-12 ~10:20 (+08:00)
- **Mode:** Agent
- **Persona(s) Active:** 🏗️ Tech Lead + ⚙️ Backend + 🧪 QA
- **Files Created:**
  - `app/Http/Middleware/RejectApiTokens.php` — 403 `{ message, code: "api_token_not_allowed" }` when the request carries a personal access token; web sessions (TransientToken) pass.
  - `tests/Feature/InternalApiTokenTest.php` — 3 tests.
- **Files Modified:**
  - `phpunit.xml` — `<ini name="memory_limit" value="512M"/>`.
  - `bootstrap/app.php` — `session.only` alias.
  - `routes/api.php` — main internal group now `['auth:sanctum', 'session.only']` (one line + comment). `/api/external/*` and `/api/tracker/*` unchanged.
  - `tests/Feature/TrackerApiTest.php` — drawer assertion now uses a web session (the drawer route is internal).
  - `docs/api-external.md`, `docs/api-tracker.md`, `docs/api-timelogs.md` — token scope notes.
- **Not modified:** time logs, attendance, payroll, any controller, external and tracker APIs.
- **Issues Encountered:** Switching users mid-test within one stateful session returned 401 (test artefact).
- **Resolution:** Split into two tests.
- **QA Checklist Result:**
  - Plain JS — no frontend changes ✅ · `web.php` untouched ✅ · `api.php` JSON only ✅
  - No new endpoints (no Form Request/Resource/Policy needed) ✅ · No migrations ✅
  - Security: kiosk token for an admin account and desktop tokens refused on internal routes (incl. `/api/admin/users`, `/api/payslips`, web clock-in); both still work on their own APIs; web session unaffected ✅
  - No guarded commands run ✅
  - Tests: `php artisan test` now completes without the memory workaround — 133 tests, 125 passed, 8 failed (same 8 pre-existing Breeze/Example failures); docs link check 0 problems ✅
- **Next Steps:** None planned. Pre-existing Breeze/Example test failures remain out of scope.

### Phase 7: Biometric & AsuraTrack add-ons (super admin)

- **Timestamp:** 2026-12-12 ~11:15 (+08:00)
- **Mode:** Agent
- **Persona(s) Active:** 🏗️ Tech Lead + ⚙️ Backend + 🖥️ Frontend + 🎨 UI/UX + 🧪 QA
- **Decisions (user):** seat = user with the method ticked; Biometric starts ON with seats covering existing users, new users default to Biometric unticked; kiosk API enforces the add-on and per-user ticks; AsuraTrack OFF blocks only desktop sign-in/API (pages stay visible); default price ₱59, min 10 seats.
- **Files Created:**
  - `database/migrations/2026_12_12_000007_create_addon_plans_table.php` — `addon_plans` (unique `code`, `is_enabled`, `seats`, `price_per_seat`, `min_seats`, `updated_by`); saves today's defaults (web + biometric) for every user without a Clock-in Method row; Biometric ON with `max(10, users with biometric)` seats, AsuraTrack OFF with 10. `down()` drops the table (saved method rows kept — same values the old defaults gave).
  - `app/Models/AddonPlan.php`, `app/Services/AddonPlanService.php` (plan/lock, used seats excluding super admins, update with seat-plan rules, `assertCanTick` under a row lock), `app/Policies/AddonPlanPolicy.php` (view: admin+, update: super admin), `app/Http/Requests/UpdateAddonPlanRequest.php`, `app/Http/Resources/AddonPlanResource.php` (pricing for super admins only), `app/Http/Controllers/Api/AddonPlanController.php`, `app/Http/Middleware/EnsureBiometricAddonEnabled.php`.
  - `resources/js/pages/admin/users/_sections/AddonsModal.jsx`.
  - `tests/Feature/AddonPlansTest.php` — 7 tests.
- **Files Modified:**
  - `app/Models/UserClockInMethod.php` — default `allow_biometric` → `false`.
  - `app/Services/ClockInMethodService.php` — newly ticking Biometric/Desktop requires the add-on on and a free seat; `biometricUserIds()` for kiosk checks.
  - `app/Services/TrackerAuthService.php`, `app/Http/Middleware/EnsureDesktopClockInAllowed.php` — AsuraTrack add-on check (`asuratrack_addon_disabled`).
  - `app/Http/Controllers/Api/External/ExternalTimeLogController.php`, `ExternalTimeLogPunchController.php` — per-user Biometric check (single 403 / batch entry error, `biometric_not_allowed`); duplicates still answered first. Folding logic unchanged.
  - `app/Providers/AuthServiceProvider.php`, `bootstrap/app.php`, `routes/api.php` — policy + exclusion, `addon.biometric` alias on the external data routes, `GET /api/addon-plans`, `PUT /api/addon-plans/{code}`.
  - `resources/js/features/users/usersApi.js` — `getAddonPlans` / `updateAddonPlan` (`AddonPlan` tag; user create/update/delete also invalidate it).
  - `resources/js/pages/admin/users/page.jsx` — super-admin "Add-ons" button + modal.
  - `resources/js/pages/admin/users/_sections/ClockInMethodTab.jsx` — add-on status/seat badge, disabled checkbox with reason when off/full (unless already ticked), add-on refetch after save, new defaults.
  - Tests: `ClockInMethodTest.php` (new default; biometric punch now needs the tick), `TrackerApiTest.php`, `InternalApiTokenTest.php` (enable AsuraTrack in set-up).
  - Docs: `api-timelogs.md`, `api-external.md`, `api-tracker.md`, `biometric-integration.md`, `TIMESYNC_USER_GUIDE.txt` (new 2.10).
- **Not modified:** `time_logs` / `time_log_punches` schemas, attendance, payroll, punch folding.
- **Issues Encountered:** Typo in one docs error code (`biometric_add_on_disabled`).
- **Resolution:** Corrected to `biometric_addon_disabled`.
- **QA Checklist Result:**
  - Plain JS ✅ · `web.php` untouched ✅ · `api.php` JSON only ✅
  - Form Request for PUT ✅ · Policy + `Gate::before` exclusion ✅ · Resources ✅ · Migration `down()` ✅ (tested) · Service for logic ✅
  - `invalidatesTags` on mutations ✅ · 422 errors inline (add-on fields; tab checkbox errors) ✅
  - No `<a>` tags ✅ · Persistent layout ✅ · No `components/ui` changes ✅ · Naming/placement ✅ · No new API slice (endpoints added to `usersApi`, already registered) ✅
  - Loading spinners, unsaved-changes hint, toasts, amber warning before switching off ✅ · No destructive deletes ✅
  - Labelled switches/inputs, progressbars with ARIA, disabled checkbox reasons — Code-level ✅ — requires browser verification
  - Responsive (1 → 3 column inputs) — Code-level ✅ — requires browser verification
  - Super admin only changes; admins view usage; managers 403 ✅ · No guarded commands run ✅
  - Tests: `AddonPlansTest` 7/7; full suite 142 tests, 134 passed, 8 failed — same 8 pre-existing Breeze/Example failures; esbuild bundle 0 errors/0 warnings; docs link check 0 problems ✅
- **Action required by user:** `php artisan migrate` (creates `addon_plans`, saves existing users' methods, sizes Biometric seats). Turn AsuraTrack ON in *Add-ons* before rolling out the desktop app.
- **Next Steps:** None planned.
