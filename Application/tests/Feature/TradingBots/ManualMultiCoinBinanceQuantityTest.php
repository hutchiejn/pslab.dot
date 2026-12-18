<?php

namespace Tests\Feature\TradingBots;

use App\Services\TradingBots\BotManualCoinBinanceQuantityService;
use DomainException;
use PHPUnit\Framework\TestCase;

/** Pure decimal/market-rule tests: no Laravel, DB or network required. */
class ManualMultiCoinBinanceQuantityTest extends TestCase
{
    private function market(string $step = '0.001'): array
    {
        return [
            'symbol' => 'BTCUSDT', 'status' => 'TRADING', 'quoteAsset' => 'USDT',
            'contractType' => 'PERPETUAL',
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'stepSize' => $step, 'minQty' => '0.001', 'maxQty' => '1000'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ];
    }

    private function qty(): BotManualCoinBinanceQuantityService
    {
        return new BotManualCoinBinanceQuantityService();
    }

    public function test_futures_open_rounds_down_to_market_step_without_floating_point(): void
    {
        $r = $this->qty()->calculate('BTCUSDT', 'open_long', 'long', '25', 5, '50000', $this->market(), null, '0');
        $this->assertSame('0.002', $r['quantity']);
        $this->assertSame('125', $r['requested_notional']);
        $this->assertFalse($r['reduce_only']);
    }

    public function test_precise_fractional_step_and_decimal_price(): void
    {
        $r = $this->qty()->calculate('BTCUSDT', 'open_short', 'short', '12.34567890', 3, '123.45678901', $this->market('0.00001'), null, '0');
        $this->assertMatchesRegularExpression('/^\d+(?:\.\d{1,8})?$/', $r['quantity']);
        $this->assertSame('123.45678901', $r['reference_price']);
        $this->assertSame('37.0370367', $r['requested_notional']);
    }

    public function test_open_refuses_exchange_exposure_even_for_other_side(): void
    {
        $this->expectException(DomainException::class);
        $this->qty()->calculate('BTCUSDT', 'open_long', 'long', '25', 5, '50000', $this->market(), null, '-1');
    }

    public function test_scale_in_requires_matching_signed_exposure(): void
    {
        $this->expectException(DomainException::class);
        $this->qty()->calculate('BTCUSDT', 'scale_in', 'short', '25', 5, '50000', $this->market(), null, '0.1');
    }

    public function test_close_uses_exact_position_qty_and_never_margin(): void
    {
        $r = $this->qty()->calculate('BTCUSDT', 'close', 'long', '25', 5, '50000', $this->market(), '0.123', '0.123');
        $this->assertSame('0.123', $r['quantity']);
        $this->assertTrue($r['reduce_only']);
    }

    public function test_close_rejects_fractional_market_step_instead_of_overclosing(): void
    {
        $this->expectException(DomainException::class);
        $this->qty()->calculate('BTCUSDT', 'close', 'long', '25', 5, '50000', $this->market(), '0.1234', '0.1234');
    }

    public function test_close_requires_exact_signed_exchange_exposure(): void
    {
        $this->expectException(DomainException::class);
        $this->qty()->calculate('BTCUSDT', 'reverse', 'short', '25', 5, '50000', $this->market(), '0.123', '0.122');
    }

    public function test_missing_market_lot_filter_fails_closed(): void
    {
        $market = $this->market();
        $market['filters'][0]['filterType'] = 'LOT_SIZE';
        $this->expectException(DomainException::class);
        $this->qty()->calculate('BTCUSDT', 'open_long', 'long', '25', 5, '50000', $market, null, '0');
    }

    public function test_wrong_market_or_contract_status_fails_closed(): void
    {
        $market = $this->market();
        $market['contractType'] = 'CURRENT_QUARTER';
        $this->expectException(DomainException::class);
        $this->qty()->calculate('BTCUSDT', 'open_long', 'long', '25', 5, '50000', $market, null, '0');
    }

    public function test_too_small_notional_after_rounding_is_rejected(): void
    {
        $this->expectException(DomainException::class);
        $this->qty()->calculate('BTCUSDT', 'open_long', 'long', '0.01', 1, '50000', $this->market(), null, '0');
    }

    public function test_precision_over_eight_decimals_rejected(): void
    {
        $this->expectException(DomainException::class);
        $this->qty()->calculate('BTCUSDT', 'open_long', 'long', '25.000000001', 5, '50000', $this->market(), null, '0');
    }

    public function test_large_leverage_overflow_fails_closed(): void
    {
        $this->expectException(DomainException::class);
        $this->qty()->calculate('BTCUSDT', 'open_long', 'long', '999999999', 125, '50000', $this->market(), null, '0');
    }
}
