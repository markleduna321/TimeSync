<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyDocumentEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'action' => $this->action, 'from_status' => $this->from_status,
            'to_status' => $this->to_status, 'version' => $this->version,
            'comment' => $this->comment, 'details' => $this->details,
            'actor' => $this->actor->name, 'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
