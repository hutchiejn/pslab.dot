<?php

namespace Tests\Unit\TradingBots;

use App\Services\Exchanges\Support\ManualCoinDemoPositionEvidenceAssessor;
use PHPUnit\Framework\TestCase;

final class ManualCoinDemoPositionEvidenceAssessorTest extends TestCase
{
    private ManualCoinDemoPositionEvidenceAssessor $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new ManualCoinDemoPositionEvidenceAssessor();
    }

    private function binanceRow(): array
    {
        return ['symbol' => 'BTCUSDT', 'positionSide' => 'BOTH', 'marginType' => 'isolated', 'leverage' => '5', 'positionAmt' => '0.120'];
    }

    public function test_binance_unique_one_way_long_has_observable_evidence_but_no_permission(): void
    {
        $row = $this->binanceRow();
        $r = $this->subject->inspect('binance', 'BTCUSDT', ['ok' => true, 'raw' => ['data' => [$row]], 'data' => $row]);
        $this->assertTrue($r['exchange_position_verified']);
        $this->assertSame('ONE_WAY', $r['position_mode']);
        $this->assertSame('ISOLATED', $r['margin_mode']);
        $this->assertSame('LONG', $r['exposure']);
        $this->assertTrue($r['leverage_reported']);
        $this->assertFalse($r['leverage_verified']);
        $this->assertFalse($r['account_permissions_verified']);
        $this->assertFalse($r['account_level_position_mode_verified']);
        $this->assertFalse($r['trade_authorized']);
    }

    public function test_binance_explicit_flat_row_is_distinct_from_missing_row(): void
    {
        $row = array_merge($this->binanceRow(), ['positionAmt' => '0']);
        $flat = $this->subject->inspect('binance', 'BTCUSDT', ['ok' => true, 'raw' => ['data' => [$row]]]);
        $missing = $this->subject->inspect('binance', 'BTCUSDT', ['ok' => true, 'raw' => ['data' => []], 'data' => ['positionAmt' => '0']]);
        $this->assertSame('FLAT', $flat['exposure']);
        $this->assertTrue($flat['exchange_position_verified']);
        $this->assertSame('UNKNOWN', $missing['exposure']);
        $this->assertFalse($missing['exchange_position_verified']);
    }

    public function test_binance_duplicate_symbol_rows_block_instead_of_using_first(): void
    {
        $row = $this->binanceRow();
        $r = $this->subject->inspect('binance', 'BTCUSDT', ['ok' => true, 'raw' => ['data' => [$row, $row]], 'data' => $row]);
        $this->assertFalse($r['unique_instrument_row_verified']);
        $this->assertFalse($r['exchange_position_verified']);
    }

    public function test_binance_hedge_row_never_proves_one_way(): void
    {
        $row = array_merge($this->binanceRow(), ['positionSide' => 'LONG']);
        $r = $this->subject->inspect('binance', 'BTCUSDT', ['ok' => true, 'raw' => ['data' => [$row]]]);
        $this->assertSame('HEDGE', $r['position_mode']);
        $this->assertFalse($r['exchange_position_verified']);
    }

    public function test_bybit_one_way_short_reports_direction_but_margin_stays_unknown(): void
    {
        $row = ['symbol' => 'BTCUSDT', 'positionIdx' => 0, 'size' => '0.01', 'side' => 'Sell', 'leverage' => '5', 'tradeMode' => 0];
        $r = $this->subject->inspect('bybit', 'BTCUSDT', ['ok' => true, 'raw' => ['data' => ['result' => ['list' => [$row], 'nextPageCursor' => '']]]]);
        $this->assertTrue($r['exchange_position_verified']);
        $this->assertSame('SHORT', $r['exposure']);
        $this->assertFalse($r['margin_mode_verified']);
        $this->assertFalse($r['trade_authorized']);
    }

    public function test_bybit_hedge_index_is_rejected(): void
    {
        $row = ['symbol' => 'BTCUSDT', 'positionIdx' => 2, 'size' => '1', 'side' => 'Sell', 'leverage' => '5'];
        $r = $this->subject->inspect('bybit', 'BTCUSDT', ['ok' => true, 'raw' => ['data' => ['result' => ['list' => [$row], 'nextPageCursor' => '']]]]);
        $this->assertSame('HEDGE', $r['position_mode']);
        $this->assertFalse($r['exchange_position_verified']);
    }

    public function test_bybit_pagination_never_certifies_first_row(): void
    {
        $row = ['symbol' => 'BTCUSDT', 'positionIdx' => 0, 'size' => '1', 'side' => 'Buy', 'leverage' => '5'];
        $r = $this->subject->inspect('bybit', 'BTCUSDT', ['ok' => true, 'raw' => ['data' => ['result' => ['list' => [$row], 'nextPageCursor' => 'NEXT']]]]);
        $this->assertFalse($r['exchange_position_verified']);
    }

    public function test_bitget_hold_side_is_not_account_position_mode(): void
    {
        $row = ['symbol' => 'BTCUSDT', 'holdSide' => 'long', 'total' => '1', 'marginMode' => 'isolated', 'leverage' => '10'];
        $r = $this->subject->inspect('bitget', 'BTCUSDT', ['ok' => true, 'raw' => ['data' => ['data' => [$row]]]]);
        $this->assertSame('UNKNOWN', $r['position_mode']);
        $this->assertFalse($r['exchange_position_verified']);
        $this->assertTrue($r['margin_mode_verified']);
    }

    public function test_okx_net_position_classifies_observed_long(): void
    {
        $row = ['instId' => 'BTC-USDT-SWAP', 'posSide' => 'net', 'mgnMode' => 'cross', 'lever' => '3', 'pos' => '0.5'];
        $r = $this->subject->inspect('okx', 'BTCUSDT', ['ok' => true, 'raw' => ['data' => ['data' => [$row]]]]);
        $this->assertTrue($r['exchange_position_verified']);
        $this->assertSame('LONG', $r['exposure']);
        $this->assertSame('CROSS', $r['margin_mode']);
    }

    public function test_okx_hedge_position_is_blocked(): void
    {
        $row = ['instId' => 'BTC-USDT-SWAP', 'posSide' => 'short', 'mgnMode' => 'cross', 'lever' => '3', 'pos' => '1'];
        $r = $this->subject->inspect('okx', 'BTCUSDT', ['ok' => true, 'raw' => ['data' => ['data' => [$row]]]]);
        $this->assertSame('HEDGE', $r['position_mode']);
        $this->assertFalse($r['exchange_position_verified']);
    }

    public function test_okx_empty_positions_response_is_unknown_not_verified_flat(): void
    {
        $r = $this->subject->inspect('okx', 'BTCUSDT', ['ok' => true, 'raw' => ['data' => ['data' => []]], 'data' => ['positionAmt' => '0']]);
        $this->assertFalse($r['exchange_position_verified']);
        $this->assertSame('UNKNOWN', $r['exposure']);
    }

    public function test_kucoin_xbt_contract_in_one_way_mode_is_recognized(): void
    {
        $row = ['symbol' => 'XBTUSDTM', 'positionSide' => 'BOTH', 'marginMode' => 'ISOLATED', 'leverage' => 5, 'currentQty' => -3];
        $r = $this->subject->inspect('kucoin', 'BTCUSDT', ['ok' => true, 'raw' => ['data' => ['data' => $row]]]);
        $this->assertTrue($r['exchange_position_verified']);
        $this->assertSame('SHORT', $r['exposure']);
    }

    public function test_kucoin_long_short_mode_cannot_be_adopted(): void
    {
        $row = ['symbol' => 'XBTUSDTM', 'positionSide' => 'LONG', 'marginMode' => 'ISOLATED', 'leverage' => 5, 'currentQty' => 3];
        $r = $this->subject->inspect('kucoin', 'BTCUSDT', ['ok' => true, 'raw' => ['data' => ['data' => $row]]]);
        $this->assertFalse($r['exchange_position_verified']);
    }

    public function test_kucoin_wrong_contract_alias_is_blocked(): void
    {
        $row = ['symbol' => 'ETHUSDTM', 'positionSide' => 'BOTH', 'marginMode' => 'ISOLATED', 'leverage' => 5, 'currentQty' => 3];
        $r = $this->subject->inspect('kucoin', 'BTCUSDT', ['ok' => true, 'raw' => ['data' => ['data' => $row]]]);
        $this->assertFalse($r['unique_instrument_row_verified']);
    }

    public function test_failed_or_incomplete_signed_data_does_not_prove_position(): void
    {
        foreach ([['ok' => false], ['ok' => true, 'data' => ['positionAmt' => '0']], ['ok' => true, 'raw' => ['data' => 'BAD']]] as $response) {
            $r = $this->subject->inspect('binance', 'BTCUSDT', $response);
            $this->assertFalse($r['exchange_position_verified']);
            $this->assertFalse($r['trade_authorized']);
        }
    }

    public function test_invalid_numeric_quantity_and_leverage_never_pass(): void
    {
        foreach (['NaN', '1e5', '-1e2', '1.1234567890123'] as $quantity) {
            $row = array_merge($this->binanceRow(), ['positionAmt' => $quantity, 'leverage' => '0']);
            $r = $this->subject->inspect('binance', 'BTCUSDT', ['ok' => true, 'raw' => ['data' => [$row]]]);
            $this->assertFalse($r['exchange_position_verified']);
            $this->assertFalse($r['leverage_reported']);
        }
    }
}
