<?php

namespace App\Services;

use App\Models\TimeLog;
use App\Models\TimeLogPunch;
use App\Models\TrackerPunchAudit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Applies AsuraTrack desktop punches for the signed-in employee only.
 *
 * Writes the existing time_log_punches enum and time_logs fields used by payroll
 * and attendance, folding explicit desktop events separately from legacy events.
 * Clock-skew details go to tracker_punch_audits.
 */
class TrackerPunchService
{
    /** Allowed difference between a real-time punch and the server clock. */
    public const MAX_SKEW_SECONDS = 120;

    /**
     * @param  array<int, array>  $punches  validated entries
     * @param  string|null  $clientTime  the device clock when it sent the batch (UTC)
     */
    public function apply(User $user, array $punches, ?string $clientTime): array
    {
        $now          = now();
        $deviceSkew   = $clientTime ? (int) round(Carbon::parse($clientTime)->getTimestamp() - $now->getTimestamp()) : null;
        $localTz      = TrackerBootstrapService::localTimezone();
        $results      = [];

        $sorted = collect($punches)->sortBy(fn ($p) => Carbon::parse($p['timestamp'])->getTimestamp())->values();

        foreach ($sorted as $punch) {
            $timestamp = Carbon::parse($punch['timestamp'])->utc();
            $realtime  = (bool) ($punch['is_realtime'] ?? false);
            $row       = ['device_log_id' => $punch['device_log_id'], 'log_type' => $punch['log_type'], 'date' => $punch['date']];

            if (TimeLogPunch::where('device_log_id', $punch['device_log_id'])->exists()) {
                $results[] = $row + ['status' => 'ok', 'result' => 'skipped'];
                continue;
            }

            // The work date is the local shift-start date: the punch's local date or the day before (overnight).
            $localDate = $timestamp->copy()->setTimezone($localTz)->toDateString();
            $dayBefore = $timestamp->copy()->setTimezone($localTz)->subDay()->toDateString();
            if (! in_array($punch['date'], [$localDate, $dayBefore], true)) {
                $results[] = $row + ['status' => 'error', 'code' => 'invalid_date',
                    'message' => "The work date must be {$localDate} or {$dayBefore} for this timestamp."];
                continue;
            }

            $punchSkew = $timestamp->getTimestamp() - $now->getTimestamp(); // positive = punch is in the future
            if ($realtime && abs($punchSkew) > self::MAX_SKEW_SECONDS) {
                $results[] = $row + ['status' => 'error', 'code' => 'clock_skew',
                    'message' => 'This punch is more than 2 minutes away from the server time. Check the computer clock.'];
                continue;
            }

            // Offline punches are accepted; flag device clock drift or punches from the future.
            $skew    = $realtime ? $punchSkew : $deviceSkew;
            $flagged = ($skew !== null && abs($skew) > self::MAX_SKEW_SECONDS) || $punchSkew > self::MAX_SKEW_SECONDS;
            $storedType = match ($punch['log_type']) {
                'lunch_start', 'break_start' => 'break_out',
                'lunch_end', 'break_end' => 'break_in',
                default => $punch['log_type'],
            };

            try {
                $log = DB::transaction(function () use ($user, $punch, $timestamp, $realtime, $now, $skew, $flagged, $storedType) {
                    $stored = TimeLogPunch::create([
                        'device_log_id' => $punch['device_log_id'],
                        'user_id'       => $user->id,
                        'date'          => $punch['date'],
                        'punched_at'    => $timestamp,
                        'log_type'      => $storedType,
                    ]);

                    TrackerPunchAudit::create([
                        'time_log_punch_id' => $stored->id,
                        'user_id'           => $user->id,
                        'is_realtime'       => $realtime,
                        'client_timestamp'  => $timestamp,
                        'received_at'       => $now,
                        'skew_seconds'      => $skew,
                        'flagged'           => $flagged,
                    ]);

                    return $this->fold($user, $punch['date'], $punch['log_type'], $timestamp);
                });

                $results[] = $row + ['status' => 'ok', 'result' => 'applied', 'flagged' => $flagged, 'time_log_status' => $log->status];
            } catch (\Throwable $e) {
                report($e);
                $results[] = $row + ['status' => 'error', 'code' => 'failed', 'message' => 'The punch could not be saved. Retry later.'];
            }
        }

        return $results;
    }

    /** Same log_type → time_logs mapping as the biometric punch API. */
    private function fold(User $user, string $date, string $type, Carbon $ts): TimeLog
    {
        $log = TimeLog::where('user_id', $user->id)->whereDate('date', $date)->first()
            ?? TimeLog::create(['user_id' => $user->id, 'date' => $date, 'status' => 'active']);

        switch ($type) {
            case 'clock_in':
                $log->clock_in = $ts;
                $log->status   = 'active';
                break;

            case 'clock_out':
                $log->clock_out = $ts;
                $log->status    = 'clocked_out';
                $breaks = $log->breaks ?? [];
                foreach (array_reverse(array_keys($breaks)) as $i) {
                    if (! empty($breaks[$i]['start']) && empty($breaks[$i]['end'])) {
                        $breaks[$i]['end'] = $ts->toISOString();
                        break;
                    }
                }
                $log->breaks = $breaks;
                break;

            case 'lunch_start':
                $log->lunch_start = $ts;
                $log->status      = 'on_lunch';
                break;

            case 'lunch_end':
                $log->lunch_end = $ts;
                $log->status    = 'active';
                break;

            case 'break_start':
                $breaks   = $log->breaks ?? [];
                $breaks[] = ['start' => $ts->toISOString(), 'end' => null];
                $log->breaks = $breaks;
                $log->status = 'on_break';
                break;

            case 'break_end':
                $breaks = $log->breaks ?? [];
                foreach (array_reverse(array_keys($breaks)) as $i) {
                    if (empty($breaks[$i]['end'])) {
                        $breaks[$i]['end'] = $ts->toISOString();
                        break;
                    }
                }
                $log->breaks = $breaks;
                $log->status = 'active';
                break;

            case 'break_out':
                if (is_null($log->lunch_start)) {
                    $log->lunch_start = $ts;
                    $log->status      = 'on_lunch';
                } else {
                    $breaks      = $log->breaks ?? [];
                    $breaks[]    = ['start' => $ts->toISOString(), 'end' => null];
                    $log->breaks = $breaks;
                    $log->status = 'on_break';
                }
                break;

            case 'break_in':
                if (! is_null($log->lunch_start) && is_null($log->lunch_end)) {
                    $log->lunch_end = $ts;
                    $log->status    = 'active';
                } else {
                    $breaks = $log->breaks ?? [];
                    foreach (array_reverse(array_keys($breaks)) as $i) {
                        if (empty($breaks[$i]['end'])) {
                            $breaks[$i]['end'] = $ts->toISOString();
                            break;
                        }
                    }
                    $log->breaks = $breaks;
                    $log->status = 'active';
                }
                break;
        }

        $log->save();

        return $log;
    }
}
