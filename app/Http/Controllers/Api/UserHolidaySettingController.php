<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateUserHolidaySettingRequest;
use App\Http\Resources\UserHolidaySettingResource;
use App\Models\User;

class UserHolidaySettingController extends Controller
{
    /**
     * GET /api/users/{user}/holiday-settings
     */
    public function show(User $user): UserHolidaySettingResource
    {
        $this->authorize('manageHolidaySettings', $user);

        return new UserHolidaySettingResource($user->load('holidayCountry'));
    }

    /**
     * PUT /api/users/{user}/holiday-settings
     */
    public function update(UpdateUserHolidaySettingRequest $request, User $user): UserHolidaySettingResource
    {
        $this->authorize('manageHolidaySettings', $user);

        $international = $request->boolean('holiday_international_enabled');

        // Not mass-assigned: these columns are deliberately outside User::$fillable.
        $user->holiday_local_enabled = $request->boolean('holiday_local_enabled');
        $user->holiday_international_enabled = $international;
        // The country is only meaningful while international holidays are on.
        $user->holiday_country_id = $international ? $request->integer('holiday_country_id') : null;
        $user->save();

        return new UserHolidaySettingResource($user->load('holidayCountry'));
    }
}
