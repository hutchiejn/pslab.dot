<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An immutable local fence, not proof of submission, fill or permission to retry. */
final class BotManualCoinDispatchFence extends Model
{
    public const STATUS_PREPARED = 'prepared_no_send';
    public const STATUS_SEND_UNCERTAIN = 'send_uncertain';
    public const STATUS_REVIEW = 'reconciliation_required';
    public const STATUS_FILL_EVIDENCE = 'fill_evidence_unaccounted';

    protected $fillable = [
        'manual_coin_execution_attempt_id', 'bot_id', 'exchange_api_key_id',
        'exchange_driver', 'symbol', 'client_order_id', 'identity_digest', 'status',
    ];

    public function orderObservations(): HasMany
    {
        return $this->hasMany(BotManualCoinOrderObservation::class, 'manual_coin_dispatch_fence_id');
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(BotManualCoinExecutionAttempt::class, 'manual_coin_execution_attempt_id');
    }
}
