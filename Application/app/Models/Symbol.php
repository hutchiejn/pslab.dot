<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Symbol extends Model
{
    protected $fillable = [
        'exchange_id',
        'name',
        'symbol',
        'quantity_decimal',
        'quantity_min',
        'price_decimal',
        'logo_url',
        'ranking',
        'is_enabled',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'trading_type' => 'string',
        'quantity_decimal' => 'integer',
        'price_decimal' => 'integer',
        'quantity_min' => 'decimal:8',
        'ranking' => 'integer',
    ];

    public function exchange(): BelongsTo
    {
        return $this->belongsTo(Exchange::class);
    }

    public function scopeRanked($query)
    {
        return $query
            ->orderByDesc('is_enabled')
            ->orderByRaw('CASE WHEN ranking IS NULL OR ranking <= 0 THEN 1 ELSE 0 END')
            ->orderBy('ranking')
            ->orderBy('name');
    }
}
