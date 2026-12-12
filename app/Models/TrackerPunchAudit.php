<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Clock-skew audit for one AsuraTrack desktop punch. */
class TrackerPunchAudit extends Model
{
    protected $fillable = [
        'time_log_punch_id',
        'user_id',
        'is_realtime',
        'client_timestamp',
        'received_at',
        'skew_seconds',
        'flagged',
    ];

    protected $casts = [
        'is_realtime'      => 'boolean',
        'client_timestamp' => 'datetime',
        'received_at'      => 'datetime',
        'skew_seconds'     => 'integer',
        'flagged'          => 'boolean',
    ];

    public function punch(): BelongsTo
    {
        return $this->belongsTo(TimeLogPunch::class, 'time_log_punch_id');
    }
}
