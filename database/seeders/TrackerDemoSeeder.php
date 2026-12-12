<?php

namespace Database\Seeders;

use App\Models\IdleLog;
use App\Models\TimeLog;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Demo AsuraTrack monitoring data for Idle Reports / Work Activity, until the
 * desktop app sends real data. Run manually:
 *
 *   php artisan db:seed --class=TrackerDemoSeeder
 *
 * Reads completed employee time_logs from the last 14 days and writes only to
 * activity_intervals and idle_logs. It never creates or changes time_logs.
 * Days that already have idle data are skipped, so it is safe to re-run.
 */
class TrackerDemoSeeder extends Seeder
{
    private const DAYS = 14;

    private const APPS = [
        ['Google Chrome', 'TimeSync — Timesheets'],
        ['Microsoft Excel', 'Payroll Summary.xlsx'],
        ['Visual Studio Code', 'IdleReportService.php — TimeSync'],
        ['Slack', 'general — AsuraTech'],
        ['Microsoft Outlook', 'Inbox'],
        ['Zoom', 'Daily Stand-up'],
    ];

    private const NOTES = [null, null, 'Phone call', 'Client meeting', 'Reviewing printed documents', 'Helping a teammate'];

    public function run(): void
    {
        mt_srand(20261212);

        $logs = TimeLog::query()
            ->whereNotNull('clock_in')
            ->whereNotNull('clock_out')
            ->whereDate('date', '>=', now()->subDays(self::DAYS)->toDateString())
            ->whereHas('user.roles', fn ($q) => $q->where('slug', 'employee'))
            ->whereNotIn('id', IdleLog::whereNotNull('time_log_id')->select('time_log_id'))
            ->orderBy('date')
            ->get();

        foreach ($logs as $log) {
            DB::transaction(fn () => $this->seedDay($log));
        }

        $this->command?->info("Seeded tracker demo data for {$logs->count()} time log(s).");
    }

    private function seedDay(TimeLog $log): void
    {
        $date  = $log->date->toDateString();
        $start = $log->clock_in->copy()->startOfMinute();
        $end   = $log->clock_out->copy()->startOfMinute();
        if ($end->lte($start)) {
            return;
        }

        $idleBlocks = $this->idleBlocks($log, $start, $end);
        $now        = now();
        $rows       = [];

        for ($minute = $start->copy(); $minute->lt($end); $minute->addMinute()) {
            if ($log->lunch_start && $log->lunch_end && $minute->gte($log->lunch_start) && $minute->lt($log->lunch_end)) {
                continue;
            }

            $idle = collect($idleBlocks)->contains(fn ($b) => $minute->gte($b['started_at']) && $minute->lt($b['ended_at']));
            [$app, $title] = self::APPS[mt_rand(0, count(self::APPS) - 1)];
            $keys  = $idle ? 0 : mt_rand(0, 140);
            $mouse = $idle ? 0 : mt_rand(5, 90);

            $rows[] = [
                'client_uuid'      => (string) Str::uuid(),
                'user_id'          => $log->user_id,
                'time_log_id'      => $log->id,
                'date'             => $date,
                'recorded_at'      => $minute->copy(),
                'keyboard_count'   => $keys,
                'mouse_count'      => $mouse,
                'activity_percent' => $idle ? 0 : min(100, (int) round(($keys + $mouse) / 1.6)),
                'active_app'       => $app,
                'window_title'     => $title,
                'is_idle'          => $idle,
                'created_at'       => $now,
                'updated_at'       => $now,
            ];

            if (count($rows) === 500) {
                DB::table('activity_intervals')->insert($rows);
                $rows = [];
            }
        }

        if ($rows) {
            DB::table('activity_intervals')->insert($rows);
        }

        foreach ($idleBlocks as $block) {
            DB::table('idle_logs')->insert($block + [
                'client_uuid' => (string) Str::uuid(),
                'user_id'     => $log->user_id,
                'time_log_id' => $log->id,
                'date'        => $date,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
        }
    }

    /** 0–3 non-overlapping idle blocks inside the worked span. */
    private function idleBlocks(TimeLog $log, Carbon $start, Carbon $end): array
    {
        $span   = (int) $start->diffInMinutes($end);
        $blocks = [];

        for ($i = 0, $count = mt_rand(0, 3); $i < $count && $span > 60; $i++) {
            $duration  = mt_rand(5, 25);
            $blockFrom = $start->copy()->addMinutes(mt_rand(15, max(16, $span - $duration - 15)));
            $blockTo   = $blockFrom->copy()->addMinutes($duration);

            $overlaps = collect($blocks)->contains(fn ($b) => $blockFrom->lt($b['ended_at']) && $blockTo->gt($b['started_at']));
            $inLunch  = $log->lunch_start && $log->lunch_end
                && $blockFrom->lt($log->lunch_end) && $blockTo->gt($log->lunch_start);
            if ($overlaps || $inLunch) {
                continue;
            }

            $roll       = mt_rand(1, 10);
            $resolution = $roll <= 6 ? 'resumed' : ($roll <= 8 ? 'switched_to_break' : 'auto_paused');

            $blocks[] = [
                'started_at'       => $blockFrom,
                'ended_at'         => $blockTo,
                'duration_minutes' => $duration,
                'resolution'       => $resolution,
                'note'             => $resolution === 'resumed' ? self::NOTES[mt_rand(0, count(self::NOTES) - 1)] : null,
            ];
        }

        return $blocks;
    }
}
