<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyDocumentEvent extends Model
{
    protected $fillable = [
        'company_document_id', 'actor_id', 'action', 'from_status', 'to_status',
        'version', 'comment', 'details',
    ];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
