<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A database reservation for a possible future order, NOT an order submission.
 * No worker is registered to consume these records.
 */
final class BotManualCoinExecutionAttempt extends Model
{
    public const STATUS_RESERVED = 'reserved_unsubmitted';

    protected $fillable = [
        'manual_coin_trade_intent_id', 'bot_id', 'manual_coin_target_id',
        'exchange_api_key_id', 'exchange_driver', 'bot_position_id', 'symbol', 'action', 'leg',
        'position_type', 'order_side', 'reduce_only', 'client_order_id', 'status',
    ];

    protected $casts = ['reduce_only' => 'boolean'];

    public function orderObservations(): HasMany
    {
        return $this->hasMany(BotManualCoinOrderObservation::class, 'manual_coin_execution_attempt_id');
    }

    public function dispatchFence(): HasOne
    {
        return $this->hasOne(BotManualCoinDispatchFence::class, 'manual_coin_execution_attempt_id');
    }

    public function intent(): BelongsTo
    {
        return $this->belongsTo(BotManualCoinTradeIntent::class, 'manual_coin_trade_intent_id');
    }
}
