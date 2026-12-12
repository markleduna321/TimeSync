<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A paid add-on (biometric terminals, AsuraTrack desktop app) with its own seats and pricing. */
class AddonPlan extends Model
{
    public const BIOMETRIC  = 'biometric';
    public const ASURATRACK = 'asuratrack';

    /** Clock-in method column that occupies a seat of each add-on. */
    public const FIELDS = [
        self::BIOMETRIC  => 'allow_biometric',
        self::ASURATRACK => 'allow_desktop',
    ];

    public const NAMES = [
        self::BIOMETRIC  => 'Biometric',
        self::ASURATRACK => 'AsuraTrack',
    ];

    public const DEFAULTS = [
        self::BIOMETRIC  => ['is_enabled' => true,  'seats' => 10, 'price_per_seat' => 59, 'min_seats' => 10],
        self::ASURATRACK => ['is_enabled' => false, 'seats' => 10, 'price_per_seat' => 59, 'min_seats' => 10],
    ];

    protected $fillable = ['code', 'is_enabled', 'seats', 'price_per_seat', 'min_seats', 'updated_by'];

    protected $casts = [
        'is_enabled'     => 'boolean',
        'seats'          => 'integer',
        'min_seats'      => 'integer',
        'price_per_seat' => 'decimal:2',
    ];

    public function name(): string
    {
        return self::NAMES[$this->code] ?? $this->code;
    }

    public function field(): string
    {
        return self::FIELDS[$this->code];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
