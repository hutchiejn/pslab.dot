<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\Exchange;
use App\Models\Symbol;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SymbolService
{
    public function __construct(
        private BotSettingsService $settings
    ) {
    }

    public function all(): Collection
    {
        $this->ensureDefaults();

        return Symbol::query()
            ->with('exchange')
            ->ranked()
            ->get();
    }

    public function enabledNames(): array
    {
        $this->ensureDefaults();

        return $this->enabledOptions()
            ->pluck('value')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function enabledOptions(): Collection
    {
        $this->ensureDefaults();

        $options = Symbol::query()
            ->with('exchange')
            ->where('is_enabled', true)
            ->ranked()
            ->get()
            ->map(function (Symbol $symbol) {
                $value = $this->canonicalSymbolValue($symbol->getAttribute('symbol'), $symbol->name);
                $exchange = $symbol->exchange;

                return [
                    'value' => $value,
                    'name' => $symbol->name,
                    'symbol' => $value,
                    'ranking' => $symbol->ranking,
                    'logo_url' => $symbol->logo_url,
                    'exchange_id' => $exchange?->id,
                    'exchange_name' => $exchange?->name,
                    'exchange_logo_url' => $exchange?->logo_url,
                ];
            })
            ->filter(fn (array $option) => $option['value'] !== '');

        return $options
            ->groupBy('value')
            ->map(function (Collection $group) {
                $primary = $group->first();
                $exchangeIds = $group
                    ->pluck('exchange_id')
                    ->map(fn ($id) => (int) $id)
                    ->filter(fn (int $id) => $id > 0)
                    ->unique()
                    ->values()
                    ->all();

                $primary['exchange_ids'] = $exchangeIds;
                $primary['exchange_id'] = $exchangeIds[0] ?? ($primary['exchange_id'] ?? null);

                return $primary;
            })
            ->values();
    }

    public function enabledForExchange(Exchange $exchange): Collection
    {
        return Symbol::query()
            ->where('exchange_id', $exchange->id)
            ->where('is_enabled', true)
            ->ranked()
            ->get();
    }

    public function metadataForBot(Bot $bot): ?Symbol
    {
        $this->ensureDefaults();
        $symbolKey = $this->normalizeMetadataKey($bot->symbol);
        $candidateExchangeIds = $this->candidateExchangeIdsForBot($bot);

        if ($candidateExchangeIds === [] || $symbolKey === null) {
            return null;
        }

        return $this->resolveMetadataFromLookup(
            $this->metadataLookupForExchangeIds($candidateExchangeIds),
            $candidateExchangeIds,
            $symbolKey
        );
    }

    public function metadataForBots(Collection $bots): Collection
    {
        $this->ensureDefaults();

        if ($bots->isEmpty()) {
            return collect();
        }

        $candidateExchangeIdsByBot = $bots->mapWithKeys(function (Bot $bot) {
            return [$bot->id => $this->candidateExchangeIdsForBot($bot)];
        });
        $metadataByExchange = $this->metadataLookupForExchangeIds(
            $candidateExchangeIdsByBot
                ->flatten()
                ->filter()
                ->unique()
                ->values()
                ->all()
        );

        return $bots->mapWithKeys(function (Bot $bot) use ($candidateExchangeIdsByBot, $metadataByExchange) {
            $symbolKey = $this->normalizeMetadataKey($bot->symbol);
            $candidateExchangeIds = $candidateExchangeIdsByBot->get($bot->id, []);

            return [
                $bot->id => $symbolKey !== null
                    ? $this->resolveMetadataFromLookup($metadataByExchange, $candidateExchangeIds, $symbolKey)
                    : null,
            ];
        });
    }

    public function syncFromSettings(array $symbolPayload, ?string $newSymbols, int $adminId): Collection
    {
        $exchange = $this->binanceExchange();
        $normalizedNewSymbols = $this->normalizeNames($newSymbols);

        return DB::transaction(function () use ($exchange, $symbolPayload, $normalizedNewSymbols, $adminId) {
            $symbols = Symbol::query()
                ->where('exchange_id', $exchange->id)
                ->get()
                ->keyBy('id');

            foreach ($normalizedNewSymbols as $name) {
                if (!$symbols->contains(function (Symbol $symbol) use ($name) {
                    return $this->canonicalSymbolValue($symbol->getAttribute('symbol'), $symbol->name) === $name;
                })) {
                    $created = Symbol::create([
                        'exchange_id' => $exchange->id,
                        'name' => $name,
                        'symbol' => $name,
                        'is_enabled' => true,
                    ]);
                    $symbols->put($created->id, $created);
                }
            }

            if ($symbols->isEmpty()) {
                throw ValidationException::withMessages([
                    'symbols' => 'At least one symbol must remain enabled.',
                ]);
            }

            $enabledCount = 0;
            $changes = [0 => [], 1 => []];

            foreach ($symbols as $symbol) {
                $hasExplicitSetting = array_key_exists($symbol->id, $symbolPayload)
                    || array_key_exists((string) $symbol->id, $symbolPayload);
                $rawValue = data_get($symbolPayload, $symbol->id . '.is_enabled');
                $isEnabled = $hasExplicitSetting
                    ? filter_var($rawValue, FILTER_VALIDATE_BOOLEAN)
                    : (bool) $symbol->is_enabled;

                if ($hasExplicitSetting && $isEnabled !== $symbol->is_enabled) {
                    $changes[(int) $isEnabled][] = $symbol->id;
                }

                if ($isEnabled) {
                    $enabledCount++;
                }
            }

            if ($enabledCount === 0) {
                throw ValidationException::withMessages([
                    'symbols' => 'At least one symbol must remain enabled.',
                ]);
            }

            foreach ($changes as $enabled => $ids) {
                if ($ids !== []) {
                    app(SymbolStatusService::class)->change([
                        'scope' => 'selected',
                        'exchange_scope' => 'exchange',
                        'ids' => $ids,
                        'visible_ids' => [],
                        'enabled' => $enabled,
                    ], $adminId);
                }
            }

            return Symbol::query()
                ->where('exchange_id', $exchange->id)
                ->ranked()
                ->get();
        });
    }

    public function ensureDefaults(): void
    {
        if (Symbol::query()->exists()) {
            return;
        }

        $exchange = $this->binanceExchange();
        $defaults = $this->normalizeNames(implode(',', $this->settings->legacyAllowedSymbols()));

        foreach ($defaults as $name) {
            Symbol::create([
                'exchange_id' => $exchange->id,
                'name' => $name,
                'symbol' => $name,
                'is_enabled' => true,
            ]);
        }
    }

    public function ensureExchangeDefaults(Exchange $exchange): void
    {
        if (Symbol::query()->where('exchange_id', $exchange->id)->exists()) {
            return;
        }

        $defaults = $this->normalizeNames(implode(',', $this->settings->legacyAllowedSymbols()));

        foreach ($defaults as $name) {
            Symbol::create([
                'exchange_id' => $exchange->id,
                'name' => $name,
                'symbol' => $name,
                'is_enabled' => true,
            ]);
        }
    }

    protected function normalizeNames(?string $symbols): array
    {
        return collect(explode(',', (string) $symbols))
            ->map(fn ($symbol) => strtoupper(trim($symbol)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    protected function canonicalSymbolValue(mixed $symbol, mixed $name): string
    {
        $primary = strtoupper(trim((string) $symbol));
        if ($primary !== '') {
            return $primary;
        }

        return strtoupper(trim((string) $name));
    }

    protected function metadataLookupForExchangeIds(array $exchangeIds): Collection
    {
        if ($exchangeIds === []) {
            return collect();
        }

        return Symbol::query()
            ->whereIn('exchange_id', $exchangeIds)
            ->get()
            ->groupBy('exchange_id')
            ->map(function (Collection $symbols) {
                return $symbols->reduce(function (Collection $lookup, Symbol $symbol) {
                    foreach ($this->metadataKeys($symbol) as $key) {
                        $lookup->put($key, $symbol);
                    }

                    return $lookup;
                }, collect());
            });
    }

    protected function metadataKeys(Symbol $symbol): array
    {
        return collect([
            $symbol->name,
            $symbol->getAttribute('symbol'),
        ])
            ->map(fn ($value) => $this->normalizeMetadataKey($value))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    protected function normalizeMetadataKey($value): ?string
    {
        $normalized = strtoupper(trim((string) $value));

        return $normalized !== '' ? $normalized : null;
    }

    protected function resolveMetadataFromLookup(Collection $metadataByExchange, array $candidateExchangeIds, string $symbolKey): ?Symbol
    {
        foreach ($candidateExchangeIds as $exchangeId) {
            $symbol = $metadataByExchange->get($exchangeId, collect())->get($symbolKey);

            if ($symbol instanceof Symbol) {
                return $symbol;
            }
        }

        return null;
    }

    protected function candidateExchangeIdsForBot(Bot $bot): array
    {
        $bot->loadMissing('exchangeApiKey.exchange');

        $exchangeId = (int) ($bot->exchangeApiKey?->exchange_id ?? 0);
        $exchange = $bot->exchangeApiKey?->exchange;
        $exchangeName = $exchange?->name;
        $candidateIds = $exchangeId !== 0 ? [$exchangeId] : [];

        $familyIds = $exchange instanceof Exchange
            ? $this->exchangeFamilyIds($exchange)
            : $this->exchangeFamilyIdsByName($exchangeName);

        $candidateIds = array_merge($candidateIds, $familyIds);

        return array_values(array_unique(array_filter($candidateIds)));
    }

    protected function exchangeFamilyIds(Exchange $exchange): array
    {
        $vendor = $exchange->vendorKey();

        if ($vendor === null) {
            return $this->exchangeFamilyIdsByName($exchange->name);
        }

        return Exchange::query()
            ->where(function ($query) use ($vendor) {
                $query->where('vendor', $vendor);

                if ($vendor === Exchange::VENDOR_BINANCE) {
                    $query->orWhereIn('name', $this->exchangeFamilyNames('Binance'));
                }
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    protected function exchangeFamilyIdsByName(?string $exchangeName): array
    {
        $familyNames = $this->exchangeFamilyNames($exchangeName);

        if ($familyNames === []) {
            return [];
        }

        return Exchange::query()
            ->whereIn('name', $familyNames)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    protected function exchangeFamilyNames(?string $exchangeName): array
    {
        $normalizedName = trim((string) $exchangeName);

        if ($normalizedName === '') {
            return [];
        }

        $baseName = preg_replace('/\s+(futures|spot)\s*$/i', '', $normalizedName) ?: $normalizedName;

        return collect([
            $normalizedName,
            $baseName,
            $baseName . ' Futures',
            $baseName . ' Spot',
        ])
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    protected function binanceExchange(): Exchange
    {
        $exchange = Exchange::query()
            ->where('driver', Exchange::DRIVER_BINANCE_FUTURES)
            ->orWhere(function ($query) {
                $query->whereIn('name', ['Binance', 'Binance Futures', 'Binance USD-M Futures', 'Binance USDM Futures'])
                    ->where(function ($query) {
                        $query->whereNull('driver')->orWhere('driver', '');
                    });
            })
            ->first();

        if ($exchange instanceof Exchange) {
            return $this->ensureBinanceFuturesMetadata($exchange);
        }

        return Exchange::create([
            'name' => 'Binance',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'description' => 'Binance Futures',
            'link' => 'https://binance.com',
        ]);
    }

    protected function ensureBinanceFuturesMetadata(Exchange $exchange): Exchange
    {
        $updates = [];

        if (blank($exchange->driver)) {
            $updates['driver'] = Exchange::DRIVER_BINANCE_FUTURES;
        }

        if (blank($exchange->vendor)) {
            $updates['vendor'] = Exchange::VENDOR_BINANCE;
        }

        if (blank($exchange->market_type)) {
            $updates['market_type'] = Exchange::MARKET_TYPE_FUTURES;
        }

        if ($updates !== []) {
            $exchange->forceFill($updates)->save();
        }

        return $exchange;
    }
}
