<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BotPosition extends Model
{
    public const CLOSE_TIMESTAMP_SQL = 'COALESCE(bot_positions.close_synced_at, bot_positions.close_requested_at, bot_positions.updated_at, bot_positions.created_at)';
    public const CLOSE_SOURCE_BOT_SIGNAL = 'bot_signal';
    public const CLOSE_SOURCE_MANUAL_UI = 'manual_ui';
    public const CLOSE_SOURCE_SCHEDULED_ACTION = 'scheduled_action';
    public const CLOSE_SOURCE_COPY_TRADING = 'copy_trading';
    public const CLOSE_SOURCE_EXCHANGE_AUTO_CLOSED = 'exchange_auto_closed';
    public const CLOSE_SOURCE_EXCHANGE_LIQUIDATED = 'exchange_liquidated';
    public const CLOSE_STATUS_PENDING_SYNC = 'pending_sync';
    public const CLOSE_STATUS_SYNCED = 'synced';
    public const CLOSE_STATUS_SYNC_FAILED = 'sync_failed';

    protected $fillable = [
        'bot_id',
        'bot_execution_target_id',
        'side',
        'type',
        'price_entry',
        'price_exit',
        'contracts',
        'pnl',
        'gross_pnl',
        'closed_pnl',
        'opening_data',
        'sl_tp_config',
        'closing_data',
        'is_manual_close',
        'close_source',
        'close_status',
        'close_client_order_id',
        'close_exchange_order_id',
        'close_requested_at',
        'close_synced_at',
        'close_sync_error',
        'close_fee_amount',
        'close_fee_asset',
    ];

    protected $casts = [
        'price_entry' => 'decimal:8',
        'price_exit' => 'decimal:8',
        'contracts' => 'decimal:8',
        'pnl' => 'decimal:8',
        'gross_pnl' => 'decimal:8',
        'closed_pnl' => 'decimal:8',
        'opening_data' => 'array',
        'sl_tp_config' => 'array',
        'closing_data' => 'array',
        'is_manual_close' => 'boolean',
        'close_requested_at' => 'datetime',
        'close_synced_at' => 'datetime',
        'close_fee_amount' => 'decimal:8',
    ];

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function executionTarget(): BelongsTo
    {
        return $this->belongsTo(BotExecutionTarget::class, 'bot_execution_target_id');
    }

    public function executionExchangeApiKey(): BelongsTo
    {
        return $this->belongsTo(ExchangeApiKey::class, 'execution_exchange_api_key_id');
    }

    public function recordedExecutionSymbol(): ?string
    {
        $symbol = strtoupper(trim((string) ($this->execution_symbol
            ?? data_get($this->opening_data, 'pslab_order_sizing.symbol'))));

        return $symbol !== '' ? $symbol : null;
    }

    public function isManualCoinPosition(): bool
    {
        return $this->manual_coin_target_id !== null
            || data_get($this->opening_data, 'source') === 'authenticated_manual_coin_demo';
    }

    public function marketContext(Bot $bot): ?Bot
    {
        if ((int) $this->bot_id !== (int) $bot->id) {
            return null;
        }

        $target = $this->executionTarget;
        $accountId = $this->execution_exchange_api_key_id;
        $symbol = $this->recordedExecutionSymbol() ?? strtoupper(trim((string) $bot->symbol));

        if ($symbol === '' || ($this->isManualCoinPosition() && (!$accountId || !$this->execution_symbol))
            || ($this->bot_execution_target_id !== null && (
                !$target || (int) $target->bot_id !== (int) $bot->id
                || ($accountId && (int) $accountId !== (int) $target->exchange_api_key_id)
            ))) {
            return null;
        }

        $account = $target
            ? $target->exchangeApiKey
            : ($accountId ? $this->executionExchangeApiKey : ($bot->executionTargets->isEmpty() ? $bot->exchangeApiKey : null));

        if (!$account || (int) $account->user_id !== (int) $bot->user_id) {
            return null;
        }

        $context = clone $bot;
        $context->setRelation('exchangeApiKey', $account);
        $context->symbol = $symbol;

        return $context;
    }

    public function pnls(): HasMany
    {
        return $this->hasMany(BotPositionPnl::class);
    }

    public function latestPnl(): HasOne
    {
        return $this->hasOne(BotPositionPnl::class)->latestOfMany();
    }

    public function scaleInExecutions(): HasMany
    {
        return $this->hasMany(BotScaleInExecution::class, 'bot_position_id');
    }

    public function isAwaitingExchangeCloseSync(): bool
    {
        return (string) $this->close_status === self::CLOSE_STATUS_PENDING_SYNC;
    }
}
