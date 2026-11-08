<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserSignature extends Model
{
    protected $fillable = [
        'uuid', 'user_id', 'version', 'file_path', 'mime_type', 'file_size',
        'width', 'height', 'content_hash', 'retired_at',
    ];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return ['retired_at' => 'datetime', 'version' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
