<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Metadata for one AsuraTrack screenshot stored in Cloudflare R2. */
class ActivityScreenshot extends Model
{
    public const STATUSES = ['pending', 'uploaded', 'failed'];

    protected $fillable = [
        'client_uuid',
        'user_id',
        'time_log_id',
        'date',
        'captured_at',
        'screen_index',
        'storage_key',
        'mime_type',
        'file_size_bytes',
        'is_blurred',
        'activity_percent',
        'status',
    ];

    // `date` is kept as a plain Y-m-d string (the local shift-start work date).
    protected $casts = [
        'captured_at'      => 'datetime',
        'screen_index'     => 'integer',
        'file_size_bytes'  => 'integer',
        'is_blurred'       => 'boolean',
        'activity_percent' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function timeLog(): BelongsTo
    {
        return $this->belongsTo(TimeLog::class);
    }
}
