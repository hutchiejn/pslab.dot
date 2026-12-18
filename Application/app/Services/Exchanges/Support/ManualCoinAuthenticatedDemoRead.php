<?php

namespace App\Services\Exchanges\Support;

use App\Models\ExchangeApiKey;
use DomainException;
use Illuminate\Support\Facades\Http;

/** Single-attempt, authenticated, fixed-host DEMO GETs. No mutation or credential fallback. */
final class ManualCoinAuthenticatedDemoRead
{
    public static function http(): \Illuminate\Http\Client\Factory
    {
        if (app()->environment('testing')) {
            return Http::getFacadeRoot()->preventStrayRequests();
        }
        // A private factory has no event dispatcher or global logging middleware:
        // Telescope must never record signed URLs, credentials, or account bodies.
        return new \Illuminate\Http\Client\Factory();
    }

    public const HOSTS = [
        'bybit_futures' => 'https://api-demo.bybit.com',
        'bitget_futures' => 'https://api.bitget.com',
        'okx_futures' => 'https://openapi.okx.com',
    ];

    /** Narrow allowlist; the v3 path is a signed, read-only Bitget account diagnosis only. */
    public static function allowsReadPath(string $driver, string $path, array $params, bool $signed): bool
    {
        return preg_match('#^/(?:v5|api/v[25])/[A-Za-z0-9/_-]+$#D', $path) === 1
            || ($driver === 'bitget_futures' && $signed && $params === []
                && $path === '/api/v3/account/settings');
    }

    public function get(ExchangeApiKey $account, string $driver, string $path, array $params = [], bool $signed = true): array
    {
        if ($account->is_live !== false || $account->exchange?->driverKey() !== $driver || !isset(self::HOSTS[$driver])
            || !self::allowsReadPath($driver, $path, $params, $signed)) {
            throw new DomainException('Explicit supported DEMO account and native read endpoint required.');
        }
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $headers = ['Accept' => 'application/json'];
        // Shared-host venues require the simulation header even on public reads.
        if ($driver === 'bitget_futures') { $headers['paptrading'] = '1'; }
        if ($driver === 'okx_futures') { $headers['x-simulated-trading'] = '1'; }
        if ($signed) {
            $key = $account->key; $secret = $account->secret; $passphrase = $account->passphrase;
            foreach ([$key, $secret] as $value) {
                if (!$value || $value === 'INVALID_PAYLOAD' || preg_match('/[\r\n\x00]/', $value)) {
                    throw new DomainException('Valid dedicated DEMO credentials required.');
                }
            }
            $timestamp = (string) now()->getTimestampMs();
            $target = $path . ($query === '' ? '' : '?' . $query);
            if ($driver === 'bybit_futures') {
                $headers += ['X-BAPI-API-KEY' => $key, 'X-BAPI-TIMESTAMP' => $timestamp, 'X-BAPI-RECV-WINDOW' => '5000',
                    'X-BAPI-SIGN' => hash_hmac('sha256', $timestamp . $key . '5000' . $query, $secret)];
            } else {
                if (!$passphrase || $passphrase === 'INVALID_PAYLOAD' || preg_match('/[\r\n\x00]/', $passphrase)) {
                    throw new DomainException('A dedicated DEMO API passphrase is required.');
                }
                if ($driver === 'bitget_futures') {
                    $headers += ['ACCESS-KEY' => $key, 'ACCESS-TIMESTAMP' => $timestamp, 'ACCESS-PASSPHRASE' => $passphrase,
                        'ACCESS-SIGN' => base64_encode(hash_hmac('sha256', $timestamp . 'GET' . $target, $secret, true))];
                } else {
                    $iso = now()->utc()->format('Y-m-d\TH:i:s.v\Z');
                    $headers += ['OK-ACCESS-KEY' => $key, 'OK-ACCESS-TIMESTAMP' => $iso, 'OK-ACCESS-PASSPHRASE' => $passphrase,
                        'OK-ACCESS-SIGN' => base64_encode(hash_hmac('sha256', $iso . 'GET' . $target, $secret, true))];
                }
            }
        }
        try {
            $response = self::http()->withHeaders($headers)->withoutRedirecting()->timeout(8)->connectTimeout(3)
                ->withOptions(['verify' => true, 'proxy' => '', 'cookies' => false])
                ->get(self::HOSTS[$driver] . $path . ($query === '' ? '' : '?' . $query));
            if (!$response->successful() || strlen($response->body()) > 2097152) { throw new DomainException(); }
            $data = json_decode($response->body(), true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            if (!is_array($data)) { throw new DomainException(); }
            if ($driver === 'bybit_futures') {
                if (($data['retCode'] ?? null) !== 0 || !is_array($data['result'] ?? null)) { throw new DomainException(); }
                return $data['result'];
            }
            if (($data['code'] ?? null) !== ($driver === 'bitget_futures' ? '00000' : '0') || !is_array($data['data'] ?? null)) {
                throw new DomainException();
            }
            return $data['data'];
        } catch (\Throwable) {
            throw new DomainException('Authenticated DEMO evidence unavailable. No retry or accounting is authorized by this failure.');
        }
    }

    public static function identity(mixed $value): string
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[A-Za-z0-9_-]{1,96}$/D', (string) $value)) {
            throw new DomainException('Native exchange identity missing or malformed.');
        }
        return (string) $value;
    }

    public static function timestamp(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]{12}$/D', (string) $value)) {
            throw new DomainException('Native execution timestamp missing or malformed.');
        }
        return (int) $value;
    }
}
