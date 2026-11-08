<?php

namespace App\Http\Resources;

use App\Services\CompanyDocumentContentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $hasContent = array_key_exists('content', $this->resource->getAttributes());

        return [
            'uuid' => $this->uuid, 'title' => $this->title, 'category' => $this->category,
            'header' => $this->header, 'status' => $this->status, 'version' => $this->version,
            'lock_version' => $this->lock_version, 'updated_at' => $this->updated_at?->toIso8601String(),
            'creator' => $this->whenLoaded('creator', fn () => ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'reviewer' => $this->whenLoaded('reviewer', fn () => $this->reviewer ? ['id' => $this->reviewer->id, 'name' => $this->reviewer->name] : null),
            'approver' => $this->whenLoaded('approver', fn () => $this->approver ? ['id' => $this->approver->id, 'name' => $this->approver->name] : null),
            'content' => $this->when($hasContent, fn () => $this->content),
            'html' => $this->when($hasContent, fn () => app(CompanyDocumentContentService::class)->render($this->content)),
            'permissions' => [
                'manage' => $request->user()->can('update', $this->resource),
                'review' => $request->user()->can('review', $this->resource),
                'approve' => $request->user()->can('approve', $this->resource),
            ],
        ];
    }
}
