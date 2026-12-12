# 13th Month Pay Fix — 2026-12-12

### Phase 1: Recalculate outdated 13th month drafts; payslip display fixes

- **Timestamp:** 2026-12-12 ~13:10 (+08:00)
- **Mode:** Agent
- **Persona(s) Active:** 🏗️ Tech Lead + ⚙️ Backend + 🖥️ Frontend + 🧪 QA
- **Problem (production):** A 13th month draft showed Total Basic Pay ₱100,000 but 13th Month Pay ₱3,333.33 (= ₱40,000 ÷ 12 = June ₱10,909.09 + July ₱19,090.91 + one August cutoff ₱10,000). The amount is stored when the draft is generated, while the breakdown is computed live from released payslips. The draft was generated in mid-August; later releases never reached it because generating again skipped anyone who already had a 13th month payslip. The ÷ 12 formula was correct.
  - Display bugs: header showed `TimeSync \u00B7 Payslip` (escape inside JSX text is not interpreted); footer showed `Invalid Date` (`updated_at` was not in the API response).
- **Files Created:**
  - `tests/Feature/ThirteenthMonthTest.php` — 3 tests (prod scenario, released untouched/not counted, ₱90,000 split).
- **Files Modified:**
  - `app/Http/Controllers/Api/ThirteenthMonthController.php` — `generate` recalculates existing **draft** 13th month payslips (amounts, taxable income, lines; pay date only if a new one is given) inside a transaction; released ones are skipped. Response adds `recalculated`.
  - `app/Services/PayslipComputationService.php` (`computeAnnual13thMonth`) — counts only released `first`/`second` cutoff payslips, matching the breakdown (an earlier released 13th month payslip could otherwise be counted).
  - `app/Http/Resources/PayslipResource.php` — `updated_at`; for 13th month payslips also `computed_basic_total`, `computed_amount`, `is_outdated` (draft whose stored amount ≠ live total ÷ 12).
  - `resources/js/components/payroll/PayslipDetailModal.jsx` — real `·` in the header; footer date from `updated_at` → `created_at`, hidden if invalid; amber "outdated draft" notice.
  - `resources/js/pages/admin/payroll/_sections/PayslipDetailModal.jsx` — same outdated notice.
  - `resources/js/pages/admin/thirteenth-month/page.jsx` — confirmation text explains drafts are recalculated and released ones are untouched.
  - `resources/js/features/payroll/payrollApi.js` — generate invalidates all `Payslip` tags so open payslip details refresh.
- **Not modified:** regular payroll, released payslips, December withholding (still reads the 13th month `taxable_income`).
- **Issues Encountered:** SQLite test DB keeps the original `first`/`second` CHECK on `cutoff_type` (the `13th_month` enum migration is MySQL-only); payslip fixtures need `generated_by`.
- **Resolution:** Test set-up widens `cutoff_type` to a string column in the in-memory DB only; fixtures set `generated_by`.
- **QA Checklist Result:**
  - Plain JS ✅ · Routes unchanged ✅ · Existing Form Request/Policy reused ✅ · Resource extended ✅ · No migrations ✅
  - `invalidatesTags` updated ✅ · Loading/feedback unchanged; new notice uses `role="status"` ✅ · No destructive changes (released payslips never modified) ✅
  - No guarded commands run; prod data not touched (read-only local query only) ✅
  - Tests: `ThirteenthMonthTest` 3/3; full suite 150 tests, 142 passed, 8 failed — same 8 pre-existing Breeze/Example failures; esbuild bundle 0 errors/0 warnings ✅
- **Deploy (prod):** deploy code, `npm run build` (no migration). Then *13th Month → Generate for 2026*: outdated drafts (e.g. Rhagie Ragay ₱3,333.33 → ₱8,333.33) are recalculated. Released 13th month payslips must be deleted and regenerated manually if wrong.
