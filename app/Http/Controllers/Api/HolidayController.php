<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreHolidayRequest;
use App\Http\Requests\UpdateHolidayRequest;
use App\Http\Resources\HolidayResource;
use App\Models\Holiday;
use App\Notifications\HolidayAddedNotification;
use App\Services\HolidayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Notification;

class HolidayController extends Controller
{
    public function __construct(private HolidayService $holidayService) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Holiday::class);

        $year = $request->query('year', now()->year);

        $filters = $request->validate([
            'scope'   => 'nullable|in:local,international,all',
            'country' => 'nullable|string|max:3',
        ]);
        $scope   = $filters['scope'] ?? 'all';
        $country = $filters['country'] ?? null;

        $holidays = Holiday::with('country')
            ->whereYear('date', $year)
            ->when($scope === 'local', fn ($q) => $q->whereNull('holiday_country_id'))
            ->when($scope === 'international', fn ($q) => $q->whereNotNull('holiday_country_id'))
            ->when($country, fn ($q) => $q->whereHas('country', fn ($c) => $c->where('code', $country)))
            ->orderBy('date')
            ->orderBy('holiday_country_id')
            ->get();

        return HolidayResource::collection($holidays);
    }

    public function store(StoreHolidayRequest $request): HolidayResource
    {
        $this->authorize('create', Holiday::class);

        $holiday = Holiday::create($request->validated());
        $holiday->load('country');

        // Notify only the users whose calendar includes this holiday.
        Notification::send(
            $this->holidayService->usersObserving($holiday),
            new HolidayAddedNotification($holiday)
        );

        return new HolidayResource($holiday);
    }

    public function update(UpdateHolidayRequest $request, Holiday $holiday): HolidayResource
    {
        $this->authorize('update', $holiday);

        $holiday->update($request->validated());

        return new HolidayResource($holiday->load('country'));
    }

    public function destroy(Holiday $holiday): JsonResponse
    {
        $this->authorize('delete', $holiday);

        $holiday->delete();

        return response()->json(null, 204);
    }
}
