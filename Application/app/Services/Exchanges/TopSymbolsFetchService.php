<?php

namespace App\Services\Exchanges;

use Illuminate\Support\Facades\Http;

class TopSymbolsFetchService
{
    /**
     * Notes:
     * - Binance recommends `data-api.binance.vision` for public market data (no auth).
     * - Binance also provides redundancy via api1-api4 and api-gcp.
     * - Bybit can be region-restricted; `api.bytick.com` is a commonly used alternate base.
     */
    private const BINANCE_SPOT_TICKERS_CANDIDATES = [
        // Preferred for public market data
        'https://data-api.binance.vision/api/v3/ticker/24hr',
        // Primary + redundancy endpoints
        'https://api.binance.com/api/v3/ticker/24hr',
        'https://api1.binance.com/api/v3/ticker/24hr',
        'https://api2.binance.com/api/v3/ticker/24hr',
        'https://api3.binance.com/api/v3/ticker/24hr',
        'https://api4.binance.com/api/v3/ticker/24hr',
        'https://api-gcp.binance.com/api/v3/ticker/24hr',
    ];

    private const BINANCE_FUTURES_TICKERS_CANDIDATES = [
        'https://fapi.binance.com/fapi/v1/ticker/24hr',
        // Sometimes accessible even when the dedicated subdomain is blocked.
        'https://www.binance.com/fapi/v1/ticker/24hr',
        // Some networks block the fapi.* subdomain but allow api.*; Binance routes /fapi under api.* as well.
        'https://api.binance.com/fapi/v1/ticker/24hr',
        'https://api1.binance.com/fapi/v1/ticker/24hr',
        'https://api2.binance.com/fapi/v1/ticker/24hr',
        'https://api3.binance.com/fapi/v1/ticker/24hr',
        'https://api4.binance.com/fapi/v1/ticker/24hr',
        // Commonly reachable “data” endpoints for public market data in some environments.
        'https://data.binance.com/fapi/v1/ticker/24hr',
        'https://data-api.binance.vision/fapi/v1/ticker/24hr',
        // Redundancy endpoints are widely used by clients (not always documented on a single page).
        'https://fapi1.binance.com/fapi/v1/ticker/24hr',
        'https://fapi2.binance.com/fapi/v1/ticker/24hr',
        'https://fapi3.binance.com/fapi/v1/ticker/24hr',
    ];

    private const BYBIT_TICKERS_CANDIDATES = [
        'https://api.bybit.com/v5/market/tickers',
        'https://api.bytick.com/v5/market/tickers',
    ];

    private const BITGET_SPOT_TICKERS_CANDIDATES = [
        'https://api.bitget.com/api/v2/spot/market/tickers',
    ];

    private const BITGET_FUTURES_TICKERS_CANDIDATES = [
        'https://api.bitget.com/api/v2/mix/market/tickers',
    ];

    private const KUCOIN_SPOT_TICKERS_CANDIDATES = [
        'https://api.kucoin.com/api/v1/market/allTickers',
        'https://api.kucoin.tr/api/v1/market/allTickers',
    ];

    private const KUCOIN_FUTURES_CONTRACTS_CANDIDATES = [
        'https://api-futures.kucoin.com/api/v1/contracts/active',
    ];

    private const OKX_TICKERS_CANDIDATES = [
        'https://www.okx.com/api/v5/market/tickers',
        'https://my.okx.com/api/v5/market/tickers',
        'https://app.okx.com/api/v5/market/tickers',
    ];

    public function topBinanceSpotSymbols(int $limit = 300, string $quoteAsset = 'USDT'): array
    {
        return $this->topBinanceSymbols(self::BINANCE_SPOT_TICKERS_CANDIDATES, $limit, $quoteAsset);
    }

    public function topBinanceFuturesSymbols(int $limit = 300, string $quoteAsset = 'USDT'): array
    {
        return $this->topBinanceSymbols(self::BINANCE_FUTURES_TICKERS_CANDIDATES, $limit, $quoteAsset);
    }

    public function topBybitSpotSymbols(int $limit = 300, string $quoteAsset = 'USDT'): array
    {
        return $this->topBybitSymbols('spot', $limit, $quoteAsset);
    }

    public function topBybitFuturesSymbols(int $limit = 300, string $quoteAsset = 'USDT'): array
    {
        // Bybit USDT perpetuals are under category=linear.
        return $this->topBybitSymbols('linear', $limit, $quoteAsset);
    }

    public function topBitgetSpotSymbols(int $limit = 300, string $quoteAsset = 'USDT'): array
    {
        return $this->topBitgetSymbols(self::BITGET_SPOT_TICKERS_CANDIDATES, [], $limit, $quoteAsset);
    }

    public function topBitgetFuturesSymbols(int $limit = 300, string $quoteAsset = 'USDT'): array
    {
        return $this->topBitgetSymbols(self::BITGET_FUTURES_TICKERS_CANDIDATES, [
            'productType' => 'USDT-FUTURES',
        ], $limit, $quoteAsset);
    }

    public function topKucoinSpotSymbols(int $limit = 300, string $quoteAsset = 'USDT'): array
    {
        $quoteAsset = strtoupper(trim($quoteAsset));
        $json = $this->getJsonFromFirstOkCandidate(self::KUCOIN_SPOT_TICKERS_CANDIDATES, [], 'KuCoin spot tickers');

        if (!is_array($json) || (string) ($json['code'] ?? '') !== '200000') {
            throw new \RuntimeException('KuCoin spot tickers returned an unexpected response.');
        }

        $tickers = data_get($json, 'data.ticker');

        if (!is_array($tickers)) {
            throw new \RuntimeException('KuCoin spot tickers payload is missing data.ticker.');
        }

        $candidates = [];

        foreach ($tickers as $row) {
            if (!is_array($row)) {
                continue;
            }

            $symbol = $this->normalizeKucoinSymbol((string) ($row['symbolName'] ?? $row['symbol'] ?? ''));
            if ($symbol === null || !str_ends_with($symbol, $quoteAsset)) {
                continue;
            }

            $quoteVolume = $this->numericValue($row['volValue'] ?? null);
            if ($quoteVolume <= 0) {
                continue;
            }

            $candidates[] = [
                'symbol' => $symbol,
                'score' => $quoteVolume,
            ];
        }

        return $this->symbolsByScore($candidates, $limit);
    }

    public function topKucoinFuturesSymbols(int $limit = 300, string $quoteAsset = 'USDT'): array
    {
        $quoteAsset = strtoupper(trim($quoteAsset));
        $json = $this->getJsonFromFirstOkCandidate(self::KUCOIN_FUTURES_CONTRACTS_CANDIDATES, [], 'KuCoin futures contracts');

        if (!is_array($json) || (string) ($json['code'] ?? '') !== '200000') {
            throw new \RuntimeException('KuCoin futures contracts returned an unexpected response.');
        }

        $contracts = $json['data'] ?? null;

        if (!is_array($contracts)) {
            throw new \RuntimeException('KuCoin futures contracts payload is missing data.');
        }

        $candidates = [];

        foreach ($contracts as $row) {
            if (!is_array($row)) {
                continue;
            }

            $symbol = $this->normalizeKucoinFuturesSymbol($row, $quoteAsset);
            if ($symbol === null || !str_ends_with($symbol, $quoteAsset)) {
                continue;
            }

            if (strcasecmp((string) ($row['status'] ?? ''), 'Open') !== 0) {
                continue;
            }

            $quoteVolume = $this->numericValue($row['turnoverOf24h'] ?? null);
            if ($quoteVolume <= 0) {
                continue;
            }

            $candidates[] = [
                'symbol' => $symbol,
                'score' => $quoteVolume,
            ];
        }

        return $this->symbolsByScore($candidates, $limit);
    }

    public function topOkxSpotSymbols(int $limit = 300, string $quoteAsset = 'USDT'): array
    {
        return $this->topOkxSymbols('SPOT', $limit, $quoteAsset);
    }

    public function topOkxFuturesSymbols(int $limit = 300, string $quoteAsset = 'USDT'): array
    {
        return $this->topOkxSymbols('SWAP', $limit, $quoteAsset);
    }

    protected function topBinanceSymbols(array $urlCandidates, int $limit, string $quoteAsset): array
    {
        $quoteAsset = strtoupper(trim($quoteAsset));
        $payload = $this->getJsonFromFirstOkCandidate($urlCandidates, [], 'Binance tickers');

        if (!is_array($payload)) {
            throw new \RuntimeException('Binance tickers payload is not an array.');
        }

        $candidates = [];

        foreach ($payload as $row) {
            if (!is_array($row)) {
                continue;
            }

            $symbol = strtoupper(trim((string) ($row['symbol'] ?? '')));
            if ($symbol === '' || !str_ends_with($symbol, $quoteAsset)) {
                continue;
            }

            // Exclude common leveraged token patterns from spot top lists.
            if (preg_match('/(UP|DOWN|BULL|BEAR)' . preg_quote($quoteAsset, '/') . '$/i', $symbol) === 1) {
                continue;
            }

            $quoteVolume = (float) ($row['quoteVolume'] ?? 0);
            if ($quoteVolume <= 0) {
                continue;
            }

            $candidates[] = [
                'symbol' => $symbol,
                'score' => $quoteVolume,
            ];
        }

        return $this->symbolsByScore($candidates, $limit);
    }

    protected function topBitgetSymbols(array $urlCandidates, array $query, int $limit, string $quoteAsset): array
    {
        $quoteAsset = strtoupper(trim($quoteAsset));
        $json = $this->getJsonFromFirstOkCandidate($urlCandidates, $query, 'Bitget tickers');

        if (!is_array($json) || (string) ($json['code'] ?? '') !== '00000') {
            throw new \RuntimeException('Bitget tickers returned an unexpected response.');
        }

        $list = $json['data'] ?? null;

        if (!is_array($list)) {
            throw new \RuntimeException('Bitget tickers payload is missing data.');
        }

        $candidates = [];

        foreach ($list as $row) {
            if (!is_array($row)) {
                continue;
            }

            $symbol = strtoupper(trim((string) ($row['symbol'] ?? '')));
            if ($symbol === '' || !str_ends_with($symbol, $quoteAsset)) {
                continue;
            }

            $quoteVolume = $this->numericValue($row['usdtVolume'] ?? null);
            if ($quoteVolume <= 0) {
                $quoteVolume = $this->numericValue($row['quoteVolume'] ?? null);
            }

            if ($quoteVolume <= 0) {
                continue;
            }

            $candidates[] = [
                'symbol' => $symbol,
                'score' => $quoteVolume,
            ];
        }

        return $this->symbolsByScore($candidates, $limit);
    }

    protected function topBybitSymbols(string $category, int $limit, string $quoteAsset): array
    {
        $quoteAsset = strtoupper(trim($quoteAsset));
        $category = strtolower(trim($category));

        $json = $this->getJsonFromFirstOkCandidate(self::BYBIT_TICKERS_CANDIDATES, [
            'category' => $category,
        ], "Bybit tickers (category={$category})");

        if (!is_array($json)) {
            throw new \RuntimeException('Bybit tickers payload is not an object.');
        }

        if (($json['retCode'] ?? 0) !== 0) {
            $retMsg = (string) ($json['retMsg'] ?? 'Unknown error');
            throw new \RuntimeException('Bybit tickers returned retCode=' . (string) ($json['retCode'] ?? 'null') . ' retMsg=' . $retMsg);
        }

        $list = is_array($json) ? ($json['result']['list'] ?? null) : null;

        if (!is_array($list)) {
            throw new \RuntimeException('Bybit tickers payload is missing result.list.');
        }

        $candidates = [];

        foreach ($list as $row) {
            if (!is_array($row)) {
                continue;
            }

            $symbol = strtoupper(trim((string) ($row['symbol'] ?? '')));
            if ($symbol === '' || !str_ends_with($symbol, $quoteAsset)) {
                continue;
            }

            // Bybit docs use turnover24h (quote turnover) and volume24h (base volume).
            $turnover = (float) ($row['turnover24h'] ?? 0);
            if ($turnover <= 0) {
                continue;
            }

            $candidates[] = [
                'symbol' => $symbol,
                'score' => $turnover,
            ];
        }

        return $this->symbolsByScore($candidates, $limit);
    }

    protected function topOkxSymbols(string $instType, int $limit, string $quoteAsset): array
    {
        $instType = strtoupper(trim($instType));
        $quoteAsset = strtoupper(trim($quoteAsset));

        $json = $this->getJsonFromFirstOkCandidate(self::OKX_TICKERS_CANDIDATES, [
            'instType' => $instType,
        ], "OKX tickers (instType={$instType})");

        if (!is_array($json) || (string) ($json['code'] ?? '') !== '0') {
            throw new \RuntimeException('OKX tickers returned an unexpected response.');
        }

        $list = $json['data'] ?? null;

        if (!is_array($list)) {
            throw new \RuntimeException('OKX tickers payload is missing data.');
        }

        $candidates = [];

        foreach ($list as $row) {
            if (!is_array($row)) {
                continue;
            }

            $instId = strtoupper(trim((string) ($row['instId'] ?? '')));
            $symbol = $instType === 'SWAP'
                ? $this->normalizeOkxSwapSymbol($instId, $quoteAsset)
                : $this->normalizeOkxSpotSymbol($instId, $quoteAsset);

            if ($symbol === null) {
                continue;
            }

            $score = $this->numericValue($row['volCcy24h'] ?? null);

            if ($instType === 'SWAP') {
                // OKX swap volCcy24h is base volume; convert to approximate quote notional.
                $score = $score * max(0.0, $this->numericValue($row['last'] ?? null));
            }

            if ($score <= 0) {
                continue;
            }

            $candidates[] = [
                'symbol' => $symbol,
                'score' => $score,
            ];
        }

        return $this->symbolsByScore($candidates, $limit);
    }

    protected function symbolsByScore(array $candidates, int $limit): array
    {
        usort($candidates, fn (array $a, array $b) => $b['score'] <=> $a['score']);

        return array_slice(array_values(array_unique(array_map(fn (array $row) => $row['symbol'], $candidates))), 0, $limit);
    }

    protected function getJsonFromFirstOkCandidate(array $urlCandidates, array $query, string $label): mixed
    {
        $lastError = null;

        foreach ($urlCandidates as $url) {
            $url = trim((string) $url);
            if ($url === '') {
                continue;
            }

            try {
                // Public market-data endpoints should respond quickly; keep timeouts short
                // so blocked/filtered endpoints don't stall the whole sync command.
                $request = Http::timeout($this->requestTimeoutSecondsForUrl($url))
                    ->connectTimeout($this->connectTimeoutSecondsForUrl($url))
                    ->retry(1, 200)
                    ->acceptJson();

                $curlOptions = $this->publicDnsCurlOptions($url);
                if ($curlOptions !== []) {
                    $request = $request->withOptions([
                        'curl' => $curlOptions,
                    ]);
                }

                $response = $request->get($url, $query);

                if (!$response->ok()) {
                    $body = (string) $response->body();
                    $excerpt = trim(preg_replace('/\s+/', ' ', strip_tags($body)));
                    $excerpt = $excerpt !== '' ? substr($excerpt, 0, 160) : '';
                    $lastError = $excerpt !== ''
                        ? "HTTP {$response->status()}: {$excerpt}"
                        : "HTTP {$response->status()}";
                    continue;
                }

                return $response->json();
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                continue;
            }
        }

        $lastError = $lastError ? " (last error: {$lastError})" : '';

        throw new \RuntimeException($label . ' request failed for all candidate endpoints' . $lastError . '.');
    }

    protected function normalizeKucoinSymbol(string $symbol): ?string
    {
        $symbol = strtoupper(trim($symbol));

        if ($symbol === '') {
            return null;
        }

        $symbol = preg_replace('/[^A-Z0-9]/', '', $symbol);
        $symbol = strtoupper(trim((string) $symbol));

        return preg_match('/^[A-Z0-9]{2,30}$/', $symbol) === 1 ? $symbol : null;
    }

    protected function normalizeKucoinFuturesSymbol(array $row, string $quoteAsset): ?string
    {
        $quoteAsset = strtoupper(trim($quoteAsset));
        $base = strtoupper(trim((string) ($row['baseCurrency'] ?? '')));
        $quote = strtoupper(trim((string) ($row['quoteCurrency'] ?? $row['settleCurrency'] ?? '')));

        if ($base === 'XBT') {
            $base = 'BTC';
        }

        if ($base !== '' && $quote === $quoteAsset) {
            return $this->normalizePairSymbol($base, $quote);
        }

        $symbol = strtoupper(trim((string) ($row['symbol'] ?? '')));

        if ($symbol === '') {
            return null;
        }

        if (str_ends_with($symbol, 'M')) {
            $symbol = substr($symbol, 0, -1);
        }

        if (str_starts_with($symbol, 'XBT')) {
            $symbol = 'BTC' . substr($symbol, 3);
        }

        return $this->normalizeKucoinSymbol($symbol);
    }

    protected function normalizePairSymbol(string $base, string $target): ?string
    {
        $base = strtoupper(trim($base));
        $target = strtoupper(trim($target));

        if ($base === '' || $target === '') {
            return null;
        }

        $symbol = $base . $target;

        return preg_match('/^[A-Z0-9]{2,30}$/', $symbol) === 1 ? $symbol : null;
    }

    protected function normalizeOkxSpotSymbol(string $instId, string $quoteAsset): ?string
    {
        $instId = strtoupper(trim($instId));
        $parts = explode('-', $instId);

        if (count($parts) !== 2) {
            return null;
        }

        [$base, $quote] = $parts;

        if ($quote !== $quoteAsset) {
            return null;
        }

        return $this->normalizePairSymbol($base, $quote);
    }

    protected function normalizeOkxSwapSymbol(string $instId, string $quoteAsset): ?string
    {
        $instId = strtoupper(trim($instId));

        if (!str_ends_with($instId, '-SWAP')) {
            return null;
        }

        $pair = substr($instId, 0, -strlen('-SWAP'));
        $parts = explode('-', $pair);

        if (count($parts) !== 2) {
            return null;
        }

        [$base, $quote] = $parts;

        if ($quote !== $quoteAsset) {
            return null;
        }

        return $this->normalizePairSymbol($base, $quote);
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

    protected function publicDnsCurlOptions(string $url): array
    {
        if (!defined('CURLOPT_RESOLVE') || app()->runningUnitTests()) {
            return [];
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $port = (int) (parse_url($url, PHP_URL_PORT) ?: ($scheme === 'https' ? 443 : 80));

        if (!in_array($host, [
            'api.bitget.com',
            'api.kucoin.com',
            'api.kucoin.tr',
            'api-futures.kucoin.com',
            'www.okx.com',
            'my.okx.com',
            'app.okx.com',
        ], true)) {
            return [];
        }

        $ip = $this->resolveHostViaPublicDns($host);

        if (!$ip) {
            return [];
        }

        return [
            CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"],
        ];
    }

    protected function resolveHostViaPublicDns(string $host): ?string
    {
        $cacheKey = 'top-symbols-public-dns-ip-' . md5($host);

        try {
            $cached = cache()->get($cacheKey);
            if (is_string($cached) && filter_var($cached, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return $cached;
            }
        } catch (\Throwable $e) {
            //
        }

        foreach ($this->publicDnsProviders($host) as $provider) {
            try {
                $response = Http::timeout(5)
                    ->connectTimeout(3)
                    ->acceptJson()
                    ->withHeaders($provider['headers'])
                    ->get($provider['url'], $provider['query']);

                if (!$response->ok()) {
                    continue;
                }

                $ip = $this->firstIpv4Answer($response->json());

                if ($ip) {
                    try {
                        cache()->put($cacheKey, $ip, now()->addMinutes(5));
                    } catch (\Throwable $e) {
                        //
                    }

                    return $ip;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return null;
    }

    protected function requestTimeoutSecondsForUrl(string $url): int
    {
        return $this->isOkxUrl($url) ? 12 : 8;
    }

    protected function connectTimeoutSecondsForUrl(string $url): int
    {
        return $this->isOkxUrl($url) ? 6 : 4;
    }

    protected function isOkxUrl(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return in_array($host, ['www.okx.com', 'my.okx.com', 'app.okx.com'], true);
    }

    protected function publicDnsProviders(string $host): array
    {
        return [
            [
                'url' => 'https://cloudflare-dns.com/dns-query',
                'query' => [
                    'name' => $host,
                    'type' => 'A',
                ],
                'headers' => [
                    'Accept' => 'application/dns-json',
                ],
            ],
            [
                'url' => 'https://dns.google/resolve',
                'query' => [
                    'name' => $host,
                    'type' => 'A',
                ],
                'headers' => [
                    'Accept' => 'application/json',
                ],
            ],
        ];
    }

    protected function firstIpv4Answer(mixed $payload): ?string
    {
        if (!is_array($payload)) {
            return null;
        }

        foreach ($payload['Answer'] ?? [] as $answer) {
            $ip = $answer['data'] ?? null;

            if (($answer['type'] ?? null) === 1 && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return $ip;
            }
        }

        return null;
    }
}
