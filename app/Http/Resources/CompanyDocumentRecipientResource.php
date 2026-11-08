<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyDocumentRecipientResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->recipient_name,
            'status' => $this->signed_at ? 'signed' : 'pending',
            'signed_at' => $this->signed_at?->toIso8601String(),
            'signer_name' => $this->signer_name, 'evidence_hash' => $this->evidence_hash,
        ];
    }
}
