<?php

namespace Tests\Unit\TradingBots;

use App\Services\TradingBots\BotManualCoinNativeOrderPayloadCompiler;
use DomainException;
use LogicException;
use PHPUnit\Framework\TestCase;

final class ManualCoinNativeOrderPayloadCompilerTest extends TestCase
{
    private function compile(string $driver, string $action = 'open_long', string $direction = 'long',
        string $side = 'buy', bool $reduceOnly = false, string $quantity = '0.0125',
        ?string $contracts = null, ?int $leverage = 4): array
    {
        return (new BotManualCoinNativeOrderPayloadCompiler())->compile(
            $driver, 'BTCUSDT', 'mc_A12-1', $action, $direction, $side,
            $reduceOnly, $quantity, $contracts, $leverage
        );
    }

    public function test_all_five_payloads_have_native_ids_and_never_enable_submission(): void
    {
        foreach (['binance_futures', 'bybit_futures', 'bitget_futures', 'okx_futures', 'kucoin_futures'] as $driver) {
            $result = $this->compile($driver, contracts: $driver === 'okx_futures' ? '0.125' : ($driver === 'kucoin_futures' ? '5' : null));
            self::assertSame($driver, $result['driver']);
            self::assertSame('POST', $result['method']);
            self::assertFalse($result['submission_enabled']);
            self::assertFalse($result['quantity_source_verified']);
            self::assertFalse($result['account_certified']);
            self::assertFalse($result['position_accounted']);
            self::assertSame(64, strlen($result['payload_digest']));
        }
    }

    public function test_binance_close_is_reduce_only_one_way_exact_base(): void
    {
        $p = $this->compile('binance_futures', 'close', 'long', 'sell', true);
        self::assertSame('true', $p['body']['reduceOnly']);
        self::assertSame('BOTH', $p['body']['positionSide']);
        self::assertSame('0.0125', $p['body']['quantity']);
        self::assertSame('mc_A12-1', $p['body']['newClientOrderId']);
    }

    public function test_binance_open_has_no_close_only_field(): void
    {
        self::assertArrayNotHasKey('reduceOnly', $this->compile('binance_futures')['body']);
    }

    public function test_bybit_one_way_market_order_exact_strings(): void
    {
        $body = $this->compile('bybit_futures', 'open_short', 'short', 'sell')['body'];
        self::assertSame(0, $body['positionIdx']);
        self::assertSame('Sell', $body['side']);
        self::assertSame('0.0125', $body['qty']);
        self::assertSame('linear', $body['category']);
    }

    public function test_bitget_one_way_reduce_only_does_not_set_hedge_trade_side(): void
    {
        $body = $this->compile('bitget_futures', 'close', 'short', 'buy', true)['body'];
        self::assertSame('YES', $body['reduceOnly']);
        self::assertArrayNotHasKey('tradeSide', $body);
        self::assertSame('0.0125', $body['size']);
        self::assertSame('USDT-FUTURES', $body['productType']);
    }

    public function test_okx_requires_its_own_exact_contract_quantity(): void
    {
        $body = $this->compile('okx_futures', 'close', 'long', 'sell', true, '0.0125', '0.125')['body'];
        self::assertSame('BTC-USDT-SWAP', $body['instId']);
        self::assertSame('0.125', $body['sz']);
        self::assertSame('net', $body['posSide']);
        self::assertTrue($body['reduceOnly']);
    }

    public function test_kucoin_whole_contracts_and_xbt_alias(): void
    {
        $body = $this->compile('kucoin_futures', contracts: '5')['body'];
        self::assertSame('XBTUSDTM', $body['symbol']);
        self::assertSame(5, $body['size']);
        self::assertSame('BOTH', $body['positionSide']);
        self::assertSame(4, $body['leverage']);
    }

    public function test_reverse_close_is_close_only_and_never_opens_opposite(): void
    {
        $p = $this->compile('okx_futures', 'reverse_close', 'short', 'buy', true, '0.0125', '0.125');
        self::assertTrue($p['body']['reduceOnly']);
        self::assertFalse($p['submission_enabled']);
    }

    public function test_wrong_side_must_fail(): void
    {
        $this->expectException(DomainException::class);
        $this->compile('bybit_futures', 'close', 'long', 'buy', true);
    }

    public function test_unsafe_open_reduce_only_must_fail(): void
    {
        $this->expectException(DomainException::class);
        $this->compile('binance_futures', reduceOnly: true);
    }

    public function test_wrong_exchange_or_spot_must_fail(): void
    {
        $this->expectException(DomainException::class);
        $this->compile('binance_spot');
    }

    public function test_native_contract_count_is_mandatory(): void
    {
        $this->expectException(DomainException::class);
        $this->compile('okx_futures');
    }

    public function test_base_quantity_venue_rejects_contract_units(): void
    {
        $this->expectException(DomainException::class);
        $this->compile('binance_futures', contracts: '1');
    }

    public function test_fractional_kucoin_contracts_fail_closed(): void
    {
        $this->expectException(DomainException::class);
        $this->compile('kucoin_futures', contracts: '2.5');
    }

    public function test_scientific_decimal_rejected(): void
    {
        $this->expectException(DomainException::class);
        $this->compile('binance_futures', quantity: '1e-3');
    }

    public function test_zero_size_rejected(): void
    {
        $this->expectException(DomainException::class);
        $this->compile('binance_futures', quantity: '0.00000000');
    }

    public function test_leverage_bounds_rejected(): void
    {
        $this->expectException(DomainException::class);
        $this->compile('kucoin_futures', contracts: '2', leverage: 0);
    }

    public function test_nonisolated_margin_rejected(): void
    {
        $this->expectException(DomainException::class);
        (new BotManualCoinNativeOrderPayloadCompiler())->compile(
            'binance_futures', 'BTCUSDT', 'id1', 'open_long', 'long', 'buy', false,
            '0.01', null, null, 'crossed'
        );
    }

    public function test_payload_digest_is_deterministic_and_changes_with_identity(): void
    {
        $service = new BotManualCoinNativeOrderPayloadCompiler();
        $one = $this->compile('binance_futures');
        self::assertSame($one['payload_digest'], $this->compile('binance_futures')['payload_digest']);
        $two = $service->compile('binance_futures', 'BTCUSDT', 'mc-other', 'open_long', 'long', 'buy', false, '0.0125');
        self::assertNotSame($one['payload_digest'], $two['payload_digest']);
    }

    public function test_submit_is_always_disabled_even_for_valid_payload(): void
    {
        $this->expectException(LogicException::class);
        (new BotManualCoinNativeOrderPayloadCompiler())->submit($this->compile('binance_futures'));
    }
}
