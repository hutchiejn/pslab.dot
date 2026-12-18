<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\ExchangeCapabilityService;
use App\Services\Exchanges\ExchangeLabelService;
use App\Services\Exchanges\ExchangeOrderRulesService;
use PHPUnit\Framework\TestCase;

class ExchangeOrderRulesServiceTest extends TestCase
{
    public function test_format_quantity_uses_market_lot_size_and_drops_unsellable_dust(): void
    {
        $rules = $this->rules();
        $symbolInfo = [
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.00001000',
                    'maxQty' => '1000',
                    'stepSize' => '0.00001000',
                ],
            ],
        ];

        $this->assertSame('0', $rules->formatQuantity(0.00000967, $symbolInfo));
        $this->assertSame('0.00125', $rules->formatQuantity(0.00125999, $symbolInfo));
    }

    public function test_whole_lot_quantity_preserves_integer_trailing_zeroes(): void
    {
        $rules = $this->rules();
        $symbolInfo = ['filters' => [[
            'filterType' => 'MARKET_LOT_SIZE',
            'minQty' => '10',
            'maxQty' => '1000',
            'stepSize' => '10',
        ]]];

        $this->assertSame('100', $rules->formatQuantity(109.5, $symbolInfo));
    }

    public function test_format_price_uses_price_filter_tick_size(): void
    {
        $rules = $this->rules();
        $symbolInfo = [
            'filters' => [[
                'filterType' => 'PRICE_FILTER',
                'minPrice' => '0.10000000',
                'maxPrice' => '1000000.00000000',
                'tickSize' => '0.10000000',
            ]],
        ];

        $this->assertSame('49000.1', $rules->formatPrice(49000.12345678, $symbolInfo));
    }

    public function test_creation_minimum_notional_message_stays_exchange_rule_driven_for_spot(): void
    {
        $rules = $this->rules();
        $account = $this->accountFor('binance_spot', 'spot');

        $message = $rules->creationMinimumNotionalMessage([
            'symbol' => 'BTCUSDT',
            'order_size' => 25,
            'leverage' => 1,
        ], $account, 100);

        $this->assertSame(
            'Quote spend of 25 USDT is below Display Name minimum notional for BTCUSDT (100 USDT). Increase the bot investment before saving.',
            $message
        );
    }

    public function test_creation_minimum_notional_message_stays_exchange_rule_driven_for_futures(): void
    {
        $rules = $this->rules();
        $account = $this->accountFor('binance_futures', 'futures');

        $message = $rules->creationMinimumNotionalMessage([
            'symbol' => 'BTCUSDT',
            'order_size' => 50,
            'leverage' => 2,
        ], $account, 100);

        $this->assertSame(
            'Order size of 50 USDT is below Display Name minimum notional for BTCUSDT (100 USDT). Increase Initial Margin to at least 50 USDT or raise leverage before saving.',
            $message
        );
    }

    public function test_quantity_validation_message_uses_bot_exchange_label(): void
    {
        $rules = $this->rules();
        $bot = new Bot([
            'symbol' => 'BTCUSDT',
            'order_size' => 4,
            'leverage' => 1,
        ]);
        $bot->setRelation('exchangeApiKey', $this->accountFor('binance_spot', 'spot'));

        $message = $rules->quantityValidationMessage($bot, '75000', [
            'filters' => [
                [
                    'filterType' => 'LOT_SIZE',
                    'minQty' => '0.00001000',
                    'maxQty' => '9000.00000000',
                    'stepSize' => '0.00001000',
                ],
                [
                    'filterType' => 'NOTIONAL',
                    'minNotional' => '5.00000000',
                ],
            ],
        ], 0.00005);

        $this->assertSame(
            'Quote spend of 4 USDT is below Display Name min notional of 5 USDT for BTCUSDT. Increase the bot investment before retrying.',
            $message
        );
    }

    public function test_invalid_configured_notional_never_falls_back_to_a_ten_usdt_trade(): void
    {
        $bot = new Bot(['symbol' => 'AGTUSDT', 'order_size' => 0, 'leverage' => 10]);
        $rules = $this->rules();
        $symbolInfo = ['filters' => [[
            'filterType' => 'MARKET_LOT_SIZE',
            'minQty' => '1', 'maxQty' => '100000', 'stepSize' => '1',
        ]]];

        $this->assertSame('0', $rules->calculateOpenQuantity($bot, '0.02462', $symbolInfo));
    }

    public function test_fifteen_usdt_margin_at_ten_x_calculates_quantity_from_150_usdt_notional(): void
    {
        $bot = new Bot(['symbol' => 'AGTUSDT', 'order_size' => 150, 'leverage' => 10]);
        $rules = $this->rules();
        $symbolInfo = ['filters' => [[
            'filterType' => 'MARKET_LOT_SIZE',
            'minQty' => '1', 'maxQty' => '100000', 'stepSize' => '1',
        ]]];

        $quantity = $rules->calculateOpenQuantity($bot, '0.02462', $symbolInfo);
        $this->assertSame('6092', $quantity);
        $this->assertNull($rules->quantityValidationMessage($bot, '0.02462', $symbolInfo, (float) $quantity));
    }

    public function test_rounded_quantity_below_minimum_notional_is_rejected(): void
    {
        $bot = new Bot(['symbol' => 'BTCUSDT', 'order_size' => 5, 'leverage' => 1]);
        $bot->setRelation('exchangeApiKey', $this->accountFor('binance_spot', 'spot'));
        $rules = $this->rules();
        $symbolInfo = ['filters' => [
            ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '1', 'maxQty' => '10000', 'stepSize' => '1'],
            ['filterType' => 'MIN_NOTIONAL', 'minNotional' => '5'],
        ]];

        $quantity = $rules->calculateOpenQuantity($bot, '3', $symbolInfo);
        $this->assertSame('1', $quantity);
        $this->assertStringContainsString('Quote spend of 3 USDT',
            (string) $rules->quantityValidationMessage($bot, '3', $symbolInfo, (float) $quantity));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('coarseLotOrders')]
    public function test_coarse_lot_step_allows_rounded_orders_at_or_above_exchange_minimum(
        float $notional,
        string $price,
        string $step,
        string $quantity,
        string $minimum
    ): void
    {
        $bot = new Bot(['symbol' => 'ETHUSDT', 'order_size' => $notional, 'leverage' => 2]);
        $bot->setRelation('exchangeApiKey', $this->accountFor('binance_futures', 'futures'));
        $rules = $this->rules();
        $symbolInfo = ['filters' => [
            ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => $step, 'maxQty' => '1', 'stepSize' => $step],
            ['filterType' => 'MIN_NOTIONAL', 'minNotional' => $minimum],
        ]];

        $this->assertSame($quantity, $rules->calculateOpenQuantity($bot, $price, $symbolInfo));
        $this->assertNull($rules->quantityValidationMessage($bot, $price, $symbolInfo, (float) $quantity));

        $symbolInfo['filters'][0]['maxQty'] = $step;
        $this->assertStringContainsString('max size',
            (string) $rules->quantityValidationMessage($bot, $price, $symbolInfo, (float) $quantity));

        $symbolInfo['filters'][0]['minQty'] = '1';
        $this->assertStringContainsString('minimum size',
            (string) $rules->quantityValidationMessage($bot, $price, $symbolInfo, (float) $quantity));
    }

    public static function coarseLotOrders(): array
    {
        return [
            '61.7625 from 70 is above minimum' => [70, '2470.5', '0.005', '0.025', '5'],
            '164.8152 from 180 equals minimum' => [180, '2497.2', '0.011', '0.066', '164.8152'],
        ];
    }

    protected function rules(): ExchangeOrderRulesService
    {
        return new ExchangeOrderRulesService(new ExchangeCapabilityService(), new ExchangeLabelService());
    }

    protected function accountFor(string $driver, string $marketType): ExchangeApiKey
    {
        $account = new ExchangeApiKey();
        $account->setRelation('exchange', new Exchange([
            'name' => 'Display Name',
            'driver' => $driver,
            'vendor' => 'binance',
            'market_type' => $marketType,
        ]));

        return $account;
    }
}
