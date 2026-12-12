<?php

namespace App\Services;

use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Whose AsuraTrack monitoring data (idle logs, activity, screenshots) a user may see.
 * Mirrors TimesheetController::subjects, plus always yourself:
 *   super admin: everyone · admin: everyone except super admins
 *   manager: members of managed teams · team lead: members of led teams
 *   anyone else: only themselves.
 */
class TrackerVisibilityService
{
    public function canFilterOthers(User $viewer): bool
    {
        return $viewer->hasAnyRole(['super_admin', 'admin', 'manager', 'team_lead']);
    }

    public function applyTo(Builder $query, User $viewer, string $column = 'user_id'): void
    {
        if ($viewer->hasRole('super_admin')) {
            return;
        }

        if ($viewer->hasRole('admin')) {
            $query->where(fn ($q) => $q->whereNotIn($column, $this->superAdminIds())->orWhere($column, $viewer->id));

            return;
        }

        $query->whereIn($column, $this->teamMemberIds($viewer)->push($viewer->id)->unique()->values());
    }

    public function canView(User $viewer, int $userId): bool
    {
        if ($viewer->id === $userId || $viewer->hasRole('super_admin')) {
            return true;
        }

        if ($viewer->hasRole('admin')) {
            return ! User::whereKey($userId)->whereIn('id', $this->superAdminIds())->exists();
        }

        return $this->teamMemberIds($viewer)->contains($userId);
    }

    private function superAdminIds(): Builder
    {
        return User::whereHas('roles', fn ($q) => $q->where('slug', 'super_admin'))->select('id');
    }

    private function teamMemberIds(User $viewer): Collection
    {
        $teams = match (true) {
            $viewer->hasRole('manager')   => $viewer->managedTeams(),
            $viewer->hasRole('team_lead') => $viewer->ledTeams(),
            default                       => null,
        };

        return $teams
            ? $teams->with('members:id')->get()->flatMap(fn (Team $t) => $t->members->pluck('id'))->unique()->values()
            : collect();
    }
}
