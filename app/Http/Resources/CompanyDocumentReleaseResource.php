<?php

namespace App\Http\Resources;

use App\Services\CompanyDocumentContentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyDocumentReleaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $version = $this->documentVersion;
        if (hash('sha256', json_encode($version->only(['title', 'category', 'header', 'content']), JSON_THROW_ON_ERROR)) !== $this->content_hash) {
            throw new \RuntimeException('Released document integrity check failed.');
        }
        $own = $this->recipients()->where('user_id', $request->user()->id)->first();

        return [
            'uuid' => $this->uuid, 'title' => $version->title, 'category' => $version->category,
            'header' => $version->header, 'version' => $version->version, 'status' => 'released',
            'released_at' => $this->released_at->toIso8601String(), 'content_hash' => $this->content_hash,
            'recipients_count' => $this->recipients_count,
            'signed_count' => $this->signed_count,
            'signing_status' => $own?->signed_at ? 'signed' : ($own ? 'pending' : 'not_a_recipient'),
            'can_track' => $request->user()->can('track', $this->resource),
            'html' => $this->when($request->routeIs('company-document-releases.show', 'company-document-releases.sign'),
                fn () => app(CompanyDocumentContentService::class)->render($version->content)),
            'consent_text' => $this->consent_text,
            'signature' => $this->when($own?->signed_at !== null && $own !== null
                && $request->routeIs('company-document-releases.show', 'company-document-releases.sign'), fn () => [
                    'image' => $own->signature_image, 'signer_name' => $own->signer_name,
                    'signed_at' => $own->signed_at->toIso8601String(), 'signature_hash' => $own->signature_hash,
                    'evidence_hash' => $own->evidence_hash, 'consent' => $own->accepted_consent,
                ]),
        ];
    }
}
