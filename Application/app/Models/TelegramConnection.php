<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TelegramConnection extends Model
{
    protected $fillable = [
        'user_id',
        'telegram_user_id',
        'telegram_chat_id',
        'telegram_username',
        'is_active',
        'notifications_enabled',
        'preferences',
        'connected_at',
        'last_verified_at',
        'disconnected_at',
        'disabled_at',
        'disabled_reason',
    ];

    protected $casts = [
        'telegram_user_id' => 'integer',
        'telegram_chat_id' => 'integer',
        'is_active' => 'boolean',
        'notifications_enabled' => 'boolean',
        'preferences' => 'array',
        'connected_at' => 'datetime',
        'last_verified_at' => 'datetime',
        'disconnected_at' => 'datetime',
        'disabled_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}