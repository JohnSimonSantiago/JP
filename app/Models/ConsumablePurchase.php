<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConsumablePurchase extends Model
{
    protected $fillable = [
        'user_id',
        'amount',
        'minutes_added',
        'spins_awarded',
        'payment_method',
        'purchased_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'spins_awarded' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function purchasedBy()
    {
        return $this->belongsTo(User::class, 'purchased_by');
    }
}