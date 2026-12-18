<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BotScaleInExecution extends Model
{
    public const STATUS_PREPARED = 'prepared';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_UNKNOWN = 'unknown';
    public const STATUS_FILLED = 'filled';
    public const STATUS_FAILED = 'failed';
    public const PROTECTION_OK = 'ok';
    public const PROTECTION_APPLICATION_ONLY = 'application_only';
    public const PROTECTION_DEGRADED = 'degraded';

    protected $fillable = [
        'bot_id',
        'bot_execution_target_id',
        'bot_position_id',
        'bot_webhook_event_id',
        'execution_key',
        'client_order_id',
        'source',
        'position_type',
        'status',
        'protection_status',
        'requested_margin',
        'requested_quantity',
        'contracts_before',
        'entry_price_before',
        'filled_quantity',
        'fill_price',
        'contracts_after',
        'entry_price_after',
        'exchange_order_id',
        'request_payload',
        'response_payload',
        'status_message',
        'reconcile_attempts',
        'submitted_at',
        'filled_at',
        'copy_dispatched_at',
    ];

    protected $casts = [
        'requested_margin' => 'decimal:8',
        'requested_quantity' => 'decimal:12',
        'contracts_before' => 'decimal:12',
        'entry_price_before' => 'decimal:8',
        'filled_quantity' => 'decimal:12',
        'fill_price' => 'decimal:8',
        'contracts_after' => 'decimal:12',
        'entry_price_after' => 'decimal:8',
        'request_payload' => 'array',
        'response_payload' => 'array',
        'submitted_at' => 'datetime',
        'filled_at' => 'datetime',
        'copy_dispatched_at' => 'datetime',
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
