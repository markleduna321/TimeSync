<?php

namespace App\Services;

use App\Models\ActivityInterval;
use App\Models\IdleLog;
use App\Models\TimeLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Stores AsuraTrack activity intervals and idle blocks for the signed-in employee.
 * Rows are skipped when their client_uuid was already received (safe retries) and
 * linked to the day's time log by user + work date when it exists. Never writes time_logs.
 */
class TrackerIngestService
{
    public function activity(User $user, array $rows): array
    {
        return $this->store($user, 'activity_intervals', ActivityInterval::class, $rows, fn ($r) => [
            'recorded_at'      => Carbon::parse($r['recorded_at'])->utc(),
            'keyboard_count'   => $r['keyboard_count'],
            'mouse_count'      => $r['mouse_count'],
            'activity_percent' => $r['activity_percent'],
            'active_app'       => $r['active_app'] ?? null,
            'window_title'     => $r['window_title'] ?? null,
            'is_idle'          => (bool) ($r['is_idle'] ?? false),
        ]);
    }

    public function idle(User $user, array $rows): array
    {
        return $this->store($user, 'idle_logs', IdleLog::class, $rows, fn ($r) => [
            'started_at'       => Carbon::parse($r['started_at'])->utc(),
            'ended_at'         => Carbon::parse($r['ended_at'])->utc(),
            'duration_minutes' => $r['duration_minutes'],
            'resolution'       => $r['resolution'],
            'note'             => $r['note'] ?? null,
        ]);
    }

    /** @param class-string<\Illuminate\Database\Eloquent\Model> $model */
    private function store(User $user, string $table, string $model, array $rows, callable $columns): array
    {
        $existing = $model::whereIn('client_uuid', array_column($rows, 'client_uuid'))->pluck('client_uuid')->flip();

        $logIds = TimeLog::where('user_id', $user->id)
            ->where(function ($q) use ($rows) {
                foreach (array_unique(array_column($rows, 'date')) as $date) {
                    $q->orWhereDate('date', $date);
                }
            })
            ->get(['id', 'date'])
            ->mapWithKeys(fn (TimeLog $log) => [$log->date->toDateString() => $log->id]);

        $now     = now();
        $insert  = [];
        $seen    = [];
        foreach ($rows as $row) {
            if ($existing->has($row['client_uuid']) || isset($seen[$row['client_uuid']])) {
                continue;
            }
            $seen[$row['client_uuid']] = true;
            $insert[] = [
                'client_uuid' => $row['client_uuid'],
                'user_id'     => $user->id,
                'time_log_id' => $logIds->get($row['date']),
                'date'        => $row['date'],
                'created_at'  => $now,
                'updated_at'  => $now,
            ] + $columns($row);
        }

        DB::transaction(function () use ($table, $insert) {
            foreach (array_chunk($insert, 200) as $chunk) {
                DB::table($table)->insertOrIgnore($chunk);
            }
        });

        return ['accepted' => count($insert), 'skipped' => count($rows) - count($insert)];
    }
}
