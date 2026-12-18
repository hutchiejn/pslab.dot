<?php

namespace Tests\Feature\TradingBots;

use App\Services\Exchanges\Support\ManualCoinFuturesMarketRules;
use App\Services\TradingBots\BotManualCoinBinanceQuantityService;
use App\Services\TradingBots\BotManualCoinMultiExchangeSizingService;
use App\Services\Exchanges\Support\ManualCoinFuturesMetadataAssessor;
use PHPUnit\Framework\TestCase;

/** Pure offline snapshots. No DB, API, credentials, or exchange submission. */
class ManualMultiCoinFuturesMetadataAssessorTest extends TestCase
{
    private function inspector(): ManualCoinFuturesMetadataAssessor
    {
        return new ManualCoinFuturesMetadataAssessor(new ManualCoinFuturesMarketRules());
    }

    private function lot(): array
    {
        return [
            ['filterType' => 'MARKET_LOT_SIZE', 'stepSize' => '0.001', 'minQty' => '0.001', 'maxQty' => '1000'],
            ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
        ];
    }

    private function fixture(string $exchange): array
    {
        $base = ['symbol' => 'BTCUSDT', 'quoteAsset' => 'USDT', 'filters' => $this->lot()];
        return match ($exchange) {
            'binance' => array_merge($base, [
                'baseAsset' => 'BTC', 'marginAsset' => 'USDT', 'status' => 'TRADING', 'contractType' => 'PERPETUAL',
            ]),
            'bybit' => array_merge($base, [
                'baseCoin' => 'BTC', 'settleCoin' => 'USDT', 'quoteCoin' => 'USDT',
                'status' => 'Trading', 'contractType' => 'LinearPerpetual',
            ]),
            'bitget' => array_merge($base, [
                'baseAsset' => 'BTC', 'bitget_raw_quote_coin' => 'USDT',
                'bitget_symbol_status' => 'normal', 'bitget_symbol_type' => 'perpetual',
                'bitget_product_type' => 'USDT-FUTURES', 'bitget_support_margin_coins' => ['USDT'],
            ]),
            'okx' => array_merge($base, [
                'okx_inst_id' => 'BTC-USDT-SWAP', 'okx_ct_val_ccy' => 'BTC',
                'okx_ct_val' => '0.01', 'okx_lot_sz' => '0.1', 'okx_min_sz' => '0.1', 'okx_max_mkt_sz' => '1000',
                'okx_raw_quote_ccy' => 'USDT', 'okx_state' => 'live', 'okx_inst_type' => 'SWAP',
                'okx_ct_type' => 'linear', 'okx_settle_ccy' => 'USDT',
            ]),
            'kucoin' => array_merge($base, [
                'kucoin_contract_symbol' => 'XBTUSDTM', 'kucoin_contract_multiplier' => '0.001',
                'kucoin_contract_lot_size' => '1', 'kucoin_max_market_contracts' => '1000',
                'kucoin_status' => 'Open', 'kucoin_is_inverse' => false, 'kucoin_expire_date' => null,
                'kucoin_base_currency' => 'XBT', 'kucoin_settle_currency' => 'USDT',
                'filters' => [['filterType' => 'LOT_SIZE', 'stepSize' => '0.001', 'minQty' => '0.001', 'maxQty' => '1000']],
            ]),
        };
    }

    public function test_all_five_metadata_shapes_are_complete_but_never_executable(): void
    {
        foreach (['binance', 'bybit', 'bitget', 'okx', 'kucoin'] as $exchange) {
            $report = $this->inspector()->inspect($exchange, 'BTCUSDT', $this->fixture($exchange));
            $this->assertTrue($report['metadata_fields_complete'], $exchange . ': ' . json_encode($report['validation_failures']));
            $this->assertFalse($report['order_submission_authorized']);
            $this->assertFalse($report['market_freshness_verified']);
            $this->assertFalse($report['account_mode_verified']);
            $this->assertSame(0, $report['orders_submitted']);
        }
    }

    public function test_missing_bitget_status_blocks_even_when_market_rules_look_valid(): void
    {
        $m = $this->fixture('bitget'); unset($m['bitget_symbol_status']);
        $this->assertFalse($this->inspector()->inspect('bitget', 'BTCUSDT', $m)['metadata_fields_complete']);
    }

    public function test_bitget_maintenance_blocks(): void
    {
        $m = $this->fixture('bitget'); $m['bitget_symbol_status'] = 'maintain';
        $this->assertFalse($this->inspector()->inspect('bitget', 'BTCUSDT', $m)['metadata_fields_complete']);
    }

    public function test_bitget_delivery_contract_blocks(): void
    {
        $m = $this->fixture('bitget'); $m['bitget_symbol_type'] = 'delivery';
        $this->assertFalse($this->inspector()->inspect('bitget', 'BTCUSDT', $m)['metadata_fields_complete']);
    }

    public function test_bitget_usdc_margin_only_blocks(): void
    {
        $m = $this->fixture('bitget'); $m['bitget_support_margin_coins'] = ['USDC'];
        $this->assertFalse($this->inspector()->inspect('bitget', 'BTCUSDT', $m)['metadata_fields_complete']);
    }

    public function test_okx_post_only_blocks_market_order_metadata(): void
    {
        $m = $this->fixture('okx'); $m['okx_state'] = 'post_only';
        $this->assertFalse($this->inspector()->inspect('okx', 'BTCUSDT', $m)['metadata_fields_complete']);
    }

    public function test_okx_inverse_swap_blocks(): void
    {
        $m = $this->fixture('okx'); $m['okx_ct_type'] = 'inverse';
        $this->assertFalse($this->inspector()->inspect('okx', 'BTCUSDT', $m)['metadata_fields_complete']);
    }

    public function test_okx_wrong_settlement_blocks(): void
    {
        $m = $this->fixture('okx'); $m['okx_settle_ccy'] = 'USDC';
        $this->assertFalse($this->inspector()->inspect('okx', 'BTCUSDT', $m)['metadata_fields_complete']);
    }

    public function test_kucoin_closed_market_blocks(): void
    {
        $m = $this->fixture('kucoin'); $m['kucoin_status'] = 'Closed';
        $this->assertFalse($this->inspector()->inspect('kucoin', 'BTCUSDT', $m)['metadata_fields_complete']);
    }

    public function test_kucoin_inverse_contract_blocks(): void
    {
        $m = $this->fixture('kucoin'); $m['kucoin_is_inverse'] = true;
        $this->assertFalse($this->inspector()->inspect('kucoin', 'BTCUSDT', $m)['metadata_fields_complete']);
    }

    public function test_kucoin_expiring_contract_blocks(): void
    {
        $m = $this->fixture('kucoin'); $m['kucoin_expire_date'] = 1810000000000;
        $this->assertFalse($this->inspector()->inspect('kucoin', 'BTCUSDT', $m)['metadata_fields_complete']);
    }

    public function test_bybit_pending_open_blocks(): void
    {
        $m = $this->fixture('bybit'); $m['status'] = 'PendingOpen';
        $this->assertFalse($this->inspector()->inspect('bybit', 'BTCUSDT', $m)['metadata_fields_complete']);
    }

    public function test_binance_wrong_margin_asset_blocks(): void
    {
        $m = $this->fixture('binance'); $m['marginAsset'] = 'USDC';
        $this->assertFalse($this->inspector()->inspect('binance', 'BTCUSDT', $m)['metadata_fields_complete']);
    }

    public function test_zero_quantity_step_blocks(): void
    {
        $m = $this->fixture('binance'); $m['filters'][0]['stepSize'] = '0';
        $this->assertFalse($this->inspector()->inspect('binance', 'BTCUSDT', $m)['metadata_fields_complete']);
    }

    public function test_zero_notional_is_explicitly_unknown(): void
    {
        $m = $this->fixture('binance'); $m['filters'][1]['notional'] = '0';
        $report = $this->inspector()->inspect('binance', 'BTCUSDT', $m);
        $this->assertTrue($report['metadata_fields_complete']);
        $this->assertFalse($report['minimum_notional_documented']);
        $this->assertFalse($report['order_submission_authorized']);
    }

    public function test_snapshot_digest_is_key_order_independent_and_detects_drift(): void
    {
        $m = $this->fixture('binance');
        $hash = $this->inspector()->inspect('binance', 'BTCUSDT', $m)['snapshot_sha256'];
        $reordered = array_reverse($m, true);
        $this->assertSame($hash, $this->inspector()->inspect('binance', 'BTCUSDT', $reordered)['snapshot_sha256']);
        $m['filters'][0]['minQty'] = '0.002';
        $this->assertNotSame($hash, $this->inspector()->inspect('binance', 'BTCUSDT', $m)['snapshot_sha256']);
    }

    public function test_no_market_data_never_results_in_completion(): void
    {
        $report = $this->inspector()->inspect('kucoin', 'BTCUSDT', []);
        $this->assertFalse($report['metadata_fields_complete']);
        $this->assertNotEmpty($report['validation_failures']);
        $this->assertFalse($report['order_submission_authorized']);
    }
    public function test_existing_offline_preview_reports_but_never_trusts_metadata(): void
    {
        $rules = new ManualCoinFuturesMarketRules();
        $service = new BotManualCoinMultiExchangeSizingService(new BotManualCoinBinanceQuantityService(), $rules);
        $full = $service->preview('bitget', 'BTCUSDT', 'open_long', 'long', '25', 5, '50000', $this->fixture('bitget'), null, '0');
        $this->assertTrue($full['metadata_fields_complete']);
        $this->assertFalse($full['market_evidence_verified']);
        $this->assertFalse($full['submission_enabled']);
        $this->assertSame(0, $full['orders_submitted']);
        $partial = $this->fixture('bitget');
        unset($partial['bitget_symbol_status']);
        $preview = $service->preview('bitget', 'BTCUSDT', 'open_long', 'long', '25', 5, '50000', $partial, null, '0');
        $this->assertFalse($preview['metadata_fields_complete']);
        $this->assertNotEmpty($preview['metadata_validation_failures']);
        $this->assertFalse($preview['submission_enabled']);
    }
}
