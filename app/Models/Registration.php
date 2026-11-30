<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A signup made while the registration fee was ON. Fee and bonus are frozen at signup.
// The bonus is NOT a Buy Time purchase: it never touches consumable_purchases or spins.
class Registration extends Model
{
    protected $fillable = [
        'user_id',
        'username',
        'fee_amount',
        'bonus_coins',
        'bonus_minutes',
        'status',
        'fee_waived',
        'approved_by',
        'approved_at',
        'notes',
    ];

    protected $casts = [
        'fee_amount'    => 'decimal:2',
        'bonus_coins'   => 'integer',
        'bonus_minutes' => 'integer',
        'fee_waived'    => 'boolean',
        'approved_at'   => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Save the fee and bonus as they are right now, for a new signup. */
    public static function freezeFor(User $user, RegistrationSetting $settings): self
    {
        return static::create([
            'user_id'       => $user->id,
            'username'      => $user->name,
            'fee_amount'    => $settings->fee_amount,
            'bonus_coins'   => $settings->bonus_coins,
            'bonus_minutes' => $settings->bonus_minutes,
            'status'        => 'pending',
        ]);
    }

    /** "₱500" or "₱450.50" */
    public function feeText(): string
    {
        $fee = (float) $this->fee_amount;

        return '₱' . number_format($fee, fmod($fee, 1.0) == 0.0 ? 0 : 2);
    }

    /** "300 Coins and 3 hours", "300 Coins", "2.5 hours" or "" */
    public function bonusText(): string
    {
        $hours = round($this->bonus_minutes / 60, 2);
        $parts = [];
        if ($this->bonus_coins > 0) {
            $parts[] = number_format($this->bonus_coins) . ($this->bonus_coins === 1 ? ' Coin' : ' Coins');
        }
        if ($hours > 0) {
            $parts[] = $hours . ($hours == 1 ? ' hour' : ' hours');
        }

        return implode(' and ', $parts);
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /** Fee really paid, so it counts as revenue and the bonus was given. */
    public function scopePaid($query)
    {
        return $query->where('status', 'approved')->where('fee_waived', false);
    }
}
