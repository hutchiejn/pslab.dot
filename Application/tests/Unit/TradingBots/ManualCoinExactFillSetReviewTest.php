<?php

namespace Tests\Unit\TradingBots;

use App\Services\TradingBots\BotManualCoinExactFillSetReview;
use App\Services\TradingBots\BotManualCoinLinearAccountingMath;
use DomainException;
use PHPUnit\Framework\TestCase;

final class ManualCoinExactFillSetReviewTest extends TestCase
{
    private function calculator(): BotManualCoinExactFillSetReview
    {
        return new BotManualCoinExactFillSetReview(new BotManualCoinLinearAccountingMath());
    }

    private function scope(string $venue = 'binance_futures', string $action = 'open_long', string $direction = 'long'): array
    {
        return [
            'driver' => $venue, 'symbol' => 'BTCUSDT', 'client_order_id' => 'mc1234',
            'action' => $action, 'direction' => $direction,
            'side' => $action === 'close' ? ($direction === 'long' ? 'sell' : 'buy') : ($direction === 'long' ? 'buy' : 'sell'),
            'reduce_only' => $action === 'close',
        ];
    }

    private function bundle(string $venue = 'binance_futures', string $side = 'buy'): array
    {
        return [
            'driver' => $venue, 'symbol' => 'BTCUSDT', 'client_order_id' => 'mc1234',
            'side' => $side, 'exchange_order_id' => 'native-123', 'order_status' => 'FILLED',
            'instrument_unit' => 'BASE', 'settlement_currency' => 'USDT', 'market_type' => 'LINEAR_FUTURES',
            'order_filled_quantity_base' => '0.002',
            'prior_position_quantity_base' => '0', 'prior_entry_price_usdt' => '0',
            'allocated_entry_fee_usdt' => '0', 'funding_usdt' => '0',
            'trades' => [
                ['trade_id' => 'trade1', 'exchange_order_id' => 'native-123', 'symbol' => 'BTCUSDT', 'side' => $side, 'quantity_base' => '0.001', 'price_usdt' => '50000', 'fee_usdt' => '0.01', 'fee_currency' => 'USDT'],
                ['trade_id' => 'trade2', 'exchange_order_id' => 'native-123', 'symbol' => 'BTCUSDT', 'side' => $side, 'quantity_base' => '0.001', 'price_usdt' => '52000', 'fee_usdt' => '0.02', 'fee_currency' => 'USDT'],
            ],
        ];
    }

    public function test_all_five_venues_have_exact_multi_fill_review_without_booking(): void
    {
        foreach (['binance_futures','bybit_futures','bitget_futures','okx_futures','kucoin_futures'] as $driver) {
            $r = $this->calculator()->calculate($this->scope($driver), $this->bundle($driver));
            $this->assertSame('0.002', $r['quantity_base']);
            $this->assertSame('51000', $r['average_price_usdt']);
            $this->assertSame('0.03', $r['trade_fees_usdt']);
            $this->assertSame('0.002', $r['projected_position_quantity_base']);
            $this->assertNull($r['projected_net_pnl_usdt']);
            $this->assertFalse($r['evidence_authenticated']);
            $this->assertFalse($r['position_recorded']);
            $this->assertFalse($r['can_submit_or_retry']);
        }
    }

    public function test_short_full_close_requires_explicit_fees_and_funding(): void
    {
        $bundle = $this->bundle('okx_futures', 'buy');
        $bundle['order_filled_quantity_base'] = '1';
        $bundle['prior_position_quantity_base'] = '1';
        $bundle['prior_entry_price_usdt'] = '100';
        $bundle['allocated_entry_fee_usdt'] = '0.1';
        $bundle['funding_usdt'] = '-0.05';
        $bundle['trades'][0]['quantity_base'] = '0.5';
        $bundle['trades'][0]['price_usdt'] = '95';
        $bundle['trades'][0]['fee_usdt'] = '0.1';
        $bundle['trades'][1]['quantity_base'] = '0.5';
        $bundle['trades'][1]['price_usdt'] = '93';
        $bundle['trades'][1]['fee_usdt'] = '0.1';
        $r = $this->calculator()->calculate($this->scope('okx_futures', 'close', 'short'), $bundle);
        $this->assertSame('94', $r['average_price_usdt']);
        $this->assertSame('6', $r['projected_gross_pnl_usdt']);
        $this->assertSame('5.65', $r['projected_net_pnl_usdt']);
        $this->assertSame('0', $r['projected_position_quantity_base']);
        $this->assertFalse($r['pnl_booked']);
    }

    public function test_digest_is_stable_but_different_fill_changes_identity(): void
    {
        $scope = $this->scope();
        $bundle = $this->bundle();
        $a = $this->calculator()->calculate($scope, $bundle);
        $b = $this->calculator()->calculate($scope, $bundle);
        $this->assertSame($a['identity_digest'], $b['identity_digest']);
        $bundle['trades'][0]['fee_usdt'] = '0.02';
        $c = $this->calculator()->calculate($scope, $bundle);
        $this->assertNotSame($a['identity_digest'], $c['identity_digest']);
    }

    public function test_duplicate_native_trade_id_rejected(): void
    {
        $b = $this->bundle();
        $b['trades'][1]['trade_id'] = 'trade1';
        $this->expectException(DomainException::class);
        $this->calculator()->calculate($this->scope(), $b);
    }

    public function test_partial_fill_quantity_rejected(): void
    {
        $b = $this->bundle();
        $b['order_filled_quantity_base'] = '0.001';
        $this->expectException(DomainException::class);
        $this->calculator()->calculate($this->scope(), $b);
    }

    public function test_nonterminal_order_rejected(): void
    {
        $b = $this->bundle(); $b['order_status'] = 'PARTIALLY_FILLED';
        $this->expectException(DomainException::class);
        $this->calculator()->calculate($this->scope(), $b);
    }

    public function test_non_usdt_fee_rejected(): void
    {
        $b = $this->bundle(); $b['trades'][1]['fee_currency'] = 'BTC';
        $this->expectException(DomainException::class);
        $this->calculator()->calculate($this->scope(), $b);
    }

    public function test_missing_funding_rejected_even_when_zero_might_be_assumed(): void
    {
        $b = $this->bundle(); unset($b['funding_usdt']);
        $this->expectException(DomainException::class);
        $this->calculator()->calculate($this->scope(), $b);
    }

    public function test_wrong_order_identity_rejected(): void
    {
        $b = $this->bundle(); $b['trades'][0]['exchange_order_id'] = 'other';
        $this->expectException(DomainException::class);
        $this->calculator()->calculate($this->scope(), $b);
    }

    public function test_wrong_client_identity_rejected(): void
    {
        $b = $this->bundle(); $b['client_order_id'] = 'foreign';
        $this->expectException(DomainException::class);
        $this->calculator()->calculate($this->scope(), $b);
    }

    public function test_contract_unit_without_base_conversion_rejected(): void
    {
        $b = $this->bundle(); $b['instrument_unit'] = 'CONTRACT';
        $this->expectException(DomainException::class);
        $this->calculator()->calculate($this->scope(), $b);
    }

    public function test_scientific_notation_and_float_rejected(): void
    {
        $b = $this->bundle(); $b['trades'][0]['price_usdt'] = '5e4';
        $this->expectException(DomainException::class);
        $this->calculator()->calculate($this->scope(), $b);
    }

    public function test_full_close_rejects_underfilled_local_position(): void
    {
        $b = $this->bundle('bybit_futures', 'sell');
        $b['prior_position_quantity_base'] = '0.003';
        $b['prior_entry_price_usdt'] = '49000';
        $this->expectException(DomainException::class);
        $this->calculator()->calculate($this->scope('bybit_futures', 'close', 'long'), $b);
    }

    public function test_reverse_action_cannot_be_one_settlement(): void
    {
        $s = $this->scope(); $s['action'] = 'reverse';
        $this->expectException(DomainException::class);
        $this->calculator()->calculate($s, $this->bundle());
    }

    public function test_oversized_fill_set_rejected(): void
    {
        $b = $this->bundle(); $b['trades'] = array_fill(0, 129, $b['trades'][0]);
        $this->expectException(DomainException::class);
        $this->calculator()->calculate($this->scope(), $b);
    }
    public function test_scale_in_preserves_prior_weighted_basis_without_realized_profit(): void
    {
        $b = $this->bundle('bitget_futures');
        $b['prior_position_quantity_base'] = '0.002';
        $b['prior_entry_price_usdt'] = '49000';
        $r = $this->calculator()->calculate($this->scope('bitget_futures', 'scale_in'), $b);
        $this->assertSame('0.004', $r['projected_position_quantity_base']);
        $this->assertSame('50000', $r['projected_entry_usdt']);
        $this->assertNull($r['projected_net_pnl_usdt']);
    }

    public function test_negative_fee_is_not_silently_treated_as_rebate(): void
    {
        $b = $this->bundle();
        $b['trades'][0]['fee_usdt'] = '-0.01';
        $this->expectException(DomainException::class);
        $this->calculator()->calculate($this->scope(), $b);
    }

    public function test_fees_and_funding_are_not_allowed_to_claim_open_realized_pnl(): void
    {
        $b = $this->bundle();
        $b['funding_usdt'] = '-0.01';
        $this->expectException(DomainException::class);
        $this->calculator()->calculate($this->scope(), $b);
    }

}
