<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BotCopier extends Model
{
    protected $fillable = [
        'share_id',
        'parent_bot_id',
        'child_bot_id',
        'copier_user_id',
        'status',
        'initial_margin',
        'symbol_filter',
        'total_copied_pnl',
        'started_at',
        'parent_paused_at',
        'stopped_at',
    ];

    protected $casts = [
        'symbol_filter' => 'array',
        'initial_margin' => 'decimal:8',
        'total_copied_pnl' => 'decimal:8',
        'started_at' => 'datetime',
        'parent_paused_at' => 'datetime',
        'stopped_at' => 'datetime',
    ];

    public function share(): BelongsTo
    {
        return $this->belongsTo(BotShare::class, 'share_id');
    }

    public function parentBot(): BelongsTo
    {
        return $this->belongsTo(Bot::class, 'parent_bot_id');
    }

    public function childBot(): BelongsTo
    {
        return $this->belongsTo(Bot::class, 'child_bot_id');
    }

    public function copier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'copier_user_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeStopped($query)
    {
        return $query->where('status', 'stopped');
    }

    public function scopeParentPaused($query)
    {
        return $query->whereNotNull('parent_paused_at');
    }

    public function scopeNotParentPaused($query)
    {
        return $query->whereNull('parent_paused_at');
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && !$this->parent_paused_at;
    }

    public function isParentPaused(): bool
    {
        return $this->parent_paused_at !== null;
    }

    public function daysCopied(): int
    {
        $start = $this->started_at ?? $this->created_at;
        $end = $this->stopped_at ?? now();

        return max(0, (int) $start->diffInDays($end, true));
    }
}
