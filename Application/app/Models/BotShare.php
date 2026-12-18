<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BotShare extends Model
{
    protected $fillable = [
        'parent_bot_id',
        'owner_user_id',
        'email',
        'share_code',
        'source',
        'status',
        'max_copiers',
        'expires_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'max_copiers' => 'integer',
    ];

    public function parentBot(): BelongsTo
    {
        return $this->belongsTo(Bot::class, 'parent_bot_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function copiers(): HasMany
    {
        return $this->hasMany(BotCopier::class, 'share_id');
    }

    public function activeCopiers(): HasMany
    {
        return $this->copiers()->where('status', 'active');
    }

    public function isActive(): bool
    {
        return $this->status === 'active'
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function isExpired(): bool
    {
        return $this->status !== 'active'
            || ($this->expires_at !== null && $this->expires_at->isPast());
    }

    public function hasReachedCopierLimit(): bool
    {
        if ($this->max_copiers === null) {
            return false;
        }

        return $this->activeCopiers()->count() >= $this->max_copiers;
    }
}
