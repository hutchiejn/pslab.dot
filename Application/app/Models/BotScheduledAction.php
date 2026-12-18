<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BotScheduledAction extends Model
{
    public const ACTION_OPEN = 'open';
    public const ACTION_CLOSE = 'close';

    public const TRIGGER_PRICE_INCREASE_PERCENTAGE = 'price_increase_percentage';
    public const TRIGGER_PRICE_DECREASE_PERCENTAGE = 'price_decrease_percentage';
    public const TRIGGER_DATETIME = 'datetime';
    public const TRIGGER_TARGET_PRICE = 'target_price';

    public const PRICE_CONDITION_GTE = 'gte';
    public const PRICE_CONDITION_LTE = 'lte';

    public const STATUS_PENDING = 'pending';
    public const STATUS_EXECUTING = 'executing';
    public const STATUS_EXECUTED = 'executed';
    public const STATUS_SKIPPED = 'skipped';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';

    public const PRICE_TRIGGER_TYPES = [
        self::TRIGGER_PRICE_INCREASE_PERCENTAGE,
        self::TRIGGER_PRICE_DECREASE_PERCENTAGE,
        self::TRIGGER_TARGET_PRICE,
    ];

    protected $fillable = [
        'bot_id',
        'bot_position_id',
        'target_scope',
        'target_ids',
        'target_position_bindings',
        'action',
        'position_type',
        'trigger_type',
        'reference_price',
        'percentage',
        'target_price',
        'price_condition',
        'scheduled_at',
        'user_timezone',
        'sl_tp_config',
        'status',
        'attempt_count',
        'triggered_at',
        'queued_at',
        'last_attempt_at',
        'executed_at',
        'cancelled_at',
        'failure_message',
        'execution_result',
    ];

    protected $casts = [
        'target_ids' => 'array',
        'target_position_bindings' => 'array',
        'reference_price' => 'decimal:8',
        'percentage' => 'decimal:4',
        'target_price' => 'decimal:8',
        'scheduled_at' => 'datetime',
        'sl_tp_config' => 'array',
        'attempt_count' => 'integer',
        'triggered_at' => 'datetime',
        'queued_at' => 'datetime',
        'last_attempt_at' => 'datetime',
        'executed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'execution_result' => 'array',
    ];

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function botPosition(): BelongsTo
    {
        return $this->belongsTo(BotPosition::class);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function isPriceTrigger(): bool
    {
        return in_array($this->trigger_type, self::PRICE_TRIGGER_TYPES, true);
    }
}
