<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CompanyDocument extends Model
{
    public const STATUSES = ['draft', 'in_review', 'reviewed', 'pending_approval', 'approved', 'released'];

    protected $attributes = ['status' => 'draft', 'version' => 1, 'lock_version' => 1];

    protected $fillable = [
        'uuid', 'title', 'category', 'header', 'content', 'status', 'version',
        'lock_version', 'creator_id', 'reviewer_id', 'approver_id',
    ];

    protected function casts(): array
    {
        return ['content' => 'array', 'version' => 'integer', 'lock_version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (CompanyDocument $document) {
            $document->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(CompanyDocumentVersion::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(CompanyDocumentEvent::class);
    }

    public function releases(): HasMany
    {
        return $this->hasMany(CompanyDocumentRelease::class);
    }
}
