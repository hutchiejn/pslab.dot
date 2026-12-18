<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SymbolPrice extends Model
{
    protected $fillable = [
        'exchange',
        'symbol',
        'market_type',
        'mode',
        'current_price',
        'current_price_updated_at',
    ];

    protected $casts = [
        'current_price' => 'decimal:8',
        'current_price_updated_at' => 'datetime',
    ];
}
