<?php

namespace App\Models;

use App\Services\TradingBots\SymbolStatusService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExchangeApiKey extends Model
{
    protected $fillable = [
        'user_id',
        'exchange_id',
        'name',
        'description',
        'is_live',
        'key',
        'secret',
        'passphrase',
        'allowed_symbols',
        'account_scope_hash',
        'account_scope_source',
        'account_scope_label',
    ];

    protected $casts = [
        'is_live' => 'boolean',
    ];

    /**
     * Get the API key.
     */
    protected function getKeyAttribute($value): ?string
    {
        if (!$value) {
            return null;
        }

        try {
            return decrypt($value);
        } catch (\Throwable $e) {
            if ($this->looksLikeLegacyPlainCredential((string) $value)) {
                return $value;
            }

            return 'INVALID_PAYLOAD';
        }
    }

    /**
     * Set the API key.
     */
    protected function setKeyAttribute($value): void
    {
        $this->attributes['key'] = encrypt($value);
    }

    /**
     * Get the API secret.
     */
    protected function getSecretAttribute($value): ?string
    {
        if (!$value) {
            return null;
        }

        try {
            return decrypt($value);
        } catch (\Throwable $e) {
            if ($this->looksLikeLegacyPlainCredential((string) $value)) {
                return $value;
            }

            return 'INVALID_PAYLOAD';
        }
    }

    /**
     * Set the API secret.
     */
    protected function setSecretAttribute($value): void
    {
        $this->attributes['secret'] = encrypt($value);
    }

    /**
     * Get the API passphrase (if provided by the exchange).
     */
    protected function getPassphraseAttribute($value): ?string
    {
        if (!$value) {
            return null;
        }

        try {
            return decrypt($value);
        } catch (\Throwable $e) {
            if ($this->looksLikeLegacyPlainCredential((string) $value)) {
                return $value;
            }

            return 'INVALID_PAYLOAD';
        }
    }

    /**
     * Set the API passphrase.
     */
    protected function setPassphraseAttribute($value): void
    {
        if ($value === null) {
            $this->attributes['passphrase'] = null;
            return;
        }

        $value = trim((string) $value);

        if ($value === '') {
            $this->attributes['passphrase'] = null;
            return;
        }

        $this->attributes['passphrase'] = encrypt($value);
    }

    protected $hidden = [
        'key',
        'secret',
        'passphrase',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function exchange(): BelongsTo
    {
        return $this->belongsTo(Exchange::class);
    }

    public function bots(): HasMany
    {
        return $this->hasMany(Bot::class);
    }

    public function isActive(): bool
    {
        return true;
    }

    public function getMaskedApiKeyAttribute(): string
    {
        $apiKey = (string) $this->key;

        if (strlen($apiKey) <= 8) {
            return str_repeat('*', max(strlen($apiKey), 4));
        }

        return substr($apiKey, 0, 4) . '...' . substr($apiKey, -4);
    }

    public function allowedSymbols(): array
    {
        $raw = $this->allowed_symbols;

        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }

        return collect(explode(',', $raw))
            ->map(fn ($symbol) => strtoupper(trim((string) $symbol)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function allowsSymbol(string $symbol): bool
    {
        return app(SymbolStatusService::class)->entryRestriction($this, $symbol) === null;
    }

    public function allowsAccountSymbol(string $symbol): bool
    {
        $allowedSymbols = $this->allowedSymbols();
        $symbol = strtoupper(trim($symbol));

        if ($allowedSymbols === []) {
            $allowedSymbols = app(\App\Services\TradingBots\SymbolService::class)->enabledNames();
        }

        return $allowedSymbols !== [] && in_array($symbol, $allowedSymbols, true);
    }

    public function allowedSymbolsCount(): ?int
    {
        $allowedSymbols = $this->allowedSymbols();

        if ($allowedSymbols === []) {
            return null;
        }

        return count($allowedSymbols);
    }

    public function allowedSymbolsDisplayText(): string
    {
        $allowedSymbols = $this->allowedSymbols();

        if ($allowedSymbols === []) {
            return 'All';
        }

        return implode(', ', $allowedSymbols);
    }

    protected function looksLikeLegacyPlainCredential(string $value): bool
    {
        return preg_match('/^[A-Za-z0-9+\/=_\-]{16,256}$/', trim($value)) === 1;
    }
}
