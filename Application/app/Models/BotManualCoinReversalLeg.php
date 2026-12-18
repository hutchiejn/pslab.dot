<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Durable two-leg REVERSAL plan, not an exchange order or trade execution. */
final class BotManualCoinReversalLeg extends Model
{
    public const CLOSE = 'close';
    public const OPEN = 'open';
    public const PREPARED = 'prepared';
    public const AWAITING_VERIFIED_FLAT = 'awaiting_verified_flat';
    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'manual_coin_trade_intent_id', 'leg', 'client_order_id',
        'position_type', 'order_side', 'reduce_only', 'status',
    ];

    protected $casts = ['reduce_only' => 'boolean'];

    public function intent(): BelongsTo
    {
        return $this->belongsTo(BotManualCoinTradeIntent::class, 'manual_coin_trade_intent_id');
    }
}
