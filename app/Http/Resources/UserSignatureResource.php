<?php

namespace App\Http\Resources;

use App\Services\UserSignatureService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserSignatureResource extends JsonResource
{
    public function toResponse($request)
    {
        if ($this->resource === null) {
            return response()->json(['data' => null])->header('Cache-Control', 'private, no-store');
        }

        return parent::toResponse($request);
    }

    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid, 'version' => $this->version,
            'mime_type' => $this->mime_type, 'width' => $this->width, 'height' => $this->height,
            'content_hash' => $this->content_hash, 'created_at' => $this->created_at->toIso8601String(),
            'preview_data_url' => app(UserSignatureService::class)->preview($this->resource),
        ];
    }
}
