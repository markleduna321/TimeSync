<?php

namespace App\Services;

use App\Models\ActivityInterval;
use App\Models\IdleLog;
use App\Models\Team;
use App\Models\TimeLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Idle Reports: one summary row per employee per work date, built from AsuraTrack idle_logs.
 *
 * Visibility comes from TrackerVisibilityService (same rules as the timesheet employee list).
 *
 * time_logs is only read (for worked minutes); nothing here writes to it.
 */
class IdleReportService
{
    public const PER_PAGE = 20;

    public const EXPORT_LIMIT = 5000;

    public function __construct(private TrackerVisibilityService $visibility) {}

    public function canFilterOthers(User $viewer): bool
    {
        return $this->visibility->canFilterOthers($viewer);
    }

    /** @return array{paginator: LengthAwarePaginator, kpis: array} */
    public function report(User $viewer, array $filters, int $page): array
    {
        $rows = $this->summaryRows($viewer, $filters);

        $pageRows = $rows->forPage($page, self::PER_PAGE)->values();
        $pageRows = $this->attachBlocks($pageRows);

        return [
            'paginator' => new LengthAwarePaginator($pageRows, $rows->count(), self::PER_PAGE, $page),
            'kpis'      => $this->kpis($rows),
        ];
    }

    /**
     * Every filtered row with its idle blocks, for .xlsx export.
     *
     * @throws ValidationException
     */
    public function export(User $viewer, array $filters): Collection
    {
        $rows = $this->summaryRows($viewer, $filters);

        if ($rows->sum('block_count') > self::EXPORT_LIMIT) {
            throw ValidationException::withMessages([
                'date_to' => 'This export has more than '.number_format(self::EXPORT_LIMIT).' idle blocks. Choose a shorter date range or add filters.',
            ]);
        }

        return $this->attachBlocks($rows);
    }

    private function summaryRows(User $viewer, array $filters): Collection
    {
        $from = $filters['date_from'];
        $to   = $filters['date_to'];

        $base = IdleLog::query()->whereBetween('date', [$from, $to]);
        $this->visibility->applyTo($base, $viewer);
        $this->applyFilters($base, $viewer, $filters);

        $grouped = (clone $base)
            ->selectRaw('user_id, date, SUM(duration_minutes) AS total_idle_minutes, COUNT(*) AS block_count')
            ->selectRaw("SUM(CASE WHEN resolution = 'auto_paused' THEN 1 ELSE 0 END) AS auto_paused_count")
            ->groupBy('user_id', 'date')
            ->toBase()
            ->get();

        // A resolution filter keeps days with at least one matching block; their totals still cover the whole day.
        if (! empty($filters['resolution'])) {
            $matching = (clone $base)->where('resolution', $filters['resolution'])
                ->toBase()->distinct()->get(['user_id', 'date'])
                ->map(fn ($r) => $this->key($r->user_id, $r->date))
                ->flip();
            $grouped = $grouped->filter(fn ($r) => $matching->has($this->key($r->user_id, $r->date)));
        }

        if ($grouped->isEmpty()) {
            return collect();
        }

        $userIds = $grouped->pluck('user_id')->unique()->values();
        $names   = User::whereIn('id', $userIds)->get()->mapWithKeys(fn (User $u) => [$u->id => $u->name]);

        $worked = TimeLog::whereIn('user_id', $userIds)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->get()
            ->mapWithKeys(fn (TimeLog $log) => [$this->key($log->user_id, $log->date) => $log->total_worked_minutes]);

        $activity = ActivityInterval::query()
            ->whereIn('user_id', $userIds)
            ->whereBetween('date', [$from, $to])
            ->selectRaw('user_id, date, AVG(activity_percent) AS avg_activity')
            ->groupBy('user_id', 'date')
            ->toBase()
            ->get()
            ->mapWithKeys(fn ($r) => [$this->key($r->user_id, $r->date) => (float) $r->avg_activity]);

        return $grouped
            ->map(function ($r) use ($names, $worked, $activity) {
                $key       = $this->key($r->user_id, $r->date);
                $idle      = (int) $r->total_idle_minutes;
                $workedMin = $worked->get($key);
                $avg       = $activity->get($key);

                return [
                    'user_id'              => (int) $r->user_id,
                    'employee_name'        => $names->get($r->user_id, 'Unknown'),
                    'date'                 => $this->dateString($r->date),
                    'worked_minutes'       => $workedMin,
                    'total_idle_minutes'   => $idle,
                    'idle_percent'         => $workedMin ? round(min(100, $idle / $workedMin * 100), 1) : null,
                    'avg_activity_percent' => $avg === null ? null : round($avg, 1),
                    'block_count'          => (int) $r->block_count,
                    'auto_paused_count'    => (int) $r->auto_paused_count,
                ];
            })
            ->sort(fn ($a, $b) => [$b['date'], $a['employee_name']] <=> [$a['date'], $b['employee_name']])
            ->values();
    }

    private function kpis(Collection $rows): array
    {
        $withWorked = $rows->filter(fn ($r) => $r['worked_minutes'] > 0);
        $workedSum  = $withWorked->sum('worked_minutes');

        return [
            'total_idle_hours'  => round($rows->sum('total_idle_minutes') / 60, 1),
            'avg_idle_percent'  => $workedSum > 0 ? round($withWorked->sum('total_idle_minutes') / $workedSum * 100, 1) : null,
            'auto_paused_count' => $rows->sum('auto_paused_count'),
            'days'              => $rows->count(),
        ];
    }

    private function attachBlocks(Collection $rows): Collection
    {
        if ($rows->isEmpty()) {
            return $rows;
        }

        $blocks = IdleLog::whereIn('user_id', $rows->pluck('user_id')->unique())
            ->whereIn('date', $rows->pluck('date')->unique())
            ->orderBy('started_at')
            ->get()
            ->groupBy(fn (IdleLog $log) => $this->key($log->user_id, $log->date));

        return $rows->map(fn ($row) => $row + [
            'blocks' => $blocks->get($this->key($row['user_id'], $row['date']), collect())->values(),
        ]);
    }

    private function applyFilters(Builder $query, User $viewer, array $filters): void
    {
        // Employees only ever see themselves, so other-people filters are ignored.
        if (! $this->canFilterOthers($viewer)) {
            return;
        }

        if (! empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }
        if (! empty($filters['department_id'])) {
            $query->whereIn('user_id', User::where('department_id', $filters['department_id'])->select('id'));
        }
        if (! empty($filters['team_id'])) {
            $query->whereIn('user_id', Team::findOrFail($filters['team_id'])->members()->select('users.id'));
        }
    }

    private function key(int|string $userId, mixed $date): string
    {
        return $userId.'|'.$this->dateString($date);
    }

    private function dateString(mixed $date): string
    {
        return $date instanceof \DateTimeInterface
            ? $date->format('Y-m-d')
            : Carbon::parse($date)->toDateString();
    }
}
