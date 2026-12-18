<?php

namespace App\Services\Exchanges\Bybit\Adapters\Concerns;

use App\Models\ExchangeApiKey;
use Illuminate\Support\Facades\Cache;

trait ResolvesBybitHosts
{
    private const BYBIT_TESTNET_BASE_URL = 'https://api-testnet.bybit.com';
    private const BYBIT_DEMO_BASE_URL = 'https://api-demo.bybit.com';

    protected function bybitSignedBaseUrls(ExchangeApiKey $account, string $exchangeName): array
    {
        $mode = $account->is_live ? 'live' : 'testnet';
        $configuredBaseUrl = rtrim($this->settings->baseUrlForExchangeName($exchangeName, $mode), '/');

        if ($account->is_live) {
            return array_values(array_filter([$configuredBaseUrl]));
        }

        $cachedBaseUrl = null;

        try {
            $cachedBaseUrl = Cache::get($this->bybitEndpointCacheKey($account, $exchangeName));
        } catch (\Throwable $e) {
            $cachedBaseUrl = null;
        }

        return collect([
            is_string($cachedBaseUrl) ? rtrim($cachedBaseUrl, '/') : null,
            $configuredBaseUrl,
            self::BYBIT_TESTNET_BASE_URL,
            self::BYBIT_DEMO_BASE_URL,
        ])->filter()->unique()->values()->all();
    }

    protected function rememberBybitSignedBaseUrl(ExchangeApiKey $account, string $exchangeName, string $baseUrl): void
    {
        if ($account->is_live) {
            return;
        }

        try {
            Cache::put(
                $this->bybitEndpointCacheKey($account, $exchangeName),
                rtrim($baseUrl, '/'),
                now()->addDays(30)
            );
        } catch (\Throwable $e) {
            // Cache may be unavailable in isolated tests; endpoint detection still succeeds for this request.
        }
    }

    protected function isBybitEndpointMismatchResponse(array $response): bool
    {
        return (int) ($response['http_status'] ?? 0) === 401
            || (int) data_get($response, 'data.retCode', 0) === 10003;
    }

    protected function bybitSandboxAuthenticationMessage(): string
    {
        return 'Bybit authentication failed after checking both official sandbox environments. '
            . 'Use Testnet / Demo for a key created on testnet or from mainnet Demo Trading, '
            . 'or choose Live for a production key. The key must be a system-generated HMAC key.';
    }

    protected function bybitEndpointCacheKey(ExchangeApiKey $account, string $exchangeName): string
    {
        return 'bybit-api-endpoint:' . hash('sha256', $exchangeName . '|' . (string) $account->key);
    }

    protected function withPublicDnsResolution(string $url, array $options = []): array
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $port = (int) (parse_url($url, PHP_URL_PORT) ?: ($scheme === 'https' ? 443 : 80));

        if ($host === '' || !$this->shouldResolveBybitHost($host) || !defined('CURLOPT_RESOLVE')) {
            return $options;
        }

        $ip = $this->resolveHostViaPublicDns($host);

        if (!$ip) {
            return $options;
        }

        $curlOptions = $options['curl'] ?? [];
        $curlOptions[CURLOPT_RESOLVE] = ["{$host}:{$port}:{$ip}"];
        $options['curl'] = $curlOptions;

        return $options;
    }

    protected function resolveHostViaPublicDns(?string $host): ?string
    {
        $host = strtolower(trim((string) $host));

        if ($host === '' || !$this->shouldResolveBybitHost($host)) {
            return null;
        }

        $cacheKey = 'bybit-public-dns-ip-' . md5($host);
        $cached = null;

        try {
            $cached = Cache::get($cacheKey);
        } catch (\Throwable $e) {
            $cached = null;
        }

        if (is_string($cached) && filter_var($cached, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $cached;
        }

        $resolvedIp = $this->lookupHostViaPublicDns($host);

        if ($resolvedIp) {
            try {
                Cache::put($cacheKey, $resolvedIp, now()->addMinutes(5));
            } catch (\Throwable $e) {
                // Cache may be unavailable in isolated unit tests; DNS pinning can still proceed.
            }
        }

        return $resolvedIp;
    }

    protected function resolveHostIpsViaPublicDns(?string $host): array
    {
        $host = strtolower(trim((string) $host));

        if ($host === '' || !$this->shouldResolveBybitHost($host)) {
            return [];
        }

        $ips = [];

        foreach ($this->publicDnsProviders($host) as $provider) {
            try {
                $response = $this->client->request('GET', $provider['url'], [
                    'query' => $provider['query'],
                    'headers' => $provider['headers'],
                    'timeout' => 5,
                    'connect_timeout' => 3,
                    'http_errors' => false,
                    'verify' => true,
                    'allow_redirects' => false,
                ]);

                if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
                    continue;
                }

                $payload = json_decode((string) $response->getBody(), true);

                if (!is_array($payload)) {
                    continue;
                }

                $ips = array_merge($ips, $this->ipv4Answers($payload));
            } catch (\Throwable $e) {
                continue;
            }
        }

        return array_values(array_unique($ips));
    }

    protected function lookupHostViaPublicDns(string $host): ?string
    {
        foreach ($this->publicDnsProviders($host) as $provider) {
            try {
                $response = $this->client->request('GET', $provider['url'], [
                    'query' => $provider['query'],
                    'headers' => $provider['headers'],
                    'timeout' => 5,
                    'connect_timeout' => 3,
                    'http_errors' => false,
                    'verify' => true,
                    'allow_redirects' => false,
                ]);

                if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
                    continue;
                }

                $payload = json_decode((string) $response->getBody(), true);

                if (!is_array($payload)) {
                    continue;
                }

                $ip = $this->firstIpv4Answer($payload);

                if ($ip) {
                    return $ip;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return null;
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

    protected function firstIpv4Answer(array $payload): ?string
    {
        return $this->ipv4Answers($payload)[0] ?? null;
    }

    protected function ipv4Answers(array $payload): array
    {
        $ips = [];

        foreach ($payload['Answer'] ?? [] as $answer) {
            $ip = $answer['data'] ?? null;

            if (($answer['type'] ?? null) === 1 && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $ips[] = $ip;
            }
        }

        return $ips;
    }

    protected function shouldResolveBybitHost(string $host): bool
    {
        return in_array($host, [
            'api.bybit.com',
            'api-demo.bybit.com',
            'api-testnet.bybit.com',
        ], true);
    }
}
