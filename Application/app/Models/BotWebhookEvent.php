<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BotWebhookEvent extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';
    public const STATUS_IGNORED = 'ignored';

    protected $fillable = [
        'bot_id',
        'alert_id',
        'webhook_token',
        'webhook_id',
        'symbol',
        'action',
        'side',
        'position_type',
        'payload',
        'status',
        'status_message',
        'ip_address',
        'user_agent',
        'received_at',
        'processed_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'received_at' => 'datetime',
        'processed_at' => 'datetime',
        'webhook_token' => 'encrypted',
    ];

    protected $hidden = [
        'webhook_token',
        'webhook_id',
    ];

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function mark(string $status, ?string $message = null): void
    {
        $this->forceFill([
            'status' => $status,
            'status_message' => $message,
            'processed_at' => in_array($status, [self::STATUS_PENDING, self::STATUS_PROCESSING], true) ? null : now(),
        ])->save();
    }
}
