<?php

namespace App\Services;

use App\Models\Team;
use App\Models\TrackerSetting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * AsuraTrack desktop monitoring settings.
 *
 * Resolution order per field: user override → team override → company default.
 * When a user belongs to several teams with overrides for the same field,
 * the most recently updated team override wins.
 *
 * Overrides whose team or user no longer exists are ignored rather than
 * deleted, so team/user deletion code does not need to know about this table.
 */
class TrackerSettingService
{
    public function company(): TrackerSetting
    {
        return TrackerSetting::where('scope_type', TrackerSetting::SCOPE_COMPANY)->orderBy('id')->first()
            ?? TrackerSetting::create(['scope_type' => TrackerSetting::SCOPE_COMPANY] + TrackerSetting::DEFAULTS);
    }

    /**
     * Team and user overrides for existing targets, each with `target_name`
     * and (team overrides only) `conflicts`: other team overrides that share
     * members and set at least one of the same fields.
     */
    public function overrides(): Collection
    {
        $rows = TrackerSetting::where('scope_type', '!=', TrackerSetting::SCOPE_COMPANY)->orderBy('scope_type')->get();

        $teams = Team::whereIn('id', $rows->where('scope_type', TrackerSetting::SCOPE_TEAM)->pluck('scope_id'))
            ->pluck('name', 'id');
        $users = User::whereIn('id', $rows->where('scope_type', TrackerSetting::SCOPE_USER)->pluck('scope_id'))
            ->get()
            ->mapWithKeys(fn (User $user) => [$user->id => $user->name]);

        $rows = $rows
            ->filter(fn (TrackerSetting $row) => $row->scope_type === TrackerSetting::SCOPE_TEAM
                ? $teams->has($row->scope_id)
                : $users->has($row->scope_id))
            ->each(function (TrackerSetting $row) use ($teams, $users) {
                $row->target_name = $row->scope_type === TrackerSetting::SCOPE_TEAM
                    ? $teams[$row->scope_id]
                    : $users[$row->scope_id];
            })
            ->sortBy(fn (TrackerSetting $row) => [$row->scope_type, mb_strtolower($row->target_name)])
            ->values();

        $this->attachTeamConflicts($rows);

        return $rows;
    }

    /** Effective settings for one employee — what the desktop app will use. */
    public function resolveForUser(User $user): array
    {
        $resolved = $this->company()->only(TrackerSetting::fields());

        $teamOverrides = TrackerSetting::where('scope_type', TrackerSetting::SCOPE_TEAM)
            ->whereIn('scope_id', $user->teams()->pluck('teams.id'))
            ->orderBy('updated_at')
            ->orderBy('id')
            ->get();

        $userOverride = TrackerSetting::where('scope_type', TrackerSetting::SCOPE_USER)
            ->where('scope_id', $user->id)
            ->first();

        foreach ([...$teamOverrides, $userOverride] as $override) {
            if (! $override) {
                continue;
            }
            foreach ($override->overriddenFields() as $field) {
                $resolved[$field] = $override->{$field};
            }
        }

        // Layers can be saved independently, so never auto-pause before the idle prompt fires.
        $resolved['auto_pause_minutes'] = max($resolved['auto_pause_minutes'], $resolved['idle_threshold_minutes']);

        return $resolved;
    }

    /** Save the company defaults or one team/user override. */
    public function upsert(array $data): TrackerSetting
    {
        $values = collect(TrackerSetting::fields())
            ->mapWithKeys(fn ($field) => [$field => $data[$field] ?? null])
            ->all();

        if ($data['scope_type'] === TrackerSetting::SCOPE_COMPANY) {
            $setting = $this->company();
            $setting->update($values);

            return $setting;
        }

        return DB::transaction(fn () => TrackerSetting::updateOrCreate(
            ['scope_type' => $data['scope_type'], 'scope_id' => (int) $data['scope_id']],
            $values,
        ));
    }

    /** @throws ValidationException */
    public function deleteOverride(TrackerSetting $setting): void
    {
        if ($setting->isCompany()) {
            throw ValidationException::withMessages([
                'scope_type' => 'Company defaults cannot be deleted.',
            ]);
        }

        $setting->delete();
    }

    /** Name of the team or user an override targets, or null if it no longer exists. */
    public function targetName(TrackerSetting $setting): ?string
    {
        return match ($setting->scope_type) {
            TrackerSetting::SCOPE_TEAM => Team::whereKey($setting->scope_id)->value('name'),
            TrackerSetting::SCOPE_USER => User::find($setting->scope_id)?->name,
            default                    => 'Company',
        };
    }

    private function attachTeamConflicts(Collection $rows): void
    {
        $teamRows = $rows->where('scope_type', TrackerSetting::SCOPE_TEAM)->values();

        $membersByTeam = DB::table('team_user')
            ->whereIn('team_id', $teamRows->pluck('scope_id'))
            ->get(['team_id', 'user_id'])
            ->groupBy('team_id')
            ->map(fn ($members) => $members->pluck('user_id')->all());

        foreach ($teamRows as $row) {
            $members = $membersByTeam->get($row->scope_id, []);
            $fields  = $row->overriddenFields();

            $row->conflicts = $teamRows
                ->reject(fn ($other) => $other->id === $row->id)
                ->filter(fn ($other) => array_intersect($fields, $other->overriddenFields())
                    && array_intersect($members, $membersByTeam->get($other->scope_id, [])))
                ->pluck('target_name')
                ->values()
                ->all();
        }
    }
}
