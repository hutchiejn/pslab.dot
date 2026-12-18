<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BotExecutionTarget extends Model
{
    protected $fillable = [
        'bot_id',
        'exchange_api_key_id',
        'investment_type',
        'compounding_percentage',
        'order_size',
        'leverage',
        'enabled',
        'position_sync_state',
        'inherited_position_type',
        'bot_opened',
        'bot_closed',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'compounding_percentage' => 'decimal:2',
        'order_size' => 'decimal:8',
        'leverage' => 'integer',
        'bot_opened' => 'datetime',
        'bot_closed' => 'datetime',
    ];

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function exchangeApiKey(): BelongsTo
    {
        return $this->belongsTo(ExchangeApiKey::class);
    }

    public function positions(): HasMany
    {
        return $this->hasMany(BotPosition::class);
    }

    public function activePosition(): HasOne
    {
        return $this->hasOne(BotPosition::class)
            ->whereNull('price_exit')
            ->whereNull('close_source')
            ->latestOfMany();
    }
}
