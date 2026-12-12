# TimeSync — Project Overview

TimeSync is a timekeeping, attendance, leave and payroll system for Philippine-based companies. Employees clock in from the web app or a biometric/desktop terminal; managers review timesheets and corrections; admins run semi-monthly payroll, 13th-month pay, leave monetization and reports.

---

## 1. Tech Stack

| Layer | Technology |
|---|---|
| Backend | Laravel 11 (PHP ^8.2) |
| Glue | Inertia.js 2 (`inertiajs/inertia-laravel`, `@inertiajs/react`), Ziggy |
| Frontend | React 18, plain JavaScript (**no TypeScript**), Vite 5 |
| State / data | Redux Toolkit + RTK Query |
| Styling / UI | Tailwind CSS 3, Ant Design 6 (modals, tables), Lucide React icons |
| Charts | Chart.js 4 + react-chartjs-2 |
| Rich text | Tiptap 2 (company document authoring) |
| Spreadsheet export | `xlsx` |
| Auth | Laravel Breeze (session) + Sanctum (SPA cookie auth and personal access tokens for the external API) |
| AI (optional) | OpenAI (`OPENAI_API_KEY`, `OPENAI_MODEL`) for report insights |

---

## 2. Architecture

```
Browser (React + Redux)
  │  Inertia page visit            ──►  routes/web.php  ──► Inertia::render('<page>/page')
  │  RTK Query (JSON, cookie auth) ──►  routes/api.php  ──► Api\*Controller ──► Services ──► Models
  │
Desktop / biometric bridge
  │  Bearer token                  ──►  routes/api.php (/api/external/*) ──► Api\External\*Controller
```

- **`routes/web.php`** only renders Inertia pages; pages load their data through RTK Query.
- **`routes/api.php`** holds all JSON endpoints, grouped under `auth:sanctum`. The `/api/external/*` group requires a bearer token with the `external:timekeeping` ability.
- Controllers stay thin. Validation lives in **Form Requests**, authorization in **Policies**, responses in **Eloquent API Resources**, and heavier logic in **Services** (`app/Services`).

### Directory layout

```text
app/
├── Console/Commands/     # Scheduled leave jobs (accrual, monetization, annual allocation)
├── Http/
│   ├── Controllers/Api/  # JSON API controllers (External/ = desktop/biometric API)
│   ├── Middleware/       # HandleInertiaRequests, EnsurePasswordChanged
│   ├── Requests/         # Form Requests (External/ for the device API)
│   └── Resources/        # Eloquent API Resources
├── Mail/, Notifications/ # Welcome mail, in-app notifications
├── Models/               # Eloquent models
├── Policies/             # One policy per resource
└── Services/             # Payroll, holidays, leave monetization, reports, seat plan, documents, AI

resources/js/
├── components/ui/        # Reusable presentational components
├── components/layout/    # MainLayout (authenticated), GuestLayout
├── features/<feature>/   # RTK Query APIs (<name>Api.js) and UI slices
├── pages/<page>/page.jsx # Inertia pages (+ _sections/ for page-only parts)
└── store/index.js        # Redux store (all API slices registered here)

docs/                     # Project documentation (this folder)
dev-logs/                 # Per-feature development logs
scripts/                  # QA / smoke scripts and setup helpers
```

---

## 3. Roles & Access

Roles are seeded by `database/seeders/RoleSeeder.php`. Higher levels include the access of lower levels where relevant; exact rules live in `app/Policies`.

| Role | Slug | Level | Summary |
|---|---|---|---|
| Super Admin | `super_admin` | 5 | Full access, including the user limit (seat plan). Not counted against the user limit. |
| Admin | `admin` | 4 | Users, payroll, leave, holidays, organization, reports |
| Manager | `manager` | 3 | Team timesheets, schedules, schedule overrides, attendance corrections |
| Team Lead | `team_lead` | 2 | Same as manager, scoped to their team |
| Employee | `employee` | 1 | Clock in/out, leave, corrections, own payslips and attendance |

Only users with the `employee` role can clock in through the web app. Newly created users must change their temporary password on first login (`password.changed` middleware).

---

## 4. Modules

### Timekeeping
- **My Time** (`/time/my-time`) — clock in/out, one lunch break, and configurable short breaks (per-user `break_allowed` / `break_count`).
- **External / biometric API** — desktop and biometric terminals push punches to `/api/external/time-logs/*`. See [api-timelogs.md](./api-timelogs.md) and [biometric-integration.md](./biometric-integration.md).
- All data ends up in `time_logs` (one row per user per work date). Times are stored in UTC and converted to `APP_LOCAL_TIMEZONE` (default `Asia/Manila`) for display and payroll.

### Schedules
- Per-user work days and shift times, with optional per-day times (`time_by_day`) and flexi schedules.
- **Schedule overrides** for single dates: promote a rest day to a work day, demote a work day to a rest day, or change shift times.
- **Training entries** mark training days, which payroll handles separately.
- Overnight (cross-midnight) shifts are supported.

### Attendance & Timesheets
- **Attendance** (`/time/attendance`) — calendar of present/absent/late/leave/holiday per day.
- **Timesheets** (`/time/timesheets`) — managers and admins view logs for their team or everyone.
- **Attendance corrections** — employees file corrections with proof; managers approve or reject; approved corrections update the time log.

### Leave
- Admin-defined leave types, per-user credits, applications with approval, and notifications.
- Scheduled jobs (`routes/console.php`):
  - `leave:accrue-monthly` — 1st of each month, 00:00
  - `leave:monetize` — January 1, 00:05 (year-end conversion of unused credits)
  - `leave:allocate-annual` — January 1, 00:10 (lump-sum allocation)
- **Leave monetization** screen for reviewing and processing payouts.

### Payroll
- Semi-monthly cutoffs: 1st–15th and 16th–end of month. Payslips are generated as **Draft**, then released one at a time or in bulk.
- Computation (`app/Services/PayslipComputationService.php`) covers basic pay, absences, late/undertime, overtime, night differential, regular/special holidays (including cross-midnight shifts), government contributions (SSS, PhilHealth, Pag-IBIG, withholding tax), custom deductions and allowances, and per-user pay setting toggles.
- **13th-month pay** — total basic pay for the year ÷ 12, released separately.

### Holidays
- Local holidays plus **international holiday calendars** by country (`holiday_countries`). Each user can follow the local or an international calendar.

### Organization & Users
- Accounts, departments, teams, users, government-deduction toggles, allowances, deductions, holiday settings.
- **Seat plan / user limit** — a super admin sets the maximum number of non-super-admin users.

### Company Documents
- Rich-text policy documents with an authoring → review → approval workflow, version history, preview, release to employees, reusable e-signatures, and completion tracking.

### Profile, Dashboard, Notifications, Reports
- Extended profile (personal info, work experience, 201-file documents, signature).
- Role-aware dashboard KPIs and activity feed.
- In-app notifications.
- Reports: payroll summary and trend, attendance, government contributions, department payroll, leave utilization, and optional AI insights.

---

## 5. Pages (Inertia routes)

| URL | Page | Audience |
|---|---|---|
| `/dashboard` | `home-page/page` | All |
| `/time/my-time` | `time/my-time/page` | Employees |
| `/time/timesheets` | `time/timesheets/page` | Managers, admins |
| `/time/attendance` | `time/attendance/page` | All |
| `/time/payslips` | `time/payslips/page` | All |
| `/teams` | `teams/page` | Managers, admins |
| `/company-documents` | `company-documents/page` | All |
| `/document-tasks` | `document-tasks/page` | Document reviewers/approvers |
| `/profile` | `profile/page` | All |
| `/admin/users` | `admin/users/page` | Admins |
| `/admin/compensation` | `admin/compensation/page` | Admins |
| `/admin/organization` | `admin/organization/page` | Admins |
| `/admin/holidays` | `admin/holidays/page` | Admins |
| `/admin/payroll` | `admin/payroll/page` | Admins |
| `/admin/thirteenth-month` | `admin/thirteenth-month/page` | Admins |
| `/admin/leave-monetization` | `admin/leave-monetization/page` | Admins |
| `/admin/reports` | `admin/reports/page` | Admins |
| `/admin/documents` | `admin/documents/page` | Admins |
| `/admin/company-documents` | `admin/company-documents/page` | Document authors |

---

## 6. Conventions

- Plain JavaScript only; React components in PascalCase, logic files in camelCase, directories in kebab-case.
- Server data goes through RTK Query (`tagTypes`, `providesTags`, `invalidatesTags`); `fetchBaseQuery` uses `credentials: 'include'`.
- Use `<Link>` from `@inertiajs/react` for internal navigation and the persistent `MainLayout` for authenticated pages.
- Every JSON response uses an Eloquent Resource; every write endpoint has a Form Request; every resource has a Policy.
- Each feature phase is recorded in `dev-logs/YYYY-MM-DD-<feature>.md`.

Full rules: [`ai-instructions V4.1.md`](../ai-instructions%20V4.1.md).

---

## 7. Further Reading

- [setup.md](./setup.md) — installation and local development
- [api-timelogs.md](./api-timelogs.md) — time log API reference
- [api-external.md](./api-external.md) — external (desktop/biometric) API: tokens and user sync
- [biometric-integration.md](./biometric-integration.md) — connecting biometric terminals
- [`TIMESYNC_USER_GUIDE.txt`](../TIMESYNC_USER_GUIDE.txt) — end-user guide for admins, managers and employees
