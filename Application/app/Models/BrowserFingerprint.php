<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BrowserFingerprint extends Model
{
    protected $fillable = [
        'fingerprint_hash',
        'fingerprint_data',
        'ip_address',
        'user_agent',
        'user_id',
        'is_blocked',
        'block_reason',
        'first_seen_at',
        'last_seen_at',
    ];

    protected $casts = [
        'fingerprint_data' => 'array',
        'is_blocked' => 'boolean',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];

    /**
     * Get the user associated with this fingerprint
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Check if fingerprint is blocked
     */
    public function isBlocked(): bool
    {
        return $this->is_blocked;
    }

    /**
     * Block this fingerprint
     */
    public function block(?string $reason = null): void
    {
        $this->update([
            'is_blocked' => true,
            'block_reason' => $reason,
        ]);
    }

    /**
     * Unblock this fingerprint
     */
    public function unblock(): void
    {
        $this->update([
            'is_blocked' => false,
            'block_reason' => null,
        ]);
    }
}
