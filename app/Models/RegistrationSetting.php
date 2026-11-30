<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RegistrationSetting extends Model
{
    protected $fillable = ['fee_enabled', 'fee_amount', 'bonus_coins', 'bonus_minutes'];

    protected $casts = [
        'fee_enabled'   => 'boolean',
        'fee_amount'    => 'decimal:2',
        'bonus_coins'   => 'integer',
        'bonus_minutes' => 'integer',
    ];

    /** The one and only settings row (a missing row means the fee is OFF). */
    public static function current(): self
    {
        return static::query()->first() ?? static::create([
            'fee_enabled'   => false,
            'fee_amount'    => 500,
            'bonus_coins'   => 300,
            'bonus_minutes' => 180,
        ]);
    }
}
