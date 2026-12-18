<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;

class Exchange extends Model
{
    public const VENDOR_BINANCE = 'binance';
    public const VENDOR_BYBIT = 'bybit';
    public const VENDOR_KUCOIN = 'kucoin';
    public const VENDOR_BITGET = 'bitget';
    public const VENDOR_OKX = 'okx';

    public const DRIVER_BINANCE_FUTURES = 'binance_futures';
    public const DRIVER_BINANCE_SPOT = 'binance_spot';
    public const DRIVER_BYBIT_FUTURES = 'bybit_futures';
    public const DRIVER_BYBIT_SPOT = 'bybit_spot';
    public const DRIVER_KUCOIN_FUTURES = 'kucoin_futures';
    public const DRIVER_KUCOIN_SPOT = 'kucoin_spot';
    public const DRIVER_BITGET_FUTURES = 'bitget_futures';
    public const DRIVER_BITGET_SPOT = 'bitget_spot';
    public const DRIVER_OKX_FUTURES = 'okx_futures';
    public const DRIVER_OKX_SPOT = 'okx_spot';

    public const MARKET_TYPE_FUTURES = 'futures';
    public const MARKET_TYPE_SPOT = 'spot';

    protected $fillable = [
        'name',
        'driver',
        'vendor',
        'market_type',
        'description',
        'link',
        'logo_url',
        'is_visible',
    ];

    protected $casts = [
        'is_visible' => 'boolean',
    ];

    public function getLogoUrlAttribute(?string $value): ?string
    {
        // Correct the historical Bybit seed typo on read without overwriting admin customizations.
        if ($value === 'https://s2.coinmarketcap.com/static/img/exchanges/64x64/524.png'
            && (($this->attributes['vendor'] ?? null) === self::VENDOR_BYBIT
                || in_array($this->attributes['driver'] ?? null, [self::DRIVER_BYBIT_SPOT, self::DRIVER_BYBIT_FUTURES], true)
                || in_array($this->attributes['name'] ?? null, ['Bybit', 'Bybit Spot', 'Bybit Futures'], true))) {
            return 'https://s2.coinmarketcap.com/static/img/exchanges/64x64/521.png';
        }

        return $value;
    }

    public function apiKeys(): HasMany
    {
        return $this->hasMany(ExchangeApiKey::class);
    }

    public function symbols(): HasMany
    {
        return $this->hasMany(Symbol::class);
    }

    public function driverKey(): ?string
    {
        $driver = strtolower(trim((string) $this->driver));

        if ($driver !== '') {
            return $driver;
        }

        return match ($this->legacyBinanceVariant()) {
            'spot' => self::DRIVER_BINANCE_SPOT,
            'futures' => self::DRIVER_BINANCE_FUTURES,
            default => null,
        };
    }

    public function vendorKey(): ?string
    {
        $vendor = strtolower(trim((string) $this->vendor));

        if ($vendor !== '') {
            return $vendor;
        }

        return $this->legacyBinanceVariant() !== null ? self::VENDOR_BINANCE : null;
    }

    public function marketType(): ?string
    {
        $marketType = strtolower(trim((string) $this->market_type));

        if ($marketType !== '') {
            return $marketType;
        }

        return $this->legacyBinanceVariant();
    }

    public function isSpotMarket(): bool
    {
        return $this->marketType() === self::MARKET_TYPE_SPOT;
    }

    protected function legacyBinanceVariant(): ?string
    {
        $name = strtolower(trim((string) $this->name));

        if (!str_contains($name, 'binance')) {
            return null;
        }

        return str_contains($name, 'spot')
            ? self::MARKET_TYPE_SPOT
            : self::MARKET_TYPE_FUTURES;
    }

    public function scopeWithoutLegacyBinance(Builder $query): Builder
    {
        $hasSpecificBinanceVariants = static::query()
            ->whereIn('name', ['Binance Futures', 'Binance Spot'])
            ->orWhereIn('driver', [self::DRIVER_BINANCE_FUTURES, self::DRIVER_BINANCE_SPOT])
            ->exists();

        if ($hasSpecificBinanceVariants) {
            $query->where('name', '!=', 'Binance');
        }

        return $query;
    }

    public function scopeAdminManageable(Builder $query): Builder
    {
        return $query->withoutLegacyBinance();
    }

    public function scopeSelectable(Builder $query): Builder
    {
        return $query->withoutLegacyBinance();
    }

    public static function displayItems(array $allowedExchangeIds = []): array
    {
        $query = static::query()
            ->select(['id', 'name', 'driver', 'vendor', 'market_type', 'logo_url', 'is_visible'])
            ->where('is_visible', true);

        if ($allowedExchangeIds !== []) {
            $exchangesById = $query->whereIn('id', $allowedExchangeIds)->get()->keyBy('id');
            $exchanges = collect($allowedExchangeIds)
                ->map(fn (int $exchangeId) => $exchangesById->get($exchangeId))
                ->filter();
        } else {
            $exchanges = $query->selectable()->orderBy('name')->get();
        }

        return $exchanges
            ->groupBy(fn (Exchange $exchange) => $exchange->vendorKey() ?: strtolower($exchange->displayLabel()))
            ->map(function ($variants) {
                $first = $variants->first();
                $label = preg_replace('/\s+(Futures|Spot)$/i', '', $first->displayLabel());

                return [
                    'label' => $label ?: $first->displayLabel(),
                    'logo_url' => $variants->firstWhere('logo_url', '!=', null)?->logo_url,
                    'market_types' => $variants
                        ->map(fn (Exchange $exchange) => $exchange->marketType())
                        ->filter()
                        ->unique()
                        ->sortBy(fn (string $marketType) => $marketType === Exchange::MARKET_TYPE_FUTURES ? 0 : 1)
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();
    }

    public function displayLabel(): string
    {
        // Make the exchange/market explicit in UIs so "duplicates" across spot/futures are understandable.
        $driver = $this->driverKey();

        $known = [
            self::DRIVER_BINANCE_SPOT => 'Binance Spot',
            self::DRIVER_BINANCE_FUTURES => 'Binance Futures',
            self::DRIVER_BYBIT_SPOT => 'Bybit Spot',
            self::DRIVER_BYBIT_FUTURES => 'Bybit Futures',
            self::DRIVER_KUCOIN_SPOT => 'KuCoin Spot',
            self::DRIVER_KUCOIN_FUTURES => 'KuCoin Futures',
            self::DRIVER_BITGET_SPOT => 'Bitget Spot',
            self::DRIVER_BITGET_FUTURES => 'Bitget Futures',
            self::DRIVER_OKX_SPOT => 'OKX Spot',
            self::DRIVER_OKX_FUTURES => 'OKX Futures',
        ];

        if ($driver && isset($known[$driver])) {
            return $known[$driver];
        }

        $vendor = $this->vendorKey();
        $market = $this->marketType();

        if ($vendor && $market) {
            return ucfirst($vendor) . ' ' . ucfirst($market);
        }

        return (string) $this->name;
    }
}
