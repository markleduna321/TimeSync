<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyDocumentRecipient extends Model
{
    protected $fillable = [
        'company_document_release_id', 'user_id', 'recipient_name', 'signed_at',
        'user_signature_id', 'signature_hash', 'signature_image', 'accepted_consent',
        'signer_name', 'ip_address', 'user_agent', 'evidence_hash',
    ];

    protected $hidden = ['signature_image', 'ip_address', 'user_agent'];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime', 'signature_image' => 'encrypted'];
    }

    public function release(): BelongsTo
    {
        return $this->belongsTo(CompanyDocumentRelease::class, 'company_document_release_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
