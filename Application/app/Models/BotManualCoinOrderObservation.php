<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Sanitized, immutable signed-GET observation. NEVER evidence sufficient to book a fill. */
final class BotManualCoinOrderObservation extends Model
{
    public const UNRESOLVED = 'unresolved_requires_review';
    public const IDENTITY_OBSERVED = 'order_identity_unaccounted';

    protected $fillable = [
        'manual_coin_dispatch_fence_id', 'manual_coin_execution_attempt_id',
        'bot_id', 'exchange_api_key_id', 'exchange_driver', 'symbol',
        'client_order_id', 'identity_digest', 'observation_digest', 'classification', 'source',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Order observation records cannot be updated.');
        });
        static::deleting(static function (): never {
            throw new LogicException('Order observation records cannot be deleted.');
        });
    }

    public function fence(): BelongsTo
    {
        return $this->belongsTo(BotManualCoinDispatchFence::class, 'manual_coin_dispatch_fence_id');
    }
}
