<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SeatPlan extends Model
{
    /** User limit that applies while the seat plan is switched off. */
    public const BASE_SEATS = 10;

    public const DEFAULTS = [
        'is_enabled' => true,
        'seats' => 10,
        'price_per_seat' => 50,
        'min_seats' => 10,
    ];

    protected $fillable = ['is_enabled', 'seats', 'price_per_seat', 'min_seats', 'updated_by'];

    protected $casts = [
        'is_enabled' => 'boolean',
        'seats' => 'integer',
        'min_seats' => 'integer',
        'price_per_seat' => 'decimal:2',
    ];

    /** The user limit in force: the purchased seats, or the fixed base when the plan is off. */
    public function limit(): int
    {
        return $this->is_enabled ? $this->seats : self::BASE_SEATS;
    }

    public function limitTitle(): string
    {
        return $this->is_enabled ? 'User limit reached' : 'Server full';
    }

    public function limitMessage(): string
    {
        return $this->is_enabled
            ? "Your current plan only allows up to {$this->seats} users."
            : 'Upgrade your server to add more users.';
    }

    /** Single-sentence form used where there is no separate title (validation errors). */
    public function limitError(): string
    {
        return $this->is_enabled
            ? $this->limitMessage()
            : $this->limitTitle().'. '.$this->limitMessage();
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
