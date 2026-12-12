<?php

namespace App\Services;

use App\Models\Schedule;
use App\Models\ScheduleOverride;
use App\Models\TimeLog;
use App\Models\User;
use App\Models\UserBreakConfig;

/** Everything the AsuraTrack desktop app needs at start-up and on its 15-minute refresh. Read-only. */
class TrackerBootstrapService
{
    /** An open log older than this is treated as an unclosed previous shift. */
    public const STALE_SHIFT_HOURS = 16;

    public function __construct(
        private TrackerSettingService $settings,
        private ClockInMethodService $methods,
    ) {}

    public static function localTimezone(): string
    {
        return env('APP_LOCAL_TIMEZONE', 'Asia/Manila');
    }

    public function forUser(User $user): array
    {
        $today = now()->setTimezone(self::localTimezone())->toDateString();

        return [
            'user'               => $user,
            'tracker_settings'   => $this->settings->resolveForUser($user),
            'clock_in_methods'   => $this->methods->forUser($user),
            'schedule'           => Schedule::where('user_id', $user->id)->first(),
            'schedule_overrides' => ScheduleOverride::where('user_id', $user->id)
                ->whereDate('date', '>=', now()->setTimezone(self::localTimezone())->subDay()->toDateString())
                ->whereDate('date', '<=', now()->setTimezone(self::localTimezone())->addDays(30)->toDateString())
                ->orderBy('date')
                ->get(),
            'break_config'       => UserBreakConfig::where('user_id', $user->id)->first() ?? new UserBreakConfig(),
            'local_date'         => $today,
            'today_time_log'     => $this->logFor($user, $today),
            'open_time_log'      => $this->openTimeLog($user),
            'has_stale_open_time_log' => $this->hasStaleOpenTimeLog($user),
        ];
    }

    public function logFor(User $user, string $date): ?TimeLog
    {
        return TimeLog::where('user_id', $user->id)->whereDate('date', $date)->first();
    }

    /** The shift currently in progress (possibly started yesterday), if any. */
    public function openTimeLog(User $user): ?TimeLog
    {
        return TimeLog::where('user_id', $user->id)
            ->whereNotNull('clock_in')
            ->whereNull('clock_out')
            ->where('clock_in', '>=', now()->subHours(self::STALE_SHIFT_HOURS))
            ->orderByDesc('clock_in')
            ->first();
    }

    public function hasStaleOpenTimeLog(User $user): bool
    {
        $latestOpenLog = TimeLog::where('user_id', $user->id)
            ->whereNotNull('clock_in')
            ->whereNull('clock_out')
            ->orderByDesc('clock_in')
            ->first();

        return $latestOpenLog !== null &&
            $latestOpenLog->clock_in->lt(now()->subHours(self::STALE_SHIFT_HOURS));
    }
}
