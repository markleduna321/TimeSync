# TimeSync

Timekeeping, attendance, leave and payroll system built with **Laravel 11 + Inertia.js + React 18 + Redux Toolkit (RTK Query)**, styled with Tailwind CSS and Ant Design.

- Web clock-in/out with lunch and break tracking
- Desktop and biometric terminal integration via a token-secured External API
- Schedules (per-day times, overrides, overnight shifts), attendance calendar, timesheets, attendance corrections
- Leave types, credits, applications, accrual and year-end monetization
- Semi-monthly payroll (late, undertime, OT, night differential, holidays, SSS / PhilHealth / Pag-IBIG / withholding tax, allowances, deductions), 13th-month pay
- Holiday calendars (local and international), reports with optional AI insights, company documents with e-signatures

## Quick start

```bash
cp .env.example .env          # PowerShell: Copy-Item .env.example .env
composer install
npm install
php artisan key:generate
php artisan migrate --seed
php artisan serve             # in one terminal
npm run dev                   # in another
```

See [docs/setup.md](docs/setup.md) for configuration, background jobs and production builds.

## Documentation

| Document | Contents |
|---|---|
| [docs/project-overview.md](docs/project-overview.md) | Architecture, roles, modules, pages, conventions |
| [docs/setup.md](docs/setup.md) | Installation, `.env`, database, running, tests |
| [docs/api-timelogs.md](docs/api-timelogs.md) | Time-log API reference (web + desktop/biometric) |
| [docs/api-external.md](docs/api-external.md) | External API: tokens, employee sync, time-log push |
| [docs/api-tracker.md](docs/api-tracker.md) | AsuraTrack desktop app API |
| [docs/biometric-integration.md](docs/biometric-integration.md) | Connecting biometric terminals |
| [TIMESYNC_USER_GUIDE.txt](TIMESYNC_USER_GUIDE.txt) | End-user guide |

## TimeSync QA Scenarios

Run all scripts from the project root.

### Attendance and User Schedule

- `php scripts/qa_training_override.php`
	- Verifies training day carve-out for `days_worked` and `flat_rate` modes.
	- Verifies shift override behavior (`shift_start`/`shift_end`) and `promotes_to_workday`.
	- Uses transaction rollback; no data is persisted.

- `php scripts/qa_cross_midnight.php`
	- Verifies cross-midnight holiday pay and ND behavior for overnight shifts.
	- Covers regular and special holiday scenarios plus flat-rate behavior.
	- Uses transaction rollback; no data is persisted.

- `php scripts/qa_cross_midnight.php --real-summary`
	- Prints current real-data schedule coverage (users, shift patterns, and timelog counts).
	- Helps detect when a cutoff window has limited schedule diversity.

### Payslip Generation

- `php scripts/smoke_payslip.php`
	- Validates helper-level payslip computation behavior (late, undertime, ND, OT math).

- `php scripts/smoke-payroll.php`
	- Creates a transaction-only payroll fixture and generates a draft payslip + lines.
	- Reports whether smoke fixture net pay is non-negative and flags policy follow-up if negative.

### Expected Outcomes

- All QA script assertions should pass.
- Any temporary users, schedules, logs, overrides, and payslips should be rolled back.
- If negative net pay appears in real-data runs, validate payroll policy decision:
	- allow negative carry-forward, or
	- clamp net pay to zero and track remaining deductions separately.

## License

Built on the Laravel framework (MIT license).
