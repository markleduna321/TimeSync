<?php

namespace App\Http\Resources\Tracker;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Presign / confirm response. Never exposes the storage key. */
class TrackerScreenshotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $shot   = $this['screenshot'];
        $upload = $this['upload'] ?? null;

        return [
            'screenshot_id' => $shot->id,
            'client_uuid'   => $shot->client_uuid,
            'status'        => $shot->status,
            'upload_url'    => $upload['url'] ?? null,
            'upload_headers' => $upload ? ['Content-Type' => $shot->mime_type] : null,
            'expires_at'    => isset($upload['expires_at']) ? $upload['expires_at']->toISOString() : null,
        ];
    }
}
