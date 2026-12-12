# Payroll Access Fix — 2026-12-12

### Phase 1: Payroll-affecting settings restricted to admins

- **Timestamp:** 2026-12-12 ~12:30 (+08:00)
- **Mode:** Agent
- **Persona(s) Active:** 🏗️ Tech Lead + ⚙️ Backend + 🧪 QA
- **Problem:** Pay settings, government contributions, user deductions, leave assignment and the user update endpoint authorized with `UserPolicy::update`, which allows a user to update **themselves**. `Gate::before` also let **managers** pass for **any** user. As a result employees could turn off their own SSS/PhilHealth/Pag-IBIG/tax, toggle Holiday Pay / Night Differential, delete their own loan deductions, assign themselves leave types and change their own `monthly_salary`; managers could do all of this for anyone.
- **Files Created:**
  - `tests/Feature/PayrollAccessTest.php` — 3 tests (employee self, manager, admin/super admin).
- **Files Modified:**
  - `app/Policies/UserPolicy.php` — new `managePayroll`: super admins anyone; admins anyone except super admins.
  - `app/Providers/AuthServiceProvider.php` — `managePayroll` and `UserAllowance` excluded from `Gate::before` (managers no longer bypass).
  - `app/Http/Controllers/Api/UserPaySettingController.php`, `UserGovernmentDeductionController.php`, `UserDeductionController.php`, `LeaveCreditController.php` (`userCredits`, `assign`, `removeAssignment`, `upsert`) — `managePayroll`.
  - `app/Http/Controllers/Api/UserDeductionController.php` — `destroy` returns 404 unless the deduction belongs to the user in the URL.
  - `app/Http/Controllers/Api/AdminUserController.php` (`update`) — non-admins get 403 when sending `monthly_salary`, `department_id`, `account_id` or `roles`; name/email/password self-edits unchanged.
- **Not modified:** payroll computation, data, UI (these controls were already admin-screen only). Holiday-calendar settings were already admin-only. `/api/leave/credits/me` and own-allowance viewing still work for employees.
- **Issues Encountered:** None.
- **QA Checklist Result:**
  - Plain JS — no frontend changes ✅ · `web.php`/`api.php` routes unchanged ✅
  - Policy-based authorization (new ability) ✅ · No new endpoints, resources or migrations ✅
  - Security: employee self-changes → 403; managers → 403; admins/super admins allowed; admins cannot change super admins' payroll; deduction ownership checked ✅
  - No guarded commands run ✅
  - Tests: `PayrollAccessTest` 3/3; full suite 147 tests, 139 passed, 8 failed — same 8 pre-existing Breeze/Example failures ✅
- **Next Steps:** None. No migration or rebuild needed.
