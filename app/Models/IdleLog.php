<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One AsuraTrack idle block. Shown on Idle Reports; never deducted from payroll. */
class IdleLog extends Model
{
    public const RESOLUTIONS = ['resumed', 'switched_to_break', 'auto_paused'];

    protected $fillable = [
        'client_uuid',
        'user_id',
        'time_log_id',
        'date',
        'started_at',
        'ended_at',
        'duration_minutes',
        'resolution',
        'note',
    ];

    // `date` is kept as a plain Y-m-d string (the local shift-start work date).
    protected $casts = [
        'started_at'       => 'datetime',
        'ended_at'         => 'datetime',
        'duration_minutes' => 'integer',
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
