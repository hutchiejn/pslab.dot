<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UserBot extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_PAUSED = 'paused';
    public const STATUS_ERROR = 'error';

    public const POSITION_ONE_WAY = 'one_way';
    public const POSITION_REVERSAL = 'reversal';

    protected $fillable = [
        'user_id',
        'exchange_account_id',
        'exchange',
        'mode',
        'symbol',
        'name',
        'description',
        'position_type',
        'investment_type',
        'investment_value',
        'leverage',
        'take_profit_percent',
        'stop_loss_percent',
        'max_daily_orders',
        'webhook_token',
        'status',
        'last_order_status',
        'last_error',
        'metadata',
        'last_signal_at',
    ];

    protected $casts = [
        'investment_value' => 'decimal:8',
        'take_profit_percent' => 'decimal:4',
        'stop_loss_percent' => 'decimal:4',
        'metadata' => 'array',
        'last_signal_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function exchangeAccount(): BelongsTo
    {
        return $this->belongsTo(ExchangeAccount::class);
    }

    public function webhookEvents(): HasMany
    {
        return $this->hasMany(BotWebhookEvent::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function webhookUrl(): string
    {
        return url('webhooks/tradingview/' . $this->webhook_token);
    }
}
