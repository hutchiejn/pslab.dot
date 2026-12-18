<?php

namespace App\Services\Exchanges\Binance\Adapters\Concerns;

use Illuminate\Support\Facades\Cache;

trait ResolvesBinanceHosts
{
    protected function withPublicDnsResolution(string $url, array $options = []): array
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $port = (int) (parse_url($url, PHP_URL_PORT) ?: ($scheme === 'https' ? 443 : 80));

        if ($host === '' || !$this->shouldResolveBinanceHost($host) || !defined('CURLOPT_RESOLVE')) {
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

        if ($host === '' || !$this->shouldResolveBinanceHost($host)) {
            return null;
        }

        $cacheKey = 'binance-public-dns-ip-' . md5($host);
        $cached = Cache::get($cacheKey);

        if (is_string($cached) && filter_var($cached, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $cached;
        }

        $resolvedIp = $this->lookupHostViaPublicDns($host);

        if ($resolvedIp) {
            Cache::put($cacheKey, $resolvedIp, now()->addMinutes(5));
        }

        return $resolvedIp;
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
        foreach ($payload['Answer'] ?? [] as $answer) {
            $ip = $answer['data'] ?? null;

            if (($answer['type'] ?? null) === 1 && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return $ip;
            }
        }

        return null;
    }

    protected function shouldResolveBinanceHost(string $host): bool
    {
        return in_array($host, [
            'api.binance.com',
            'demo-api.binance.com',
            'testnet.binance.vision',
            'fapi.binance.com',
            'demo-fapi.binance.com',
            'testnet.binancefuture.com',
        ], true);
    }
}
