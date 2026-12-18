<?php

namespace App\Models;

use App\Events\BotActivityCreated;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BotHistory extends Model
{
    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_TRADINGVIEW = 'tradingview';
    public const SOURCE_SCHEDULED_ACTION = 'scheduled_action';
    public const SOURCE_COPY_TRADING = 'copy_trading';
    public const SOURCE_PINESCRIPTLAB = 'pinescriptlab';

    private const SOURCE_LABELS = [
        self::SOURCE_MANUAL => 'Manual',
        self::SOURCE_TRADINGVIEW => 'TradingView',
        self::SOURCE_SCHEDULED_ACTION => 'Scheduled Action',
        self::SOURCE_COPY_TRADING => 'Copy Trading',
        self::SOURCE_PINESCRIPTLAB => 'PineScriptLab',
    ];

    protected $dispatchesEvents = [
        'created' => BotActivityCreated::class,
    ];

    protected $fillable = [
        'bot_id',
        'bot_execution_target_id',
        'bot_position_id',
        'bot_webhook_event_id',
        'type',
        'name',
        'description',
        'configuration_snapshot',
        'pnl',
        'amount',
        'margin_after',
    ];

    protected $casts = [
        'configuration_snapshot' => 'array',
        'pnl' => 'decimal:8',
        'amount' => 'decimal:8',
        'margin_after' => 'decimal:8',
    ];

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(BotPosition::class, 'bot_position_id');
    }

    public function webhookEvent(): BelongsTo
    {
        return $this->belongsTo(BotWebhookEvent::class, 'bot_webhook_event_id');
    }

    public function executionTarget(): BelongsTo
    {
        return $this->belongsTo(BotExecutionTarget::class, 'bot_execution_target_id');
    }

    public static function descriptionWithSource(string $description, ?string $source): string
    {
        if ($source === self::SOURCE_PINESCRIPTLAB) {
            return $description;
        }

        $label = self::SOURCE_LABELS[$source] ?? null;

        return $label
            ? rtrim($description) . ' Activity source: ' . $label . '.'
            : $description;
    }

    public static function sourceFromDescription(?string $description): ?string
    {
        if (!preg_match('/ Activity source: ([A-Za-z]+(?: [A-Za-z]+)?)\.$/D', (string) $description, $matches)) {
            return null;
        }

        return array_search($matches[1], self::SOURCE_LABELS, true) ?: null;
    }
}
