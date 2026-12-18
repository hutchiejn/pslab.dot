<?php

namespace Tests\Unit\TradingBots;

use App\Services\Exchanges\Support\NormalizedExchangeData;
use App\Services\TradingBots\SpotOrderAccountingService;
use Tests\TestCase;

class SpotOrderAccountingServiceTest extends TestCase
{
    public function test_base_asset_fee_reduces_received_quantity_without_reducing_quote_cost(): void
    {
        $service = new SpotOrderAccountingService();
        $order = NormalizedExchangeData::order(
            'FILLED',
            0.00128,
            77737.19,
            'order-1',
            'client-1',
            99.50360320,
            [['asset' => 'BTC', 'amount' => 0.00000128]]
        );

        $accounting = $service->buyAccounting('BTCUSDT', $order);

        $this->assertEqualsWithDelta(0.00128, $accounting['gross_filled_quantity'], 0.000000000001);
        $this->assertEqualsWithDelta(0.00000128, $accounting['base_fee'], 0.000000000001);
        $this->assertEqualsWithDelta(0.00127872, $accounting['net_base_quantity'], 0.000000000001);
        $this->assertEqualsWithDelta(99.50360320, $accounting['total_quote_cost'], 0.000000001);
    }

    public function test_quote_asset_fee_is_added_to_spot_buy_cost(): void
    {
        $service = new SpotOrderAccountingService();
        $order = NormalizedExchangeData::order(
            'FILLED',
            1,
            100,
            'order-2',
            'client-2',
            100,
            [['asset' => 'USDT', 'amount' => 0.10]]
        );

        $accounting = $service->buyAccounting('BTCUSDT', $order);

        $this->assertSame(1.0, $accounting['net_base_quantity']);
        $this->assertSame(0.1, $accounting['quote_fee']);
        $this->assertEqualsWithDelta(100.1, $accounting['total_quote_cost'], 0.00000001);
        $this->assertEqualsWithDelta(100.1, $accounting['effective_entry_price'], 0.00000001);
    }

    public function test_multiple_fee_rows_are_aggregated_per_asset_and_third_asset_is_preserved_only(): void
    {
        $service = new SpotOrderAccountingService();
        $order = NormalizedExchangeData::order(
            'FILLED',
            2,
            50,
            'order-3',
            'client-3',
            100,
            [
                ['asset' => 'BTC', 'amount' => 0.001],
                ['asset' => 'BTC', 'amount' => 0.002],
                ['asset' => 'USDT', 'amount' => 0.05],
                ['asset' => 'USDT', 'amount' => 0.03],
                ['asset' => 'BNB', 'amount' => 0.0002],
            ]
        );

        $accounting = $service->buyAccounting('BTCUSDT', $order);

        $this->assertEqualsWithDelta(0.003, $accounting['base_fee'], 0.000000000001);
        $this->assertEqualsWithDelta(0.08, $accounting['quote_fee'], 0.000000001);
        $this->assertEqualsWithDelta(1.997, $accounting['net_base_quantity'], 0.000000001);
        $this->assertEqualsWithDelta(100.08, $accounting['total_quote_cost'], 0.000000001);
        $this->assertCount(5, $accounting['fees']);
    }

    public function test_submission_fees_are_preserved_when_later_order_lookup_omits_them(): void
    {
        $service = new SpotOrderAccountingService();
        $submission = [
            'ok' => true,
            'data' => [
                'status' => 'FILLED',
                'executedQty' => '0.00128000',
                'cummulativeQuoteQty' => '99.50360320',
                'orderId' => '28566048296',
                'clientOrderId' => 'scale-client',
                'fills' => [[
                    'price' => '77737.19000000',
                    'qty' => '0.00128000',
                    'commission' => '0.00000128',
                    'commissionAsset' => 'BTC',
                ]],
            ],
        ];
        $lookup = [
            'ok' => true,
            'data' => [
                'status' => 'FILLED',
                'executedQty' => '0.00128000',
                'cummulativeQuoteQty' => '99.50360320',
                'orderId' => '28566048296',
                'clientOrderId' => 'scale-client',
            ],
        ];

        $merged = $service->mergedOrderData($submission, $lookup);
        $accounting = $service->buyAccounting('BTCUSDT', $merged);

        $this->assertTrue($service->hasAuthoritativeFeeEvidence($submission, $lookup));
        $this->assertCount(1, $merged['fees']);
        $this->assertEqualsWithDelta(0.00127872, $accounting['net_base_quantity'], 0.000000000001);
    }

    public function test_authoritative_fill_lookup_replaces_omitted_order_fee_rows_without_double_counting(): void
    {
        $service = new SpotOrderAccountingService();
        $submission = [
            'ok' => true,
            'data' => [
                'normalized_order' => NormalizedExchangeData::order('NEW', 0, null, 'order-5', 'client-5'),
            ],
        ];
        $lookup = [
            'ok' => true,
            'data' => [
                'normalized_order' => NormalizedExchangeData::order('FILLED', 2, 50, 'order-5', 'client-5', 100),
            ],
        ];
        $fillLookup = [
            'ok' => true,
            'status' => 'success',
            'data' => [
                'order_status' => 'FILLED',
                'exchange_order_id' => 'order-5',
                'client_order_id' => 'client-5',
                'executed_qty' => 2,
                'quote_qty' => 100,
                'price_exit' => 50,
                'trades' => [
                    ['price' => 50, 'qty' => 1, 'commission' => 0.001, 'commissionAsset' => 'BTC'],
                    ['price' => 50, 'qty' => 1, 'commission' => 0.001, 'commissionAsset' => 'BTC'],
                ],
            ],
        ];

        $merged = $service->mergedOrderData($submission, $lookup, $fillLookup);
        $accounting = $service->buyAccounting('BTCUSDT', $merged);

        $this->assertTrue($service->hasAuthoritativeFeeEvidence($submission, $lookup, $fillLookup));
        $this->assertCount(2, $merged['fees']);
        $this->assertEqualsWithDelta(0.002, $accounting['base_fee'], 0.000000000001);
        $this->assertEqualsWithDelta(1.998, $accounting['net_base_quantity'], 0.000000000001);
    }
}
