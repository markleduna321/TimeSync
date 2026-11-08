<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AssignCompanyDocumentRequest;
use App\Http\Requests\StoreCompanyDocumentRequest;
use App\Http\Requests\UpdateCompanyDocumentRequest;
use App\Http\Requests\WorkflowCompanyDocumentRequest;
use App\Http\Resources\CompanyDocumentAssigneeResource;
use App\Http\Resources\CompanyDocumentEventResource;
use App\Http\Resources\CompanyDocumentResource;
use App\Models\CompanyDocument;
use App\Models\User;
use App\Services\CompanyDocumentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CompanyDocumentController extends Controller
{
    public function __construct(private CompanyDocumentService $service) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', CompanyDocument::class);

        return $this->listing($request, false);
    }

    public function tasks(Request $request)
    {
        return $this->listing($request, true);
    }

    private function listing(Request $request, bool $tasks)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', Rule::in(CompanyDocument::STATUSES)],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = CompanyDocument::select([
            'id', 'uuid', 'title', 'category', 'header', 'status', 'version',
            'lock_version', 'creator_id', 'reviewer_id', 'approver_id', 'updated_at',
        ])->with(['creator', 'reviewer', 'approver'])->orderByDesc('updated_at')->orderByDesc('id');
        if ($tasks) {
            $query->where(function ($query) use ($request) {
                $query->where(fn ($q) => $q->where('reviewer_id', $request->user()->id)->where('status', 'in_review'));
                if ($request->user()->hasAnyRole(['manager', 'admin', 'super_admin'])) {
                    $query->orWhere(fn ($q) => $q->where('approver_id', $request->user()->id)->where('status', 'pending_approval'));
                }
            });
        }
        if (! empty($filters['search'])) {
            $query->where('title', 'like', '%'.$filters['search'].'%');
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return CompanyDocumentResource::collection($query->paginate(15)->withQueryString());
    }

    public function assignees(Request $request)
    {
        $this->authorize('create', CompanyDocument::class);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:200'],
            'approval_only' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = User::with('roles')->orderBy('first_name')->orderBy('last_name')->orderBy('id');
        if ($request->boolean('approval_only')) {
            $query->whereHas('roles', fn ($q) => $q->whereIn('slug', ['manager', 'admin', 'super_admin']));
        }
        if (! empty($filters['search'])) {
            $query->where(fn ($q) => $q->where('first_name', 'like', '%'.$filters['search'].'%')
                ->orWhere('last_name', 'like', '%'.$filters['search'].'%'));
        }

        return CompanyDocumentAssigneeResource::collection($query->paginate(20)->withQueryString());
    }

    public function show(CompanyDocument $companyDocument)
    {
        $this->authorize('view', $companyDocument);

        return new CompanyDocumentResource($companyDocument->load(['creator', 'reviewer', 'approver']));
    }

    public function events(CompanyDocument $companyDocument)
    {
        $this->authorize('view', $companyDocument);

        return CompanyDocumentEventResource::collection($companyDocument->events()->with('actor')->orderByDesc('id')->paginate(10));
    }

    public function store(StoreCompanyDocumentRequest $request)
    {
        return (new CompanyDocumentResource($this->service->create($request->user(), $request->validated())
            ->load(['creator', 'reviewer', 'approver'])))->response()->setStatusCode(201);
    }

    public function update(UpdateCompanyDocumentRequest $request, CompanyDocument $companyDocument)
    {
        return new CompanyDocumentResource($this->service->update($companyDocument, $request->user(), $request->validated())
            ->load(['creator', 'reviewer', 'approver']));
    }

    public function assign(AssignCompanyDocumentRequest $request, CompanyDocument $companyDocument)
    {
        return new CompanyDocumentResource($this->service->assign($companyDocument, $request->user(), $request->validated())
            ->load(['creator', 'reviewer', 'approver']));
    }

    public function workflow(WorkflowCompanyDocumentRequest $request, CompanyDocument $companyDocument)
    {
        return new CompanyDocumentResource($this->service->workflow($companyDocument, $request->user(), $request->validated())
            ->load(['creator', 'reviewer', 'approver']));
    }
}
