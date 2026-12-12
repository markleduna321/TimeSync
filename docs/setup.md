# Setup & Local Development

## 1. Requirements

| Tool | Version |
|---|---|
| PHP | 8.2+ with the usual Laravel extensions (`mbstring`, `openssl`, `pdo_mysql` or `pdo_sqlite`, `fileinfo`) |
| Composer | 2.x |
| Node.js / npm | Node 18+ |
| Database | MySQL / MariaDB (recommended) or SQLite |
| Mail | Any SMTP server (used for welcome e-mails with temporary passwords) |

---

## 2. Install

From the project root:

```powershell
# Windows (PowerShell)
Copy-Item .env.example .env
composer install
npm install
php artisan key:generate
```

```bash
# macOS / Linux
cp .env.example .env
composer install
npm install
php artisan key:generate
```

`scripts/setup.ps1` and `scripts/setup.sh` run the same steps **and** `php artisan migrate --seed`. Only use them on a fresh database.

---

## 3. Configure `.env`

| Key | Purpose |
|---|---|
| `APP_NAME`, `APP_URL` | App name and public URL |
| `APP_TIMEZONE` | Server timezone for stored timestamps. Keep at `UTC` — time logs are stored in UTC. |
| `APP_LOCAL_TIMEZONE` | *(optional, default `Asia/Manila`)* Business timezone used by payroll, attendance and corrections to compute late/undertime/ND. |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Database connection. `.env.example` only contains `DB_CONNECTION`; add the rest for MySQL. |
| `SESSION_DRIVER`, `SESSION_DOMAIN` | Session storage and cookie domain |
| `SANCTUM_STATEFUL_DOMAINS` | Domains (with port) the SPA is served from, e.g. `localhost:8000,timesync.example.com` |
| `MAIL_*` | SMTP settings for welcome and notification e-mails |
| `FILESYSTEM_DISK` | Disk for uploaded documents/avatars/signatures |
| `QUEUE_CONNECTION` | Queue driver for mail/notifications |
| `OPENAI_API_KEY`, `OPENAI_MODEL` | *(optional)* Enables **AI Insights** in Reports. Default model `gpt-4o-mini`. Not in `.env.example`; add if needed. |
| `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET`, `R2_ENDPOINT`, `R2_REGION`, `R2_PREFIX` | *(optional)* Cloudflare R2 bucket for AsuraTrack desktop screenshots. See [Screenshot storage](#screenshot-storage-cloudflare-r2). Leave empty to disable screenshot viewing. |
| `VITE_APP_NAME`, `VITE_API_URL` | Values exposed to the frontend build |

Never commit `.env`.

### Screenshot storage (Cloudflare R2)

AsuraTrack desktop screenshots are stored in a private Cloudflare R2 bucket. TimeSync never serves them publicly; the Work Activity drawer shows them through signed links that expire after 15 minutes.

1. In Cloudflare, create a bucket (e.g. `asuratrack-screenshots`). Keep **Public access off**: no `r2.dev` subdomain and no public custom domain.
2. Create an **R2 API token** scoped to that bucket only, with **Object Read & Write**.
3. Add a CORS rule so the desktop app can upload with presigned URLs: allowed method `PUT`, allowed header `Content-Type`, allowed origin `*`. This is safe because every upload needs a signed URL that expires after 5 minutes.
4. *(Recommended)* Add a lifecycle rule that deletes objects after 90 or 180 days, in line with your data-retention policy.
5. Fill in `.env`:

   ```
   R2_ACCESS_KEY_ID=<token access key id>
   R2_SECRET_ACCESS_KEY=<token secret>
   R2_BUCKET=asuratrack-screenshots
   R2_ENDPOINT=https://<account-id>.r2.cloudflarestorage.com
   R2_REGION=auto
   R2_PREFIX=tenants/<workspace-slug>
   ```

   `R2_PREFIX` keeps each TimeSync deployment's files separate when several share one bucket.
6. Run `php artisan config:clear` (or `config:cache` in production).

If these values are empty, everything else works; the drawer just shows "Screenshot storage is not configured".

---

## 4. Database

```bash
php artisan migrate            # create tables
php artisan db:seed            # admin account, roles, demo data
php artisan storage:link       # expose public uploads (avatars, etc.)
```

`DatabaseSeeder` runs `AdminSeeder`, `RoleSeeder` and `DemoSeeder`. The seeded super admin is `admin@gmail.com`; its initial password is defined in `database/seeders/AdminSeeder.php` — change it immediately outside local development.

Other seeders (run individually with `php artisan db:seed --class=<Name>`): `AttendanceSeeder`, `DemoDataSeeder`, `AllowanceTypeSeeder`, `DeductionTypeSeeder`, `CrossMidnightPayslipSeeder`, `ThirteenthMonthTestSeeder`, `LeaveMonetizationTestSeeder`.

---

## 5. Run

```bash
php artisan serve              # http://localhost:8000
npm run dev                    # Vite dev server with HMR
```

Background services:

```bash
php artisan queue:work         # if QUEUE_CONNECTION is not "sync"
php artisan schedule:work      # local: runs scheduled leave jobs
```

In production, add a cron entry instead of `schedule:work`:

```
* * * * * cd /path/to/timesync && php artisan schedule:run >> /dev/null 2>&1
```

Scheduled jobs: `leave:accrue-monthly` (1st of month 00:00), `leave:monetize` (Jan 1 00:05), `leave:allocate-annual` (Jan 1 00:10).

---

## 6. Build for production

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

---

## 7. Tests & QA

```bash
php artisan test
```

QA / smoke scripts (run from the project root; scripts that touch the database wrap their work in a transaction and roll it back):

| Script | Checks |
|---|---|
| `php scripts/qa_training_override.php` | Training days and schedule overrides in payroll |
| `php scripts/qa_cross_midnight.php` | Cross-midnight holiday pay and night differential |
| `php scripts/qa_cross_midnight.php --real-summary` | Real-data schedule coverage summary |
| `php scripts/smoke_payslip.php` | Late, undertime, ND and OT helper math |
| `php scripts/smoke-payroll.php` | End-to-end draft payslip generation |

---

## 8. Connecting a desktop or biometric device

See [biometric-integration.md](./biometric-integration.md) and [api-timelogs.md](./api-timelogs.md).
