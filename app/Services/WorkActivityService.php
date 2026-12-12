<?php

namespace App\Services;

use App\Models\ActivityInterval;
use App\Models\ActivityScreenshot;
use App\Models\IdleLog;
use App\Models\TimeLog;
use App\Models\TrackerPunchAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * One day's AsuraTrack activity for the Work Activity drawer: hourly activity,
 * top apps, idle blocks and screenshots (15-minute signed R2 URLs).
 *
 * Read-only. Monitoring rows are matched by time_log_id, or by user + work date
 * when the desktop app synced them before the day's time log existed.
 */
class WorkActivityService
{
    public const DISK = 'r2';

    public const URL_TTL_MINUTES = 15;

    public const TOP_APPS = 5;

    public function forTimeLog(TimeLog $log): array
    {
        $tz = env('APP_LOCAL_TIMEZONE', 'Asia/Manila');

        $intervals = $this->scoped(ActivityInterval::query(), $log)->orderBy('recorded_at')->get();

        $hourly = $intervals
            ->groupBy(fn (ActivityInterval $i) => $i->recorded_at->copy()->setTimezone($tz)->format('H:00'))
            ->map(fn ($group, $hour) => [
                'hour'             => $hour,
                'minutes'          => $group->count(),
                'activity_percent' => (int) round($group->avg('activity_percent')),
            ])
            ->values();

        $tracked = $intervals->count();
        $topApps = $intervals
            ->filter(fn (ActivityInterval $i) => filled($i->active_app))
            ->groupBy('active_app')
            ->map(fn ($group, $app) => [
                'app'     => $app,
                'minutes' => $group->count(),
                'percent' => $tracked ? (int) round($group->count() / $tracked * 100) : 0,
            ])
            ->sortByDesc('minutes')
            ->take(self::TOP_APPS)
            ->values();

        $available   = $this->screenshotsAvailable();
        $screenshots = $available
            ? $this->scoped(ActivityScreenshot::query(), $log)
                ->where('status', 'uploaded')
                ->orderBy('captured_at')
                ->orderBy('screen_index')
                ->get()
                ->each(fn (ActivityScreenshot $s) => $s->setAttribute('signed_url', $this->signedUrl($s->storage_key)))
            : collect();

        return [
            'time_log'                 => $log,
            'overall_activity_percent' => $tracked ? round($intervals->avg('activity_percent'), 1) : null,
            'tracked_minutes'          => $tracked,
            'hourly'                   => $hourly,
            'top_apps'                 => $topApps,
            'idle_blocks'              => $this->scoped(IdleLog::query(), $log)->orderBy('started_at')->get(),
            'flagged_punches'          => TrackerPunchAudit::where('tracker_punch_audits.user_id', $log->user_id)
                ->where('flagged', true)
                ->whereHas('punch', fn ($q) => $q->whereDate('date', $log->date->toDateString()))
                ->count(),
            'screenshots_available'    => $available,
            'screenshots'              => $screenshots,
        ];
    }

    public function screenshotsAvailable(): bool
    {
        $disk = config('filesystems.disks.'.self::DISK, []);

        return filled($disk['bucket'] ?? null) && filled($disk['key'] ?? null)
            && filled($disk['secret'] ?? null) && filled($disk['endpoint'] ?? null);
    }

    private function scoped(Builder $query, TimeLog $log): Builder
    {
        return $query
            ->where('user_id', $log->user_id)
            ->where(fn ($q) => $q->where('time_log_id', $log->id)
                ->orWhere(fn ($q) => $q->whereNull('time_log_id')->where('date', $log->date->toDateString())));
    }

    private function signedUrl(string $key): ?string
    {
        try {
            return Storage::disk(self::DISK)->temporaryUrl($key, now()->addMinutes(self::URL_TTL_MINUTES));
        } catch (\Throwable $e) {
            Log::warning('Could not sign AsuraTrack screenshot URL.', ['error' => $e->getMessage()]);

            return null;
        }
    }
}
