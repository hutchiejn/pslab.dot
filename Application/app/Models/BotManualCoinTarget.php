<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Configuration-only manual coin/exchange allocation. This model has no
 * order-submission methods and cannot drive webhook or copier execution.
 */
class BotManualCoinTarget extends Model
{
    protected $fillable = [
        'bot_id', 'exchange_api_key_id', 'symbol', 'margin_amount', 'leverage', 'enabled',
    ];

    protected $casts = [
        'margin_amount' => 'decimal:8',
        'leverage' => 'integer',
        'enabled' => 'boolean',
    ];

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function exchangeApiKey(): BelongsTo
    {
        return $this->belongsTo(ExchangeApiKey::class);
    }
}
