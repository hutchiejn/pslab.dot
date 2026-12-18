<?php

namespace App\Services\Exchanges;

use Illuminate\Support\Facades\Http;

class CoinGeckoTopSymbolsFetchService
{
    private const API_BASE = 'https://api.coingecko.com/api/v3';

    /**
     * Returns top symbols (e.g. BTCUSDT) from CoinGecko spot exchange tickers.
     *
     * CoinGecko paginates at 100 tickers/page; we keep paging until we collect enough
     * quote-asset matches, or hit a reasonable cap.
     */
    public function topSpotSymbolsForExchange(array $exchangeIdCandidates, int $limit = 300, string $quoteAsset = 'USDT'): array
    {
        $quoteAsset = strtoupper(trim($quoteAsset));
        $limit = max(1, (int) $limit);

        $lastError = null;

        foreach ($exchangeIdCandidates as $exchangeId) {
            $exchangeId = strtolower(trim((string) $exchangeId));
            if ($exchangeId === '') {
                continue;
            }

            try {
                return $this->topSpotSymbolsForExchangeId($exchangeId, $limit, $quoteAsset);
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                continue;
            }
        }

        $lastError = $lastError ? " (last error: {$lastError})" : '';
        throw new \RuntimeException('CoinGecko spot tickers request failed for all candidate exchange ids' . $lastError . '.');
    }

    public function topDerivativesSymbolsForExchange(array $derivativesExchangeIdCandidates, int $limit = 300, string $quoteAsset = 'USDT'): array
    {
        $quoteAsset = strtoupper(trim($quoteAsset));
        $limit = max(1, (int) $limit);

        $lastError = null;

        foreach ($derivativesExchangeIdCandidates as $exchangeId) {
            $exchangeId = strtolower(trim((string) $exchangeId));
            if ($exchangeId === '') {
                continue;
            }

            try {
                return $this->topDerivativesSymbolsForExchangeId($exchangeId, $limit, $quoteAsset);
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                continue;
            }
        }

        $lastError = $lastError ? " (last error: {$lastError})" : '';
        throw new \RuntimeException('CoinGecko derivatives tickers request failed for all candidate exchange ids' . $lastError . '.');
    }

    /**
     * Resolve CoinGecko image URLs for a list of base symbols (e.g. BTC, ETH).
     *
     * Uses `/coins/markets` lookup by `symbols`, which returns `image` URLs. CoinGecko
     * can return multiple assets with the same ticker; we pick the best candidate by:
     * 1) lowest market_cap_rank (highest rank)
     * 2) highest total_volume
     */
    public function logoUrlsForBaseSymbols(array $baseSymbols): array
    {
        $metadata = $this->coinMetadataForBaseSymbols($baseSymbols);

        $out = [];
        foreach ($metadata as $symbol => $meta) {
            if (!empty($meta['image']) && is_string($meta['image'])) {
                $out[$symbol] = $meta['image'];
            }
        }

        return $out;
    }

    /**
     * Resolve CoinGecko market-cap ranks for base symbols (e.g. BTC => 1).
     *
     * Unknown or unranked assets are omitted from the output.
     */
    public function marketCapRanksForBaseSymbols(array $baseSymbols): array
    {
        $metadata = $this->coinMetadataForBaseSymbols($baseSymbols);

        $out = [];
        foreach ($metadata as $symbol => $meta) {
            $rank = (int) ($meta['rank'] ?? 0);
            if ($rank > 0) {
                $out[$symbol] = $rank;
            }
        }

        return $out;
    }

    protected function coinMetadataForBaseSymbols(array $baseSymbols): array
    {
        $symbols = collect($baseSymbols)
            ->map(fn ($s) => strtoupper(trim((string) $s)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($symbols === []) {
            return [];
        }

        $results = [];

        foreach (array_chunk($symbols, 50) as $chunk) {
            $query = [
                'vs_currency' => 'usd',
                'symbols' => strtolower(implode(',', $chunk)),
                // Default include_tokens=top is fine; include_tokens=all is limited and can return noisy matches.
                'order' => 'market_cap_desc',
                'per_page' => 250,
                'page' => 1,
                'sparkline' => 'false',
            ];

            $json = $this->get('/coins/markets', $query);

            if (!is_array($json)) {
                continue;
            }

            foreach ($json as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $symbol = strtoupper(trim((string) ($row['symbol'] ?? '')));
                $image = trim((string) ($row['image'] ?? ''));

                if ($symbol === '' || $image === '') {
                    continue;
                }

                $rank = $this->numericValue($row['market_cap_rank'] ?? null);
                $volume = $this->numericValue($row['total_volume'] ?? null);

                $candidateScore = [
                    'rank' => $rank > 0 ? $rank : 999999,
                    'volume' => $volume,
                    'image' => $image,
                ];

                $existing = $results[$symbol] ?? null;

                if (!$existing) {
                    $results[$symbol] = $candidateScore;
                    continue;
                }

                $better = false;

                if (($candidateScore['rank'] ?? 999999) < ($existing['rank'] ?? 999999)) {
                    $better = true;
                } elseif (($candidateScore['rank'] ?? 999999) === ($existing['rank'] ?? 999999) && ($candidateScore['volume'] ?? 0) > ($existing['volume'] ?? 0)) {
                    $better = true;
                }

                if ($better) {
                    $results[$symbol] = $candidateScore;
                }
            }
        }

        return $results;
    }

    protected function topSpotSymbolsForExchangeId(string $exchangeId, int $limit, string $quoteAsset): array
    {
        $scores = [];
        $page = 1;
        $maxPages = 20; // 2,000 tickers max scanned

        while ($page <= $maxPages) {
            $json = $this->get("/exchanges/{$exchangeId}/tickers", [
                // Ensure stable pagination and prioritize the highest-volume tickers first.
                'order' => 'volume_desc',
                'page' => $page,
            ]);

            $tickers = is_array($json) ? ($json['tickers'] ?? null) : null;
            if (!is_array($tickers)) {
                throw new \RuntimeException("CoinGecko response missing tickers for exchange id [{$exchangeId}].");
            }

            if ($tickers === []) {
                break;
            }

            foreach ($tickers as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $base = strtoupper(trim((string) ($row['base'] ?? '')));
                $target = strtoupper(trim((string) ($row['target'] ?? '')));

                if ($base === '' || $target !== $quoteAsset) {
                    continue;
                }

                $volumeUsd = $this->numericValue($row['converted_volume']['usd'] ?? null);
                if ($volumeUsd <= 0) {
                    continue;
                }

                $symbol = $this->normalizePairSymbol($base, $target);
                if ($symbol === null) {
                    continue;
                }

                $scores[$symbol] = max($scores[$symbol] ?? 0, $volumeUsd);
            }

            if (count($scores) >= $limit) {
                // Since we request volume_desc, later pages are very likely lower volume.
                // Still, we keep one extra page to reduce “not enough USDT pairs” edge cases.
                if ($page >= (int) ceil(($limit / 100)) + 1) {
                    break;
                }
            }

            $page++;
        }

        return $this->topByScore($scores, $limit);
    }

    protected function topDerivativesSymbolsForExchangeId(string $exchangeId, int $limit, string $quoteAsset): array
    {
        $json = $this->get("/derivatives/exchanges/{$exchangeId}", [
            // Prefer including tickers; CoinGecko may omit unless requested.
            'include_tickers' => 'all',
        ]);

        $tickers = is_array($json) ? ($json['tickers'] ?? null) : null;
        if (!is_array($tickers)) {
            throw new \RuntimeException("CoinGecko response missing tickers for derivatives exchange id [{$exchangeId}].");
        }

        $scores = [];

        foreach ($tickers as $row) {
            if (!is_array($row)) {
                continue;
            }

            $target = strtoupper(trim((string) ($row['target'] ?? '')));
            if ($target !== $quoteAsset) {
                continue;
            }

            $contractType = strtolower(trim((string) ($row['contract_type'] ?? '')));
            if ($contractType !== '' && $contractType !== 'perpetual') {
                // Our bot futures integrations are USDT perpetual-focused.
                continue;
            }

            $volumeUsd = $this->numericValue($row['converted_volume']['usd'] ?? null);
            if ($volumeUsd <= 0) {
                // Fallback: some responses expose h24_volume as a numeric value.
                $volumeUsd = $this->numericValue($row['h24_volume'] ?? null);
            }

            if ($volumeUsd <= 0) {
                continue;
            }

            $symbol = $this->normalizeDerivativeSymbol($row, $quoteAsset);
            if ($symbol === null) {
                continue;
            }

            $scores[$symbol] = max($scores[$symbol] ?? 0, $volumeUsd);
        }

        return $this->topByScore($scores, $limit);
    }

    protected function topByScore(array $scores, int $limit): array
    {
        arsort($scores, SORT_NUMERIC);

        return array_slice(array_keys($scores), 0, $limit);
    }

    protected function normalizePairSymbol(string $base, string $target): ?string
    {
        $base = strtoupper(trim($base));
        $target = strtoupper(trim($target));

        if ($base === '' || $target === '') {
            return null;
        }

        // Keep the output consistent with current DB symbol naming (e.g. BTCUSDT).
        $symbol = $base . $target;

        return preg_match('/^[A-Z0-9]{2,30}$/', $symbol) === 1 ? $symbol : null;
    }

    protected function normalizeDerivativeSymbol(array $row, string $quoteAsset): ?string
    {
        $quoteAsset = strtoupper(trim($quoteAsset));

        $symbol = strtoupper(trim((string) ($row['symbol'] ?? '')));
        if ($symbol !== '') {
            // If already in exchange-native format (e.g. BTCUSDT), keep it.
            if (preg_match('/^[A-Z0-9]{2,30}$/', $symbol) === 1 && str_ends_with($symbol, $quoteAsset)) {
                return $symbol;
            }

            // Strip common separators (e.g. BTC-PERPUSDT, BTCUSDT_PERP).
            $stripped = preg_replace('/[^A-Z0-9]/', '', $symbol);
            $stripped = strtoupper(trim((string) $stripped));
            if ($stripped !== '' && preg_match('/^[A-Z0-9]{2,30}$/', $stripped) === 1 && str_ends_with($stripped, $quoteAsset)) {
                return $stripped;
            }
        }

        $base = strtoupper(trim((string) ($row['base'] ?? '')));
        $target = strtoupper(trim((string) ($row['target'] ?? '')));

        return $this->normalizePairSymbol($base, $target);
    }

    protected function numericValue(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (is_string($value)) {
            $value = trim($value);
            return is_numeric($value) ? (float) $value : 0.0;
        }

        return 0.0;
    }

    protected function get(string $path, array $query = []): mixed
    {
        $key = (string) config('services.coingecko.demo_api_key');
        $key = trim($key);

        if ($key === '') {
            throw new \RuntimeException('Missing CoinGecko API key. Set COINGECKO_DEMO_API_KEY in your environment.');
        }

        $url = rtrim(self::API_BASE, '/') . '/' . ltrim($path, '/');

        $response = Http::timeout(20)
            ->connectTimeout(10)
            ->retry(
                3,
                function (int $attempt) {
                    return min(3000, 400 * $attempt);
                }
            )
            ->acceptJson()
            ->withHeaders([
                'x-cg-demo-api-key' => $key,
            ])
            ->get($url, $query);

        if (!$response->ok()) {
            $body = (string) $response->body();
            $excerpt = trim(preg_replace('/\s+/', ' ', strip_tags($body)));
            $excerpt = $excerpt !== '' ? substr($excerpt, 0, 200) : '';
            $msg = $excerpt !== '' ? "HTTP {$response->status()}: {$excerpt}" : "HTTP {$response->status()}";

            throw new \RuntimeException("CoinGecko request failed ({$msg}).");
        }

        return $response->json();
    }
}
