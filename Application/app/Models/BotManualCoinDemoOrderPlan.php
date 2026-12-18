<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Immutable, untrusted OFFLINE market worksheet. Never submit this row. */
final class BotManualCoinDemoOrderPlan extends Model
{
    public const STATUS_OFFLINE = 'offline_plan_unsubmitted';

    protected $fillable = [
        'manual_coin_execution_attempt_id', 'bot_id', 'exchange_api_key_id',
        'symbol', 'client_order_id', 'order_side', 'reduce_only',
        'base_quantity', 'reference_price', 'evidence_digest', 'source', 'status',
    ];

    protected $casts = [
        'reduce_only' => 'boolean',
        'base_quantity' => 'decimal:8',
        'reference_price' => 'decimal:8',
    ];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(BotManualCoinExecutionAttempt::class, 'manual_coin_execution_attempt_id');
    }
}
