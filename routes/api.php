<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\External\AuthTokenController;
use App\Http\Controllers\Api\External\ExternalUserController;
use App\Http\Controllers\Api\External\ExternalTimeLogController;
use App\Http\Controllers\Api\External\ExternalTimeLogPunchController;
use App\Http\Controllers\Api\Tracker\TrackerActivityController;
use App\Http\Controllers\Api\Tracker\TrackerAuthController;
use App\Http\Controllers\Api\Tracker\TrackerBootstrapController;
use App\Http\Controllers\Api\Tracker\TrackerPunchController;
use App\Http\Controllers\Api\Tracker\TrackerScreenshotController;
use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AddonPlanController;
use App\Http\Controllers\Api\AdminUserController;
use App\Http\Controllers\Api\AllowanceTypeController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AttendanceCorrectionController;
use App\Http\Controllers\Api\BreakConfigController;
use App\Http\Controllers\Api\ClockInMethodController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DepartmentController;
use App\Http\Controllers\Api\DeductionTypeController;
use App\Http\Controllers\Api\HolidayController;
use App\Http\Controllers\Api\HolidayCountryController;
use App\Http\Controllers\Api\IdleReportController;
use App\Http\Controllers\Api\LeaveApplicationController;
use App\Http\Controllers\Api\LeaveCreditController;
use App\Http\Controllers\Api\LeaveMonetizationController;
use App\Http\Controllers\Api\LeaveTypeController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PayslipController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\ScheduleOverrideController;
use App\Http\Controllers\Api\SeatPlanController;
use App\Http\Controllers\Api\TeamController;
use App\Http\Controllers\Api\TrainingEntryController;
use App\Http\Controllers\Api\ThirteenthMonthController;
use App\Http\Controllers\Api\TimesheetController;
use App\Http\Controllers\Api\TimeLogController;
use App\Http\Controllers\Api\TrackerSettingController;
use App\Http\Controllers\Api\WorkActivityController;
use App\Http\Controllers\Api\UserAllowanceController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\UserDeductionController;
use App\Http\Controllers\Api\UserGovernmentDeductionController;
use App\Http\Controllers\Api\UserHolidaySettingController;
use App\Http\Controllers\Api\UserPaySettingController;
use App\Http\Controllers\Api\UserProfileController;
use App\Http\Controllers\Api\UserExperienceController;
use App\Http\Controllers\Api\UserDocumentController;
use App\Http\Controllers\Api\AdminUserDocumentController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| These routes are intended for RTK Query endpoints and must return JSON.
|
*/

// Internal API for the TimeSync web app — session cookie only (kiosk/desktop bearer tokens are refused).
Route::middleware(['auth:sanctum', 'session.only'])->group(function () {
    Route::prefix('company-document-releases')->name('company-document-releases.')->group(function () {
        $controller = \App\Http\Controllers\Api\CompanyDocumentReleaseController::class;
        Route::get('/', [$controller, 'index'])->name('index');
        Route::get('/{companyDocumentRelease}', [$controller, 'show'])->name('show');
        Route::get('/{companyDocumentRelease}/recipients', [$controller, 'recipients'])->name('recipients');
        Route::post('/{companyDocumentRelease}/sign', [$controller, 'sign'])->middleware('throttle:5,1')->name('sign');
    });
    Route::prefix('company-documents')->name('company-documents.')->group(function () {
        $controller = \App\Http\Controllers\Api\CompanyDocumentController::class;
        Route::get('/', [$controller, 'index'])->name('index');
        Route::post('/', [$controller, 'store'])->name('store');
        Route::get('/tasks', [$controller, 'tasks'])->name('tasks');
        Route::get('/assignees', [$controller, 'assignees'])->name('assignees');
        Route::get('/{companyDocument}', [$controller, 'show'])->name('show');
        Route::put('/{companyDocument}', [$controller, 'update'])->name('update');
        Route::get('/{companyDocument}/events', [$controller, 'events'])->name('events');
        Route::post('/{companyDocument}/assign', [$controller, 'assign'])->name('assign');
        Route::post('/{companyDocument}/workflow', [$controller, 'workflow'])->name('workflow');
        Route::post('/{companyDocument}/release', [\App\Http\Controllers\Api\CompanyDocumentReleaseController::class, 'store'])->name('release');
        Route::get('/{companyDocument}/releases', [\App\Http\Controllers\Api\CompanyDocumentReleaseController::class, 'releases'])->name('releases');
    });
    // User profile
    Route::get('/user',             [UserController::class, 'me']);
    Route::post('/user/avatar',     [UserController::class, 'updateAvatar']);
    Route::patch('/user/email',     [UserController::class, 'updateEmail']);
    Route::patch('/user/password',  [UserController::class, 'updatePassword']);

    // Extended profile (user_profiles / experiences / documents)
    Route::get('/profile/signature', [\App\Http\Controllers\Api\UserSignatureController::class, 'show'])->name('profile.signature.show');
    Route::post('/profile/signature', [\App\Http\Controllers\Api\UserSignatureController::class, 'store'])->name('profile.signature.store');
    Route::delete('/profile/signature', [\App\Http\Controllers\Api\UserSignatureController::class, 'destroy'])->name('profile.signature.destroy');
    Route::get('/profile',    [UserProfileController::class, 'show']);
    Route::put('/profile',    [UserProfileController::class, 'update']);
    Route::get('/profile/experiences',               [UserExperienceController::class, 'index']);
    Route::post('/profile/experiences',              [UserExperienceController::class, 'store']);
    Route::patch('/profile/experiences/{experience}',[UserExperienceController::class, 'update']);
    Route::delete('/profile/experiences/{experience}',[UserExperienceController::class, 'destroy']);
    Route::get('/profile/documents',                 [UserDocumentController::class, 'index']);
    Route::post('/profile/documents',                [UserDocumentController::class, 'store']);
    Route::delete('/profile/documents/{document}',   [UserDocumentController::class, 'destroy']);

    // --- Admin: 201 File / Document management ---
    Route::get('/admin/users/{user}/documents',               [AdminUserDocumentController::class, 'index']);
    Route::post('/admin/users/{user}/documents',              [AdminUserDocumentController::class, 'store']);
    Route::delete('/admin/users/{user}/documents/{document}', [AdminUserDocumentController::class, 'destroy']);

    // --- Notifications ---
    Route::get('/notifications',              [NotificationController::class, 'index']);
    Route::get('/notifications/count',        [NotificationController::class, 'count']);
    Route::patch('/notifications/{id}/read',  [NotificationController::class, 'markRead']);
    Route::post('/notifications/read-all',    [NotificationController::class, 'markAllRead']);

    // --- Time Log (employee-scoped) ---
    Route::prefix('time-log')->group(function () {
        Route::get('/today',       [TimeLogController::class, 'today']);
        Route::get('/history',     [TimeLogController::class, 'history']);

        // Clock actions are blocked only for users whose clock-in methods exclude TimeSync web.
        Route::middleware('clock.web')->group(function () {
            Route::post('/clock-in',   [TimeLogController::class, 'clockIn']);
            Route::post('/clock-out',  [TimeLogController::class, 'clockOut']);
            Route::post('/lunch-start',[TimeLogController::class, 'lunchStart']);
            Route::post('/lunch-end',  [TimeLogController::class, 'lunchEnd']);
            Route::post('/break-start',[TimeLogController::class, 'breakStart']);
            Route::post('/break-end',  [TimeLogController::class, 'breakEnd']);
        });
    });

    // --- Clock-in Methods (web / biometric / desktop app; admin-managed) ---
    Route::get('/clock-in-methods/me',        [ClockInMethodController::class, 'mine']);
    Route::get('/users/{user}/clock-in-methods', [ClockInMethodController::class, 'show']);
    Route::put('/users/{user}/clock-in-methods', [ClockInMethodController::class, 'update']);

    // --- Idle Reports (AsuraTrack idle blocks; rows limited by role in IdleReportService) ---
    Route::get('/idle-reports',        [IdleReportController::class, 'index']);
    Route::get('/idle-reports/export', [IdleReportController::class, 'export']);

    // --- Work Activity drawer (AsuraTrack activity, idle blocks, signed R2 screenshots; read-only) ---
    Route::get('/time-logs/{timeLog}/work-activity', [WorkActivityController::class, 'show']);

    // --- Timesheets ---
    Route::get('/timesheets/subjects', [TimesheetController::class, 'subjects']);
    Route::get('/timesheets',          [TimesheetController::class, 'index']);

    // --- Attendance ---
    Route::get('/attendance',                          [AttendanceController::class, 'calendar']);
    Route::get('/attendance/corrections',              [AttendanceCorrectionController::class, 'index']);
    Route::post('/attendance/corrections',             [AttendanceCorrectionController::class, 'store']);
    Route::patch('/attendance/corrections/{correction}', [AttendanceCorrectionController::class, 'review']);
    Route::delete('/attendance/corrections/{correction}', [AttendanceCorrectionController::class, 'destroy']);

    // --- Schedules ---
    Route::get('/schedule/me',       [ScheduleController::class, 'mySchedule']);
    Route::get('/schedules',         [ScheduleController::class, 'index']);
    Route::put('/schedules/{user}',  [ScheduleController::class, 'upsert']);

    // --- Schedule Overrides (manager+) ---
    Route::put('/schedule-overrides/{user}',        [ScheduleOverrideController::class, 'upsert']);
    Route::delete('/schedule-overrides/{override}', [ScheduleOverrideController::class, 'destroy']);

    // --- Training Entries (manager+) ---
    Route::put('/training-entries/{user}',          [TrainingEntryController::class, 'upsert']);
    Route::delete('/training-entries/{entry}',      [TrainingEntryController::class, 'destroy']);

    // --- Break Configs ---
    Route::get('/break-config/me',         [BreakConfigController::class, 'mine']);
    Route::get('/break-config/{user}',     [BreakConfigController::class, 'show']);
    Route::put('/break-config/{user}',     [BreakConfigController::class, 'upsert']);

    // --- Roles (dropdown list — any authenticated user) ---
    Route::get('/roles', [RoleController::class, 'index']);

    // --- Admin: User management ---
    Route::apiResource('admin/users', AdminUserController::class);

    // --- Seat Plan (user limit and per-seat pricing; one plan for the whole app) ---
    Route::get('/seat-plan', [SeatPlanController::class, 'show']);
    Route::put('/seat-plan', [SeatPlanController::class, 'update']);

    // --- Add-ons (Biometric / AsuraTrack seats and pricing; super admin changes, admins view usage) ---
    Route::get('/addon-plans',                    [AddonPlanController::class, 'index']);
    Route::put('/addon-plans/{addonPlan:code}',   [AddonPlanController::class, 'update']);

    // --- Desktop Tracker Settings (AsuraTrack monitoring; admin only) ---
    Route::get('/admin/tracker-settings',                    [TrackerSettingController::class, 'index']);
    Route::put('/admin/tracker-settings',                    [TrackerSettingController::class, 'upsert']);
    Route::delete('/admin/tracker-settings/{trackerSetting}', [TrackerSettingController::class, 'destroy']);

    // --- Teams ---
    Route::apiResource('teams', TeamController::class);

    // --- Holidays ---
    Route::get('/holidays',              [HolidayController::class, 'index']);
    Route::post('/holidays',             [HolidayController::class, 'store']);
    Route::patch('/holidays/{holiday}',  [HolidayController::class, 'update']);
    Route::delete('/holidays/{holiday}', [HolidayController::class, 'destroy']);

    // --- Holiday Countries (source for international holidays) ---
    Route::get('/holiday-countries',                         [HolidayCountryController::class, 'index']);
    Route::post('/holiday-countries',                        [HolidayCountryController::class, 'store']);
    Route::patch('/holiday-countries/{holidayCountry:code}',  [HolidayCountryController::class, 'update']);
    Route::delete('/holiday-countries/{holidayCountry:code}', [HolidayCountryController::class, 'destroy']);

    // --- Deduction Types ---
    Route::get('/deduction-types',           [DeductionTypeController::class, 'index']);
    Route::post('/deduction-types',          [DeductionTypeController::class, 'store']);
    Route::patch('/deduction-types/{type}',  [DeductionTypeController::class, 'update']);
    Route::delete('/deduction-types/{type}', [DeductionTypeController::class, 'destroy']);

    // --- User Deductions ---
    Route::get('/users/{user}/deductions',              [UserDeductionController::class, 'index']);
    Route::post('/users/{user}/deductions',             [UserDeductionController::class, 'store']);
    Route::delete('/users/{user}/deductions/{deduction}', [UserDeductionController::class, 'destroy']);

    // --- Allowance Types ---
    Route::get('/allowance-types',              [AllowanceTypeController::class, 'index']);
    Route::post('/allowance-types',             [AllowanceTypeController::class, 'store']);
    Route::patch('/allowance-types/{type}',     [AllowanceTypeController::class, 'update']);
    Route::delete('/allowance-types/{type}',    [AllowanceTypeController::class, 'destroy']);

    // --- User Allowances ---
    Route::get('/users/{user}/allowances',              [UserAllowanceController::class, 'index']);
    Route::post('/users/{user}/allowances',             [UserAllowanceController::class, 'store']);
    Route::delete('/users/{user}/allowances/{allowance}', [UserAllowanceController::class, 'destroy']);

    // --- Government Contribution Toggles (per user) ---
    Route::get('/users/{user}/government-deductions',          [UserGovernmentDeductionController::class, 'index']);
    Route::patch('/users/{user}/government-deductions/{code}', [UserGovernmentDeductionController::class, 'update']);

    // --- Pay Setting Toggles (per user) ---
    Route::get('/users/{user}/pay-settings',          [UserPaySettingController::class, 'index']);
    Route::patch('/users/{user}/pay-settings/{code}', [UserPaySettingController::class, 'update']);

    // --- Holiday Calendar Settings (per user: local / international + country) ---
    Route::get('/users/{user}/holiday-settings', [UserHolidaySettingController::class, 'show']);
    Route::put('/users/{user}/holiday-settings', [UserHolidaySettingController::class, 'update']);

    // --- Departments ---
    Route::get('/departments',                   [DepartmentController::class, 'index']);
    Route::post('/departments',                  [DepartmentController::class, 'store']);
    Route::patch('/departments/{department}',    [DepartmentController::class, 'update']);
    Route::delete('/departments/{department}',   [DepartmentController::class, 'destroy']);

    // --- Accounts ---
    Route::get('/accounts',              [AccountController::class, 'index']);
    Route::post('/accounts',             [AccountController::class, 'store']);
    Route::patch('/accounts/{account}',  [AccountController::class, 'update']);
    Route::delete('/accounts/{account}', [AccountController::class, 'destroy']);

    // --- 13th Month Pay ---
    Route::get('/13th-month',          [ThirteenthMonthController::class, 'index']);
    Route::post('/13th-month/generate',[ThirteenthMonthController::class, 'generate']);

    // --- Payslips ---
    Route::get('/payslips',                      [PayslipController::class, 'index']);
    Route::post('/payslips',                     [PayslipController::class, 'generate']);
    Route::get('/payslips/13th-month',           [PayslipController::class, 'thirteenthMonth']);
    Route::post('/payslips/bulk-draft',          [PayslipController::class, 'bulkDraft']);
    Route::post('/payslips/bulk-release',        [PayslipController::class, 'bulkRelease']);
    Route::get('/payslips/{payslip}',            [PayslipController::class, 'show']);
    Route::patch('/payslips/{payslip}/release',  [PayslipController::class, 'release']);
    Route::delete('/payslips/{payslip}',         [PayslipController::class, 'destroy']);

    // --- Dashboard ---
    Route::prefix('dashboard')->group(function () {
        Route::get('/admin-kpis',     [DashboardController::class, 'adminKpis']);
        Route::get('/admin-activity', [DashboardController::class, 'adminActivity']);
        Route::get('/employee-kpis',  [DashboardController::class, 'employeeKpis']);
    });

    // --- Reports ---
    Route::prefix('reports')->group(function () {
        Route::get('/payroll-summary',    [ReportController::class, 'payrollSummary']);
        Route::get('/payroll-trend',      [ReportController::class, 'payrollTrend']);
        Route::get('/attendance',         [ReportController::class, 'attendanceSummary']);
        Route::get('/contributions',      [ReportController::class, 'contributionsSummary']);
        Route::get('/department-payroll', [ReportController::class, 'departmentPayroll']);
        Route::get('/leave-utilization',  [ReportController::class, 'leaveUtilization']);
        Route::post('/ai-insights',       [ReportController::class, 'aiInsights']);
    });

    // --- Leave Types (admin) ---
    Route::get('/leave/types',            [LeaveTypeController::class, 'index']);
    Route::post('/leave/types',           [LeaveTypeController::class, 'store']);
    Route::put('/leave/types/{type}',     [LeaveTypeController::class, 'update']);
    Route::delete('/leave/types/{type}',  [LeaveTypeController::class, 'destroy']);

    // --- Leave Applications ---
    Route::get('/leave/applications',                   [LeaveApplicationController::class, 'index']);
    Route::post('/leave/applications',                  [LeaveApplicationController::class, 'store']);
    Route::get('/leave/applications/{application}',     [LeaveApplicationController::class, 'show']);
    Route::patch('/leave/applications/{application}/review', [LeaveApplicationController::class, 'review']);
    Route::delete('/leave/applications/{application}',  [LeaveApplicationController::class, 'cancel']);

    // --- Leave Credits ---
    Route::get('/leave/credits/me',                                          [LeaveCreditController::class, 'myCredits']);
    Route::get('/admin/users/{user}/leave-credits',                          [LeaveCreditController::class, 'userCredits']);
    Route::post('/admin/users/{user}/leave-credits/assign',                  [LeaveCreditController::class, 'assign']);
    Route::delete('/admin/users/{user}/leave-credits/{leaveType}',           [LeaveCreditController::class, 'removeAssignment']);
    Route::post('/admin/users/{user}/leave-credits',                         [LeaveCreditController::class, 'upsert']);
    Route::post('/admin/leave-credits/bulk-allocate',                        [LeaveCreditController::class, 'bulkAllocate']);

    // --- Leave Monetization ---
    // bulk-process must come before {monetization} to avoid route conflict
    Route::patch('/admin/leave-monetizations/bulk-process', [LeaveMonetizationController::class, 'bulkProcess']);
    Route::get('/admin/leave-monetizations',                [LeaveMonetizationController::class, 'index']);
    Route::post('/admin/leave-monetizations/run',           [LeaveMonetizationController::class, 'run']);
    Route::patch('/admin/leave-monetizations/{monetization}', [LeaveMonetizationController::class, 'process']);
});

// ---------------------------------------------------------------------------
// External API — Desktop Timekeeping App (Sanctum Personal Access Tokens)
// ---------------------------------------------------------------------------
Route::prefix('external')->group(function () {
    // Token issuance is public but rate-limited to prevent brute force
    Route::post('/auth/token', [AuthTokenController::class, 'issue'])
        ->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'external.token:external:timekeeping'])->group(function () {
        Route::delete('/auth/token', [AuthTokenController::class, 'revoke']);

        // Refused while the Biometric add-on is off.
        Route::middleware('addon.biometric')->group(function () {
            Route::get('/users',       [ExternalUserController::class, 'index']);
            Route::get('/users/{user}', [ExternalUserController::class, 'show']);

            Route::post('/time-logs',        [ExternalTimeLogController::class, 'store']);
            Route::post('/time-logs/batch',   [ExternalTimeLogController::class, 'batch']);

            // Punch-event endpoints — one row per event, assembled server-side into a day log
            Route::post('/time-logs/punch',   [ExternalTimeLogPunchController::class, 'store']);
            Route::post('/time-logs/punches', [ExternalTimeLogPunchController::class, 'batch']);
        });
    });
});

// ---------------------------------------------------------------------------
// Desktop Tracker API — AsuraTrack (self-scoped tracker:employee tokens)
// Every route acts only on the signed-in employee; user_id is never accepted.
// ---------------------------------------------------------------------------
Route::prefix('tracker')->group(function () {
    Route::post('/auth/token', [TrackerAuthController::class, 'issue'])
        ->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'tracker.token:tracker:employee', 'tracker.desktop'])->group(function () {
        Route::delete('/auth/token',          [TrackerAuthController::class, 'revoke']);
        Route::get('/bootstrap',              [TrackerBootstrapController::class, 'show']);
        Route::post('/punches',               [TrackerPunchController::class, 'store']);
        Route::post('/activity/batch',        [TrackerActivityController::class, 'activity']);
        Route::post('/idle-logs',             [TrackerActivityController::class, 'idle']);
        Route::post('/screenshots/presign',   [TrackerScreenshotController::class, 'presign']);
        Route::post('/screenshots/confirm',   [TrackerScreenshotController::class, 'confirm']);
    });
});