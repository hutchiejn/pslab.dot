<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExchangeAccount extends Model
{
    use HasFactory;

    public const EXCHANGE_BINANCE = 'binance';
    public const MODE_TESTNET = 'testnet';
    public const MODE_LIVE = 'live';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_ERROR = 'error';

    protected $fillable = [
        'user_id',
        'exchange',
        'market_type',
        'mode',
        'name',
        'api_key',
        'api_secret',
        'passphrase',
        'status',
        'last_error',
        'balance_snapshot',
        'metadata',
        'last_checked_at',
    ];

    protected $casts = [
        'balance_snapshot' => 'array',
        'metadata' => 'array',
        'last_checked_at' => 'datetime',
    ];

    /**
     * Get the API key.
     */
    protected function getApiKeyAttribute($value): ?string
    {
        if (!$value) {
            return null;
        }

        try {
            return decrypt($value);
        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            return 'INVALID_PAYLOAD';
        }
    }

    /**
     * Set the API key.
     */
    protected function setApiKeyAttribute($value): void
    {
        $this->attributes['api_key'] = encrypt($value);
    }

    /**
     * Get the API secret.
     */
    protected function getApiSecretAttribute($value): ?string
    {
        if (!$value) {
            return null;
        }

        try {
            return decrypt($value);
        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            return 'INVALID_PAYLOAD';
        }
    }

    /**
     * Set the API secret.
     */
    protected function setApiSecretAttribute($value): void
    {
        $this->attributes['api_secret'] = encrypt($value);
    }

    /**
     * Get the passphrase.
     */
    protected function getPassphraseAttribute($value): ?string
    {
        if (!$value) {
            return null;
        }

        try {
            return decrypt($value);
        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            return 'INVALID_PAYLOAD';
        }
    }

    /**
     * Set the passphrase.
     */
    protected function setPassphraseAttribute($value): void
    {
        $this->attributes['passphrase'] = encrypt($value);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bots(): HasMany
    {
        return $this->hasMany(UserBot::class);
    }

    public function getMaskedApiKeyAttribute(): string
    {
        $apiKey = (string) $this->api_key;

        if (strlen($apiKey) <= 8) {
            return str_repeat('*', max(strlen($apiKey), 4));
        }

        return substr($apiKey, 0, 4) . '...' . substr($apiKey, -4);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isTestnet(): bool
    {
        return $this->mode === self::MODE_TESTNET;
    }
}
