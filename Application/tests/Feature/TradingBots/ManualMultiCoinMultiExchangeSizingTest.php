<?php

namespace Tests\Feature\TradingBots;

use App\Services\TradingBots\BotManualCoinBinanceQuantityService;
use App\Services\Exchanges\Support\ManualCoinFuturesMarketRules;
use App\Services\TradingBots\BotManualCoinMultiExchangeSizingService;
use DomainException;
use PHPUnit\Framework\TestCase;

/** Pure fixed-point conversion tests: no Laravel, DB or exchange API needed. */
class ManualMultiCoinMultiExchangeSizingTest extends TestCase
{
    private function service(): BotManualCoinMultiExchangeSizingService
    {
        return new BotManualCoinMultiExchangeSizingService(new BotManualCoinBinanceQuantityService(), new ManualCoinFuturesMarketRules());
    }

    private function lot(string $step = '0.001'): array
    {
        return [
            ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => $step],
            ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
        ];
    }

    private function metadata(string $exchange): array
    {
        return match ($exchange) {
            'binance' => ['symbol' => 'BTCUSDT', 'status' => 'TRADING', 'quoteAsset' => 'USDT', 'contractType' => 'PERPETUAL', 'filters' => $this->lot()],
            'bybit' => ['symbol' => 'BTCUSDT', 'status' => 'Trading', 'quoteCoin' => 'USDT', 'contractType' => 'LinearPerpetual', 'filters' => $this->lot()],
            'bitget' => ['symbol' => 'BTCUSDT', 'quoteAsset' => 'USDT', 'filters' => $this->lot()],
            'okx' => ['symbol' => 'BTCUSDT', 'quoteAsset' => 'USDT', 'okx_inst_id' => 'BTC-USDT-SWAP', 'okx_ct_val_ccy' => 'BTC', 'okx_ct_val' => '0.01', 'okx_lot_sz' => '0.1', 'okx_min_sz' => '0.1', 'okx_max_mkt_sz' => '10000', 'filters' => $this->lot()],
            'kucoin' => ['symbol' => 'BTCUSDT', 'quoteAsset' => 'USDT', 'kucoin_contract_symbol' => 'XBTUSDTM', 'kucoin_contract_multiplier' => '0.001', 'kucoin_contract_lot_size' => '1', 'kucoin_max_market_contracts' => '100000', 'filters' => [['filterType' => 'LOT_SIZE', 'minQty' => '0.001', 'stepSize' => '0.001', 'maxQty' => '100']]],
        };
    }

    public function test_five_exchanges_can_preview_same_base_quantity_without_authorizing_an_order(): void
    {
        foreach (['binance', 'bybit', 'bitget', 'okx', 'kucoin'] as $exchange) {
            $result = $this->service()->preview($exchange, 'BTCUSDT', 'open_long', 'long', '25', 5, '50000', $this->metadata($exchange), null, '0');
            $this->assertSame('0.002', $result['base_quantity']);
            $this->assertSame('base_asset', $result['adapter_quantity_unit']);
            $this->assertFalse($result['market_evidence_verified']);
            $this->assertFalse($result['submission_enabled']);
            $this->assertSame(0, $result['orders_submitted']);
        }
    }

    public function test_okx_exact_base_to_fractional_contract_count(): void
    {
        $result = $this->service()->preview('okx', 'BTCUSDT', 'open_long', 'long', '25', 5, '50000', $this->metadata('okx'), null, '0');
        $this->assertSame('0.2', $result['contract_quantity_for_audit']);
        $this->assertSame('0.001', $result['base_step']);
        $this->assertSame('0.002', $result['adapter_quantity']);
    }

    public function test_kucoin_whole_contract_count_and_xbt_alias(): void
    {
        $result = $this->service()->preview('kucoin', 'BTCUSDT', 'open_long', 'long', '25', 5, '50000', $this->metadata('kucoin'), null, '0');
        $this->assertSame('2', $result['contract_quantity_for_audit']);
        $this->assertSame('0.001', $result['contract_multiplier']);
        $this->assertNotEmpty($result['unverified_market_warnings']);
    }

    public function test_bitget_missing_trading_status_is_not_silently_certified(): void
    {
        $result = $this->service()->preview('bitget', 'BTCUSDT', 'open_long', 'long', '25', 5, '50000', $this->metadata('bitget'), null, '0');
        $this->assertNotEmpty($result['unverified_market_warnings']);
        $this->assertFalse($result['market_evidence_verified']);
    }

    public function test_close_long_is_sell_reduce_only_and_exact(): void
    {
        $result = $this->service()->preview('okx', 'BTCUSDT', 'close', 'long', '25', 5, '50000', $this->metadata('okx'), '0.123', '0.123');
        $this->assertSame('SELL', $result['side']);
        $this->assertTrue($result['reduce_only']);
        $this->assertSame('12.3', $result['contract_quantity_for_audit']);
    }

    public function test_close_short_is_buy_reduce_only_and_exact(): void
    {
        $result = $this->service()->preview('kucoin', 'BTCUSDT', 'close', 'short', '25', 5, '50000', $this->metadata('kucoin'), '0.123', '-0.123');
        $this->assertSame('BUY', $result['side']);
        $this->assertTrue($result['reduce_only']);
        $this->assertSame('123', $result['contract_quantity_for_audit']);
    }

    public function test_wrong_account_side_or_exposure_blocks_close(): void
    {
        $this->expectException(DomainException::class);
        $this->service()->preview('bybit', 'BTCUSDT', 'close', 'long', '25', 5, '50000', $this->metadata('bybit'), '0.123', '-0.123');
    }

    public function test_kucoin_close_cannot_round_partial_contract(): void
    {
        $this->expectException(DomainException::class);
        $this->service()->preview('kucoin', 'BTCUSDT', 'close', 'long', '25', 5, '50000', $this->metadata('kucoin'), '0.1234', '0.1234');
    }

    public function test_okx_contract_step_cannot_round_close(): void
    {
        $this->expectException(DomainException::class);
        $this->service()->preview('okx', 'BTCUSDT', 'close', 'long', '25', 5, '50000', $this->metadata('okx'), '0.1234', '0.1234');
    }

    public function test_wrong_okx_instrument_identity_blocks(): void
    {
        $market = $this->metadata('okx');
        $market['okx_inst_id'] = 'BTC-USDT-240929';
        $this->expectException(DomainException::class);
        $this->service()->preview('okx', 'BTCUSDT', 'open_long', 'long', '25', 5, '50000', $market, null, '0');
    }

    public function test_kucoin_wrong_contract_alias_blocks(): void
    {
        $market = $this->metadata('kucoin');
        $market['kucoin_contract_symbol'] = 'ETHUSDTM';
        $this->expectException(DomainException::class);
        $this->service()->preview('kucoin', 'BTCUSDT', 'open_long', 'long', '25', 5, '50000', $market, null, '0');
    }

    public function test_wrong_quote_asset_blocks(): void
    {
        $market = $this->metadata('bitget');
        $market['quoteAsset'] = 'USDC';
        $this->expectException(DomainException::class);
        $this->service()->preview('bitget', 'BTCUSDT', 'open_long', 'long', '25', 5, '50000', $market, null, '0');
    }

    public function test_non_perpetual_bybit_instrument_blocks(): void
    {
        $market = $this->metadata('bybit');
        $market['contractType'] = 'LinearFutures';
        $this->expectException(DomainException::class);
        $this->service()->preview('bybit', 'BTCUSDT', 'open_long', 'long', '25', 5, '50000', $market, null, '0');
    }

    public function test_missing_contract_multiplier_blocks(): void
    {
        $market = $this->metadata('kucoin');
        unset($market['kucoin_contract_multiplier']);
        $this->expectException(DomainException::class);
        $this->service()->preview('kucoin', 'BTCUSDT', 'open_long', 'long', '25', 5, '50000', $market, null, '0');
    }

    public function test_scale_in_wrong_exposure_is_rejected(): void
    {
        $this->expectException(DomainException::class);
        $this->service()->preview('bitget', 'BTCUSDT', 'scale_in', 'short', '25', 5, '50000', $this->metadata('bitget'), null, '0.1');
    }

    public function test_unknown_exchange_is_rejected(): void
    {
        $this->expectException(DomainException::class);
        $this->service()->preview('somewhere', 'BTCUSDT', 'open_long', 'long', '25', 5, '50000', [], null, '0');
    }

    public function test_contract_multiplier_precision_over_eight_decimals_blocks(): void
    {
        $market = $this->metadata('okx');
        $market['okx_ct_val'] = '0.000000001';
        $this->expectException(DomainException::class);
        $this->service()->preview('okx', 'BTCUSDT', 'open_long', 'long', '25', 5, '50000', $market, null, '0');
    }
}
