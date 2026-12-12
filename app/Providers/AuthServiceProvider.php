<?php

namespace App\Providers;

use App\Models\Account;
use App\Models\AddonPlan;
use App\Models\AllowanceType;
use App\Models\AttendanceCorrection;
use App\Models\CompanyDocument;
use App\Models\CompanyDocumentRelease;
use App\Models\DeductionType;
use App\Models\Department;
use App\Models\Holiday;
use App\Models\HolidayCountry;
use App\Models\IdleLog;
use App\Models\Payslip;
use App\Models\Schedule;
use App\Models\ScheduleOverride;
use App\Models\SeatPlan;
use App\Models\Team;
use App\Models\TimeLog;
use App\Models\TrackerSetting;
use App\Models\TrainingEntry;
use App\Models\User;
use App\Models\UserAllowance;
use App\Models\UserBreakConfig;
use App\Models\UserClockInMethod;
use App\Models\UserDocument;
use App\Models\UserExperience;
use App\Models\UserProfile;
use App\Models\UserSignature;
use App\Policies\AccountPolicy;
use App\Policies\AddonPlanPolicy;
use App\Policies\AllowanceTypePolicy;
use App\Policies\AttendanceCorrectionPolicy;
use App\Policies\BreakConfigPolicy;
use App\Policies\ClockInMethodPolicy;
use App\Policies\CompanyDocumentPolicy;
use App\Policies\CompanyDocumentReleasePolicy;
use App\Policies\DeductionTypePolicy;
use App\Policies\DepartmentPolicy;
use App\Policies\HolidayCountryPolicy;
use App\Policies\HolidayPolicy;
use App\Policies\IdleLogPolicy;
use App\Policies\PayslipPolicy;
use App\Policies\ScheduleOverridePolicy;
use App\Policies\SchedulePolicy;
use App\Policies\SeatPlanPolicy;
use App\Policies\TeamPolicy;
use App\Policies\TimeLogPolicy;
use App\Policies\TrackerSettingPolicy;
use App\Policies\TrainingEntryPolicy;
use App\Policies\UserAllowancePolicy;
use App\Policies\UserDocumentPolicy;
use App\Policies\UserExperiencePolicy;
use App\Policies\UserPolicy;
use App\Policies\UserProfilePolicy;
use App\Policies\UserSignaturePolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        Account::class => AccountPolicy::class,
        AllowanceType::class => AllowanceTypePolicy::class,
        AttendanceCorrection::class => AttendanceCorrectionPolicy::class,
        CompanyDocument::class => CompanyDocumentPolicy::class,
        CompanyDocumentRelease::class => CompanyDocumentReleasePolicy::class,
        Department::class => DepartmentPolicy::class,
        DeductionType::class => DeductionTypePolicy::class,
        Holiday::class => HolidayPolicy::class,
        HolidayCountry::class => HolidayCountryPolicy::class,
        Payslip::class => PayslipPolicy::class,
        User::class => UserPolicy::class,
        UserAllowance::class => UserAllowancePolicy::class,
        TimeLog::class => TimeLogPolicy::class,
        Schedule::class => SchedulePolicy::class,
        ScheduleOverride::class => ScheduleOverridePolicy::class,
        SeatPlan::class => SeatPlanPolicy::class,
        UserBreakConfig::class => BreakConfigPolicy::class,
        Team::class => TeamPolicy::class,
        TrainingEntry::class => TrainingEntryPolicy::class,
        TrackerSetting::class => TrackerSettingPolicy::class,
        UserClockInMethod::class => ClockInMethodPolicy::class,
        IdleLog::class => IdleLogPolicy::class,
        AddonPlan::class => AddonPlanPolicy::class,
        UserDocument::class => UserDocumentPolicy::class,
        UserExperience::class => UserExperiencePolicy::class,
        UserProfile::class => UserProfilePolicy::class,
        UserSignature::class => UserSignaturePolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $this->registerPolicies();

        // Document assignments and personal signatures must not bypass their policies.
        // Holiday countries are admin-only, so managers must not bypass that policy either.
        // The seat plan is changed by super admins only.
        // Desktop tracker settings are admin-only, so managers must not bypass that policy.
        // Clock-in methods are admin-only too (each user may read their own).
        // Add-ons (biometric / AsuraTrack seats and pricing) are changed by super admins only.
        Gate::before(function ($user, $ability, array $arguments) {
            $resource = $arguments[0] ?? null;
            if ($resource === CompanyDocument::class || $resource instanceof CompanyDocument
                || $resource === CompanyDocumentRelease::class || $resource instanceof CompanyDocumentRelease
                || $resource === UserSignature::class || $resource instanceof UserSignature
                || $resource === HolidayCountry::class || $resource instanceof HolidayCountry
                || $resource === SeatPlan::class || $resource instanceof SeatPlan
                || $resource === TrackerSetting::class || $resource instanceof TrackerSetting
                || $resource === UserClockInMethod::class || $resource instanceof UserClockInMethod
                || $resource === AddonPlan::class || $resource instanceof AddonPlan) {
                return null;
            }
            // Holiday-calendar settings and payroll settings affect pay: admin-only, decided by UserPolicy.
            if (in_array($ability, ['manageHolidaySettings', 'managePayroll'], true)) {
                return null;
            }
            // Allowances are admin-only (UserAllowancePolicy); managers must not bypass it.
            if ($resource === UserAllowance::class || $resource instanceof UserAllowance) {
                return null;
            }
            if ($user->hasAnyRole(['super_admin', 'admin', 'manager'])) {
                return true;
            }
        });
    }
}
