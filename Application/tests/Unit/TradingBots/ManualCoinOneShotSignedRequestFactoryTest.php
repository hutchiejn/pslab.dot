<?php

namespace Tests\Unit\TradingBots;

use App\Services\Exchanges\Support\ManualCoinOneShotSignedRequestFactory;
use App\Services\TradingBots\BotManualCoinNativeOrderPayloadCompiler;
use DomainException;
use PHPUnit\Framework\TestCase;

final class ManualCoinOneShotSignedRequestFactoryTest extends TestCase
{
    private const MS = '1700000000000';
    private const ISO = '2023-11-14T22:13:20.000Z';

    private function draft(string $driver): array
    {
        $contracts = match ($driver) {
            'okx_futures' => '0.125', 'kucoin_futures' => '5', default => null,
        };
        return (new BotManualCoinNativeOrderPayloadCompiler())->compile(
            $driver, 'BTCUSDT', 'mc_A12-1', 'open_long', 'long', 'buy', false,
            '0.0125', $contracts, 5
        );
    }

    private function sign(string $driver, ?string $host = null): array
    {
        $hosts = [
            'binance_futures' => 'https://testnet.binancefuture.com',
            'bybit_futures' => 'https://api-testnet.bybit.com',
            'bitget_futures' => 'https://api.bitget.com',
            'okx_futures' => 'https://openapi.okx.com',
            'kucoin_futures' => 'https://api-sandbox-futures.kucoin.com',
        ];
        return (new ManualCoinOneShotSignedRequestFactory())->sign(
            $this->draft($driver), $host ?? $hosts[$driver],
            'test-key', 'test-secret', 'test-passphrase', self::MS, self::ISO
        );
    }

    public function test_five_signed_requests_are_still_non_executable(): void
    {
        foreach (['binance_futures','bybit_futures','bitget_futures','okx_futures','kucoin_futures'] as $driver) {
            $request = $this->sign($driver);
            self::assertSame('POST', $request['method']);
            self::assertFalse($request['submission_enabled']);
            self::assertFalse($request['automatic_retry']);
            self::assertFalse($request['allow_redirects']);
            self::assertTrue($request['verify_tls']);
            self::assertStringContainsString('mc_A12-1', $request['body']);
        }
    }

    public function test_binance_hmac_signs_exact_form_body(): void
    {
        $r = $this->sign('binance_futures');
        [$unsigned, $signature] = explode('&signature=', $r['body']);
        self::assertSame(hash_hmac('sha256', $unsigned, 'test-secret'), $signature);
        self::assertSame('test-key', $r['headers']['X-MBX-APIKEY']);
        self::assertStringContainsString('recvWindow=5000', $unsigned);
    }

    public function test_bybit_signature_matches_body_bytes(): void
    {
        $r = $this->sign('bybit_futures');
        self::assertSame(hash_hmac('sha256', self::MS . 'test-key5000' . $r['body'], 'test-secret'), $r['headers']['X-BAPI-SIGN']);
        self::assertSame('2', $r['headers']['X-BAPI-SIGN-TYPE']);
    }

    public function test_bitget_demo_header_and_signature(): void
    {
        $r = $this->sign('bitget_futures');
        self::assertSame('1', $r['headers']['paptrading']);
        self::assertSame(base64_encode(hash_hmac('sha256', self::MS . 'POST' . '/api/v2/mix/order/place-order' . $r['body'], 'test-secret', true)), $r['headers']['ACCESS-SIGN']);
    }

    public function test_okx_demo_header_and_utc_signature(): void
    {
        $r = $this->sign('okx_futures');
        self::assertSame('1', $r['headers']['x-simulated-trading']);
        self::assertSame(base64_encode(hash_hmac('sha256', self::ISO . 'POST/api/v5/trade/order' . $r['body'], 'test-secret', true)), $r['headers']['OK-ACCESS-SIGN']);
    }

    public function test_kucoin_v2_hmac_and_whole_contracts(): void
    {
        $r = $this->sign('kucoin_futures');
        self::assertSame('2', $r['headers']['KC-API-KEY-VERSION']);
        self::assertSame(base64_encode(hash_hmac('sha256', 'test-passphrase', 'test-secret', true)), $r['headers']['KC-API-PASSPHRASE']);
        self::assertSame(5, json_decode($r['body'], true, 512, JSON_THROW_ON_ERROR)['size']);
    }

    public function test_production_host_is_never_accepted(): void
    {
        $this->expectException(DomainException::class);
        $this->sign('bybit_futures', 'https://api.bybit.com');
    }

    public function test_endpoint_url_with_embedded_credentials_is_rejected(): void
    {
        $this->expectException(DomainException::class);
        $this->sign('okx_futures', 'https://token@openapi.okx.com');
    }

    public function test_query_string_or_port_is_rejected(): void
    {
        $this->expectException(DomainException::class);
        $this->sign('kucoin_futures', 'https://api-sandbox-futures.kucoin.com:443/?x=1');
    }

    public function test_mutated_payload_digest_is_rejected(): void
    {
        $draft = $this->draft('binance_futures');
        $draft['body']['quantity'] = '500';
        $this->expectException(DomainException::class);
        (new ManualCoinOneShotSignedRequestFactory())->sign($draft, 'https://testnet.binancefuture.com', 'k', 's', null, self::MS);
    }

    public function test_missing_kucoin_passphrase_fails_closed(): void
    {
        $this->expectException(DomainException::class);
        (new ManualCoinOneShotSignedRequestFactory())->sign($this->draft('kucoin_futures'), 'https://api-sandbox-futures.kucoin.com', 'k', 's', null, self::MS);
    }

    public function test_okx_requires_utc_timestamp(): void
    {
        $this->expectException(DomainException::class);
        (new ManualCoinOneShotSignedRequestFactory())->sign($this->draft('okx_futures'), 'https://openapi.okx.com', 'k', 's', 'p', self::MS);
    }

    public function test_bad_timestamp_fails_closed(): void
    {
        $this->expectException(DomainException::class);
        (new ManualCoinOneShotSignedRequestFactory())->sign($this->draft('binance_futures'), 'https://testnet.binancefuture.com', 'k', 's', null, 'not-time');
    }

    public function test_draft_cannot_be_silently_upgraded_to_submittable(): void
    {
        $draft = $this->draft('bybit_futures');
        $draft['submission_enabled'] = true;
        $this->expectException(DomainException::class);
        (new ManualCoinOneShotSignedRequestFactory())->sign($draft, 'https://api-demo.bybit.com', 'k', 's', null, self::MS);
    }
}
