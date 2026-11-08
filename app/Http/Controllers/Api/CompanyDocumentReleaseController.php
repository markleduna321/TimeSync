<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReleaseCompanyDocumentRequest;
use App\Http\Requests\SignCompanyDocumentRequest;
use App\Http\Resources\CompanyDocumentRecipientResource;
use App\Http\Resources\CompanyDocumentReleaseResource;
use App\Models\CompanyDocument;
use App\Models\CompanyDocumentRelease;
use App\Services\CompanyDocumentReleaseService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CompanyDocumentReleaseController extends Controller
{
    private function counts(CompanyDocumentRelease $release): CompanyDocumentRelease
    {
        return $release->load('documentVersion')->loadCount([
            'recipients', 'recipients as signed_count' => fn ($q) => $q->whereNotNull('signed_at'),
        ]);
    }

    public function store(ReleaseCompanyDocumentRequest $request, CompanyDocument $companyDocument)
    {
        $release = app(CompanyDocumentReleaseService::class)->release($companyDocument, $request->user(), $request->validated());

        return (new CompanyDocumentReleaseResource($this->counts($release)))->response()->setStatusCode(201);
    }

    public function index(Request $request)
    {
        $filters = $request->validate(['page' => ['nullable', 'integer', 'min:1'], 'status' => ['nullable', Rule::in(['pending', 'signed'])]]);
        $query = CompanyDocumentRelease::with('documentVersion')->withCount([
            'recipients', 'recipients as signed_count' => fn ($q) => $q->whereNotNull('signed_at'),
        ])->whereHas('recipients', function ($q) use ($request, $filters) {
            $q->where('user_id', $request->user()->id);
            if (($filters['status'] ?? '') === 'pending') {
                $q->whereNull('signed_at');
            }
            if (($filters['status'] ?? '') === 'signed') {
                $q->whereNotNull('signed_at');
            }
        })->orderByDesc('id');

        return CompanyDocumentReleaseResource::collection($query->paginate(15));
    }

    public function releases(CompanyDocument $companyDocument)
    {
        $this->authorize('viewAny', CompanyDocument::class);

        return CompanyDocumentReleaseResource::collection($companyDocument->releases()->with('documentVersion')->withCount([
            'recipients', 'recipients as signed_count' => fn ($q) => $q->whereNotNull('signed_at'),
        ])->orderByDesc('id')->paginate(10));
    }

    public function show(CompanyDocumentRelease $companyDocumentRelease)
    {
        $this->authorize('view', $companyDocumentRelease);

        return (new CompanyDocumentReleaseResource($this->counts($companyDocumentRelease)))->response()
            ->header('Cache-Control', 'private, no-store');
    }

    public function recipients(Request $request, CompanyDocumentRelease $companyDocumentRelease)
    {
        $this->authorize('track', $companyDocumentRelease);
        $filters = $request->validate(['status' => ['nullable', Rule::in(['pending', 'signed'])], 'page' => ['nullable', 'integer', 'min:1']]);
        $query = $companyDocumentRelease->recipients()->orderBy('recipient_name')->orderBy('id');
        if (($filters['status'] ?? '') === 'pending') {
            $query->whereNull('signed_at');
        }
        if (($filters['status'] ?? '') === 'signed') {
            $query->whereNotNull('signed_at');
        }

        return CompanyDocumentRecipientResource::collection($query->paginate(15));
    }

    public function sign(SignCompanyDocumentRequest $request, CompanyDocumentRelease $companyDocumentRelease)
    {
        app(CompanyDocumentReleaseService::class)->sign(
            $companyDocumentRelease, $request->user(), $request->validated(),
            $request->ip(), substr($request->userAgent() ?? '', 0, 2000)
        );

        return (new CompanyDocumentReleaseResource($this->counts($companyDocumentRelease)))->response()
            ->header('Cache-Control', 'private, no-store');
    }
}
