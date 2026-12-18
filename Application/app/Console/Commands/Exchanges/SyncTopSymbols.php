<?php

namespace App\Console\Commands\Exchanges;

use App\Models\Exchange;
use App\Models\Symbol;
use App\Services\Exchanges\CoinGeckoTopSymbolsFetchService;
use App\Services\Exchanges\TopSymbolsFetchService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncTopSymbols extends Command
{
    protected $signature = 'exchanges:sync-top-symbols
        {--limit=300 : Number of symbols per exchange+market}
        {--quote=USDT : Quote asset to rank/filter (e.g. USDT)}
        {--exchange=* : Limit to one or more drivers: binance_spot,binance_futures,bybit_spot,bybit_futures,kucoin_spot,kucoin_futures,bitget_spot,bitget_futures,okx_spot,okx_futures}
        {--provider=exchange : Data provider: exchange|coingecko}';

    protected $description = 'Fetch top symbols by 24h turnover/quote volume. Enable new symbols and preserve existing statuses. If --exchange is omitted, all exchanges in DB are considered (unsupported drivers are skipped with a warning).';

    public function __construct(
        private TopSymbolsFetchService $fetcher,
        private CoinGeckoTopSymbolsFetchService $coinGecko
    )
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $quote = strtoupper(trim((string) $this->option('quote')));
        $requested = array_values(array_filter(array_map(fn ($v) => strtolower(trim((string) $v)), (array) $this->option('exchange'))));
        $provider = strtolower(trim((string) $this->option('provider')));

        if (!in_array($provider, ['exchange', 'coingecko'], true)) {
            $this->error("Unsupported provider [{$provider}]. Use exchange|coingecko.");

            return self::FAILURE;
        }

        $targets = $requested !== [] ? array_values(array_unique($requested)) : [];

        $supported = [
            Exchange::DRIVER_BINANCE_SPOT,
            Exchange::DRIVER_BINANCE_FUTURES,
            Exchange::DRIVER_BYBIT_SPOT,
            Exchange::DRIVER_BYBIT_FUTURES,
            Exchange::DRIVER_KUCOIN_SPOT,
            Exchange::DRIVER_KUCOIN_FUTURES,
            Exchange::DRIVER_BITGET_SPOT,
            Exchange::DRIVER_BITGET_FUTURES,
            Exchange::DRIVER_OKX_SPOT,
            Exchange::DRIVER_OKX_FUTURES,
        ];

        if ($targets !== []) {
            foreach ($targets as $target) {
                if (!in_array($target, $supported, true)) {
                    $this->error("Unsupported exchange driver [{$target}].");

                    return self::FAILURE;
                }
            }
        }

        $exchangesQuery = Exchange::query()->selectable();

        if ($targets !== []) {
            $exchangesQuery->whereIn('driver', $targets);
        }

        $exchanges = $exchangesQuery
            ->get()
            ->keyBy(fn (Exchange $exchange) => (string) $exchange->driverKey());

        if ($targets === []) {
            $targets = $exchanges
                ->keys()
                ->filter(fn ($driver) => is_string($driver) && trim($driver) !== '')
                ->values()
                ->all();
        }

        $missing = array_values(array_diff($targets, $exchanges->keys()->all()));

        if ($requested !== [] && $missing !== []) {
            $this->warn('Some exchanges were not found in the database. Seed exchanges first (php artisan db:seed). Missing: ' . implode(', ', $missing));
        }

        $logoCache = [];
        $marketCapRankCache = [];
        $coinGeckoTemporarilyUnavailable = false;
        $failed = $requested !== [] && $missing !== [];
        $synced = false;

        foreach ($targets as $driver) {
            $exchange = $exchanges->get($driver);

            if (!$exchange instanceof Exchange) {
                continue;
            }

            if (!in_array($driver, $supported, true)) {
                $this->warn("Skipping unsupported exchange driver [{$driver}] for {$exchange->name}.");
                continue;
            }

            $this->line("Fetching top {$limit} {$quote} symbols for {$exchange->name} ({$driver})...");

            $symbols = $this->fetchSymbolsWithFallback(
                $driver,
                $provider,
                $limit,
                $quote,
                $coinGeckoTemporarilyUnavailable
            );

            if (!$symbols) {
                $this->warn("No symbols collected for {$exchange->name}.");
                $failed = true;
                continue;
            }

            $bases = $this->baseSymbolsForPairs($symbols, $quote);

            if (!$coinGeckoTemporarilyUnavailable) {
                try {
                    $missingRankBases = array_values(array_diff($bases, array_keys($marketCapRankCache)));

                    if ($missingRankBases !== []) {
                        $resolvedRanks = $this->coinGecko->marketCapRanksForBaseSymbols($missingRankBases);
                        foreach ($resolvedRanks as $base => $rank) {
                            $marketCapRankCache[$base] = (int) $rank;
                        }
                    }
                } catch (\Throwable $e) {
                    if ($this->isCoinGeckoRateLimitError($e)) {
                        $coinGeckoTemporarilyUnavailable = true;
                        $this->warn("CoinGecko throttled during market-cap ranking. Skipping CoinGecko enrichment for remaining exchanges.");
                    } else {
                        $this->warn("Market-cap ranking fallback applied for {$exchange->name}: {$e->getMessage()}");
                    }
                }
            }

            $symbols = $this->sortSymbolsByMarketCapRank($symbols, $quote, $marketCapRankCache);

            $logoByBase = $logoCache;
            if (!$coinGeckoTemporarilyUnavailable) {
                try {
                    $missingBases = array_values(array_diff($bases, array_keys($logoCache)));

                    if ($missingBases !== []) {
                        $resolved = $this->coinGecko->logoUrlsForBaseSymbols($missingBases);
                        foreach ($resolved as $base => $url) {
                            $logoCache[$base] = $url;
                        }
                    }
                    $logoByBase = $logoCache;
                } catch (\Throwable $e) {
                    if ($this->isCoinGeckoRateLimitError($e)) {
                        $coinGeckoTemporarilyUnavailable = true;
                        $this->warn("CoinGecko throttled during logo lookup. Skipping CoinGecko enrichment for remaining exchanges.");
                    } else {
                        $this->warn("Logo lookup skipped for {$exchange->name}: {$e->getMessage()}");
                    }
                }
            }

            $updated = 0;
            $created = 0;
            $stale = 0;

            DB::transaction(function () use ($exchange, $symbols, $quote, $logoByBase, &$updated, &$created, &$stale) {
                $syncedNames = [];

                foreach (array_values($symbols) as $index => $name) {
                    $name = strtoupper(trim((string) $name));
                    if ($name === '') {
                        continue;
                    }

                    $syncedNames[] = $name;
                    $base = $this->baseSymbolFromPair($name, $quote);
                    $logoUrl = $base && isset($logoByBase[$base]) ? (string) $logoByBase[$base] : null;
                    $ranking = $index + 1;

                    $existing = Symbol::query()
                        ->where('exchange_id', $exchange->id)
                        ->where('name', $name)
                        ->first();

                    if (!$existing) {
                        Symbol::create([
                            'exchange_id' => $exchange->id,
                            'name' => $name,
                            'symbol' => $name,
                            'quantity_decimal' => 0,
                            'quantity_min' => 0,
                            'price_decimal' => 0,
                            'logo_url' => $logoUrl,
                            'ranking' => $ranking,
                            'is_enabled' => true,
                        ]);
                        $created++;
                        continue;
                    }

                    $updates = [
                        'symbol' => $existing->getAttribute('symbol') ?: $name,
                        'ranking' => $ranking,
                    ];

                    if (!$existing->logo_url && $logoUrl) {
                        $updates['logo_url'] = $logoUrl;
                    }

                    $existing->forceFill($updates)->save();
                    $updated++;
                }

                $syncedNames = array_values(array_unique($syncedNames));

                if ($syncedNames !== []) {
                    $stale = Symbol::query()
                        ->where('exchange_id', $exchange->id)
                        ->where(function ($query) use ($quote) {
                            $query
                                ->where('name', 'like', '%' . $quote)
                                ->orWhere('symbol', 'like', '%' . $quote);
                        })
                        ->whereNot(function ($query) use ($syncedNames) {
                            $query
                                ->whereIn('name', $syncedNames)
                                ->orWhereIn('symbol', $syncedNames);
                        })
                        ->update([
                            'ranking' => null,
                        ]);
                }
            });

            $synced = $synced || $updated + $created > 0;
            $this->info("Updated {$exchange->name}: touched {$updated}, created {$created}, stale unranked {$stale}.");
        }

        $this->info('Done.');

        return $synced && !$failed ? self::SUCCESS : self::FAILURE;
    }

    protected function baseSymbolsForPairs(array $symbols, string $quoteAsset): array
    {
        $quoteAsset = strtoupper(trim($quoteAsset));
        $bases = [];

        foreach ($symbols as $symbol) {
            $symbol = strtoupper(trim((string) $symbol));
            $base = $this->baseSymbolFromPair($symbol, $quoteAsset);
            if ($base) {
                $bases[] = $base;
            }
        }

        return array_values(array_unique($bases));
    }

    protected function baseSymbolFromPair(string $symbol, string $quoteAsset): ?string
    {
        $symbol = strtoupper(trim($symbol));
        $quoteAsset = strtoupper(trim($quoteAsset));

        if ($symbol === '' || $quoteAsset === '' || !str_ends_with($symbol, $quoteAsset)) {
            return null;
        }

        $base = substr($symbol, 0, -strlen($quoteAsset));
        $base = strtoupper(trim((string) $base));

        return $base !== '' ? $base : null;
    }

    protected function sortSymbolsByMarketCapRank(array $symbols, string $quoteAsset, array $marketCapRanks): array
    {
        $quoteAsset = strtoupper(trim($quoteAsset));

        return collect($symbols)
            ->map(function ($symbol, $index) use ($quoteAsset, $marketCapRanks) {
                $normalized = strtoupper(trim((string) $symbol));
                $base = $this->baseSymbolFromPair($normalized, $quoteAsset);
                $rank = $base ? (int) ($marketCapRanks[$base] ?? 0) : 0;

                return [
                    'index' => (int) $index,
                    'symbol' => $normalized,
                    'rank' => $rank > 0 ? $rank : PHP_INT_MAX,
                ];
            })
            ->filter(fn (array $row) => $row['symbol'] !== '')
            ->sort(function (array $left, array $right) {
                if ($left['rank'] === $right['rank']) {
                    return $left['index'] <=> $right['index'];
                }

                return $left['rank'] <=> $right['rank'];
            })
            ->pluck('symbol')
            ->unique()
            ->values()
            ->all();
    }

    protected function fetchSymbolsWithFallback(
        string $driver,
        string $provider,
        int $limit,
        string $quote,
        bool &$coinGeckoTemporarilyUnavailable
    ): ?array
    {
        if ($provider === 'coingecko') {
            if ($coinGeckoTemporarilyUnavailable) {
                return $this->fetchSymbolsFromExchange($driver, $limit, $quote);
            }

            try {
                $symbols = $this->fetchSymbolsFromCoinGecko($driver, $limit, $quote);

                if ($symbols !== []) {
                    return $symbols;
                }

                $this->warn("CoinGecko returned no symbols for {$driver}. Falling back to exchange provider.");

                return $this->fetchSymbolsFromExchange($driver, $limit, $quote);
            } catch (\Throwable $e) {
                $this->warn("CoinGecko throttled/failed for {$driver}: {$e->getMessage()}");
                $this->warn("Falling back to exchange provider for {$driver}.");

                if ($this->isCoinGeckoRateLimitError($e)) {
                    $coinGeckoTemporarilyUnavailable = true;
                }

                try {
                    return $this->fetchSymbolsFromExchange($driver, $limit, $quote);
                } catch (\Throwable $fallback) {
                    $this->error("Failed fetching symbols for {$driver}: {$fallback->getMessage()}");

                    return null;
                }
            }
        }

        try {
            return $this->fetchSymbolsFromExchange($driver, $limit, $quote);
        } catch (\Throwable $e) {
            $this->error("Failed fetching symbols for {$driver}: {$e->getMessage()}");

            return null;
        }
    }

    protected function fetchSymbolsFromCoinGecko(string $driver, int $limit, string $quote): array
    {
        return match ($driver) {
            Exchange::DRIVER_BINANCE_SPOT => $this->coinGecko->topSpotSymbolsForExchange(['binance'], $limit, $quote),
            Exchange::DRIVER_BYBIT_SPOT => $this->coinGecko->topSpotSymbolsForExchange(['bybit'], $limit, $quote),
            Exchange::DRIVER_KUCOIN_SPOT => $this->coinGecko->topSpotSymbolsForExchange(['kucoin'], $limit, $quote),
            Exchange::DRIVER_BITGET_SPOT => $this->coinGecko->topSpotSymbolsForExchange(['bitget'], $limit, $quote),
            Exchange::DRIVER_OKX_SPOT => $this->coinGecko->topSpotSymbolsForExchange(['okx', 'okex'], $limit, $quote),
            Exchange::DRIVER_BINANCE_FUTURES => $this->coinGecko->topDerivativesSymbolsForExchange(['binance_futures'], $limit, $quote),
            Exchange::DRIVER_BYBIT_FUTURES => $this->coinGecko->topDerivativesSymbolsForExchange(['bybit'], $limit, $quote),
            Exchange::DRIVER_KUCOIN_FUTURES => $this->coinGecko->topDerivativesSymbolsForExchange(['kumex', 'kucoin_futures'], $limit, $quote),
            Exchange::DRIVER_BITGET_FUTURES => $this->coinGecko->topDerivativesSymbolsForExchange(['bitget_futures'], $limit, $quote),
            Exchange::DRIVER_OKX_FUTURES => $this->coinGecko->topDerivativesSymbolsForExchange(['okex_swap', 'okx'], $limit, $quote),
            default => [],
        };
    }

    protected function fetchSymbolsFromExchange(string $driver, int $limit, string $quote): array
    {
        return match ($driver) {
            Exchange::DRIVER_BINANCE_SPOT => $this->fetcher->topBinanceSpotSymbols($limit, $quote),
            Exchange::DRIVER_BINANCE_FUTURES => $this->fetcher->topBinanceFuturesSymbols($limit, $quote),
            Exchange::DRIVER_BYBIT_SPOT => $this->fetcher->topBybitSpotSymbols($limit, $quote),
            Exchange::DRIVER_BYBIT_FUTURES => $this->fetcher->topBybitFuturesSymbols($limit, $quote),
            Exchange::DRIVER_KUCOIN_SPOT => $this->fetcher->topKucoinSpotSymbols($limit, $quote),
            Exchange::DRIVER_KUCOIN_FUTURES => $this->fetcher->topKucoinFuturesSymbols($limit, $quote),
            Exchange::DRIVER_BITGET_SPOT => $this->fetcher->topBitgetSpotSymbols($limit, $quote),
            Exchange::DRIVER_BITGET_FUTURES => $this->fetcher->topBitgetFuturesSymbols($limit, $quote),
            Exchange::DRIVER_OKX_SPOT => $this->fetcher->topOkxSpotSymbols($limit, $quote),
            Exchange::DRIVER_OKX_FUTURES => $this->fetcher->topOkxFuturesSymbols($limit, $quote),
            default => [],
        };
    }

    protected function isCoinGeckoRateLimitError(\Throwable $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, '429')
            || str_contains($message, 'throttled')
            || str_contains($message, 'too many requests');
    }
}
