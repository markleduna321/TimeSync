<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompanyDocumentRelease extends Model
{
    protected $fillable = [
        'uuid', 'company_document_id', 'company_document_version_id', 'released_by',
        'content_hash', 'consent_text', 'released_at',
    ];

    protected function casts(): array
    {
        return ['released_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(CompanyDocument::class, 'company_document_id');
    }

    public function documentVersion(): BelongsTo
    {
        return $this->belongsTo(CompanyDocumentVersion::class, 'company_document_version_id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CompanyDocumentRecipient::class);
    }
}
