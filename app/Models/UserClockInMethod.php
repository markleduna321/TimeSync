<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserClockInMethod extends Model
{
    /** Applied when a user has no row. Biometric and Desktop App are paid add-ons, so both start unticked. */
    public const DEFAULTS = [
        'allow_web'       => true,
        'allow_biometric' => false,
        'allow_desktop'   => false,
    ];

    protected $fillable = ['user_id', 'allow_web', 'allow_biometric', 'allow_desktop'];

    protected $casts = [
        'allow_web'       => 'boolean',
        'allow_biometric' => 'boolean',
        'allow_desktop'   => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
