<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreHolidayCountryRequest;
use App\Http\Requests\UpdateHolidayCountryRequest;
use App\Http\Resources\HolidayCountryResource;
use App\Models\HolidayCountry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class HolidayCountryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', HolidayCountry::class);

        $countries = HolidayCountry::withCount(['holidays', 'users'])
            ->orderBy('name')
            ->get();

        return HolidayCountryResource::collection($countries);
    }

    public function store(StoreHolidayCountryRequest $request): HolidayCountryResource
    {
        $this->authorize('create', HolidayCountry::class);

        $country = HolidayCountry::create($request->validated());

        return new HolidayCountryResource($country->loadCount(['holidays', 'users']));
    }

    public function update(UpdateHolidayCountryRequest $request, HolidayCountry $holidayCountry): HolidayCountryResource
    {
        $this->authorize('update', $holidayCountry);

        $holidayCountry->update($request->validated());

        return new HolidayCountryResource($holidayCountry->loadCount(['holidays', 'users']));
    }

    public function destroy(HolidayCountry $holidayCountry): JsonResponse
    {
        $this->authorize('delete', $holidayCountry);

        $holidayCountry->loadCount(['holidays', 'users']);

        if ($holidayCountry->holidays_count > 0 || $holidayCountry->users_count > 0) {
            throw ValidationException::withMessages([
                'country' => "{$holidayCountry->name} is still used by {$holidayCountry->holidays_count} holiday(s) "
                    ."and {$holidayCountry->users_count} user(s). Remove or reassign them first.",
            ]);
        }

        $holidayCountry->delete();

        return response()->json(null, 204);
    }
}
