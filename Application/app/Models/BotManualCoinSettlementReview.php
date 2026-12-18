<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Append-only, UNVERIFIED fill math review. Never an authoritative trade or accounting entry. */
final class BotManualCoinSettlementReview extends Model
{
    public const STATUS_UNVERIFIED = 'unverified_review_only';

    protected $fillable = [
        'manual_coin_dispatch_fence_id', 'manual_coin_execution_attempt_id',
        'bot_id', 'exchange_api_key_id', 'exchange_driver', 'symbol', 'client_order_id',
        'fence_identity_digest', 'fill_set_digest', 'trade_count',
        'filled_quantity_base', 'average_price_usdt', 'trade_fees_usdt',
        'allocated_entry_fee_usdt', 'funding_usdt', 'projected_position_quantity_base',
        'projected_entry_usdt', 'projected_gross_pnl_usdt', 'projected_net_pnl_usdt',
        'status', 'source',
    ];

    /**
     * Normalize DECIMAL(24, 8) hydration to eight-place strings on MySQL and
     * SQLite test databases alike. Never expose financial values as PHP floats.
     * This does not authenticate the underlying operator-supplied evidence.
     */
    protected $casts = [
        'trade_count' => 'integer',
        'filled_quantity_base' => 'decimal:8',
        'average_price_usdt' => 'decimal:8',
        'trade_fees_usdt' => 'decimal:8',
        'allocated_entry_fee_usdt' => 'decimal:8',
        'funding_usdt' => 'decimal:8',
        'projected_position_quantity_base' => 'decimal:8',
        'projected_entry_usdt' => 'decimal:8',
        'projected_gross_pnl_usdt' => 'decimal:8',
        'projected_net_pnl_usdt' => 'decimal:8',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Unverified settlement reviews are immutable.');
        });
        static::deleting(static function (): never {
            throw new LogicException('Settlement evidence must never be silently deleted.');
        });
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(BotManualCoinExecutionAttempt::class, 'manual_coin_execution_attempt_id');
    }

    public function fence(): BelongsTo
    {
        return $this->belongsTo(BotManualCoinDispatchFence::class, 'manual_coin_dispatch_fence_id');
    }
}
