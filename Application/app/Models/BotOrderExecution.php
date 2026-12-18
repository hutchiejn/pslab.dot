<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BotOrderExecution extends Model
{
    public const STATUS_PREPARED = 'prepared';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_EXCHANGE_FULFILLED = 'exchange_fulfilled';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_UNKNOWN = 'unknown';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'bot_id',
        'bot_execution_target_id',
        'bot_position_id',
        'bot_webhook_event_id',
        'execution_key',
        'entry_batch_key',
        'client_order_id',
        'source',
        'position_type',
        'side',
        'status',
        'requested_quantity',
        'exchange_order_id',
        'request_payload',
        'response_payload',
        'status_message',
        'reconcile_attempts',
        'submitted_at',
        'exchange_fulfilled_at',
        'completed_at',
        'copy_dispatched_at',
        'protection_processed_at',
    ];

    protected $casts = [
        'requested_quantity' => 'decimal:12',
        'request_payload' => 'array',
        'response_payload' => 'array',
        'submitted_at' => 'datetime',
        'exchange_fulfilled_at' => 'datetime',
        'completed_at' => 'datetime',
        'copy_dispatched_at' => 'datetime',
        'protection_processed_at' => 'datetime',
    ];

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function executionTarget(): BelongsTo
    {
        return $this->belongsTo(BotExecutionTarget::class, 'bot_execution_target_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(BotPosition::class, 'bot_position_id');
    }

    public function webhookEvent(): BelongsTo
    {
        return $this->belongsTo(BotWebhookEvent::class, 'bot_webhook_event_id');
    }
}
