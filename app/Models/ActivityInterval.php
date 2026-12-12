<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One AsuraTrack 1-minute activity bucket (input counts only). */
class ActivityInterval extends Model
{
    protected $fillable = [
        'client_uuid',
        'user_id',
        'time_log_id',
        'date',
        'recorded_at',
        'keyboard_count',
        'mouse_count',
        'activity_percent',
        'active_app',
        'window_title',
        'is_idle',
    ];

    // `date` is kept as a plain Y-m-d string (the local shift-start work date).
    protected $casts = [
        'recorded_at'      => 'datetime',
        'keyboard_count'   => 'integer',
        'mouse_count'      => 'integer',
        'activity_percent' => 'integer',
        'is_idle'          => 'boolean',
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
