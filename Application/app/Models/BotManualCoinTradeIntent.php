<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Recorded intention ONLY. Never turn a prepared row into an exchange request
 * without a separately reviewed and reconciled executor implementation.
 */
final class BotManualCoinTradeIntent extends Model
{
    public const STATUS_PREPARED = 'prepared';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_UNKNOWN = 'unknown';
    public const STATUS_EXCHANGE_FULFILLED = 'exchange_fulfilled';
    public const STATUS_COMPLETED = 'completed';
    public const UNRESOLVED_STATUSES = [
        self::STATUS_PREPARED,
        self::STATUS_SUBMITTED,
        self::STATUS_UNKNOWN,
        self::STATUS_EXCHANGE_FULFILLED,
    ];

    protected $fillable = [
        'bot_id', 'manual_coin_target_id', 'exchange_api_key_id', 'symbol',
        'bot_position_id', 'action', 'position_type', 'margin_amount',
        'leverage', 'idempotency_key', 'status', 'cancelled_at',
    ];

    protected $casts = [
        'margin_amount' => 'decimal:8',
        'leverage' => 'integer',
        'cancelled_at' => 'datetime',
    ];

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(BotManualCoinTarget::class, 'manual_coin_target_id');
    }

    public function executionAttempts(): HasMany
    {
        return $this->hasMany(BotManualCoinExecutionAttempt::class, 'manual_coin_trade_intent_id');
    }

    public function reversalLegs(): HasMany
    {
        return $this->hasMany(BotManualCoinReversalLeg::class, 'manual_coin_trade_intent_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(BotPosition::class, 'bot_position_id');
    }
}
