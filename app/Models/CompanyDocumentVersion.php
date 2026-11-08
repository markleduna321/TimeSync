<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyDocumentVersion extends Model
{
    protected $fillable = [
        'company_document_id', 'version', 'title', 'category', 'header',
        'content', 'content_hash', 'author_id',
    ];

    protected function casts(): array
    {
        return ['content' => 'array', 'version' => 'integer'];
    }
}
