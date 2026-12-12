<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IdleReportRequest;
use App\Http\Resources\IdleReportRowResource;
use App\Models\IdleLog;
use App\Services\IdleReportService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class IdleReportController extends Controller
{
    public function __construct(private IdleReportService $service) {}

    /**
     * GET /api/idle-reports — paginated employee-day rows; KPIs for the whole filtered set in meta.kpis.
     */
    public function index(IdleReportRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', IdleLog::class);

        $page   = (int) $request->validated('page', 1);
        $report = $this->service->report($request->user(), $request->validated(), $page);

        $paginator = $report['paginator']
            ->withPath($request->url())
            ->appends($request->except('page'));

        return IdleReportRowResource::collection($paginator)
            ->additional(['meta' => ['kpis' => $report['kpis']]]);
    }

    /**
     * GET /api/idle-reports/export — every filtered row with its blocks (the client builds the .xlsx).
     */
    public function export(IdleReportRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', IdleLog::class);

        return IdleReportRowResource::collection(
            $this->service->export($request->user(), $request->validated())
        );
    }
}
