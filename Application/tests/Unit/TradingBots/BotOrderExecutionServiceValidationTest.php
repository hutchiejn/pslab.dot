<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\ExchangeCapabilityService;
use App\Services\Exchanges\ExchangeLabelService;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeOrderRulesService;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\TradingBots\BotCopyTradeExecutionService;
use App\Services\TradingBots\BotMarginModeService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSensitiveDataRedactor;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\BotSlTpService;
use PHPUnit\Framework\TestCase;

class BotOrderExecutionServiceValidationTest extends TestCase
{
    public function test_quantity_validation_requires_symbol_rules(): void
    {
        $service = $this->service();

        $bot = new Bot([
            'symbol' => 'BTCUSDT',
            'order_size' => 25,
        ]);

        $message = $service->exposeQuantityValidationMessage($bot, '75000', [], 0.0);

        $this->assertSame('Unable to load exchange symbol rules for BTCUSDT.', $message);
    }

    public function test_quantity_validation_honors_spot_notional_filters(): void
    {
        $service = $this->service();
        $service->forceSpotBot(true);

        $bot = new Bot([
            'symbol' => 'BTCUSDT',
            'order_size' => 4,
        ]);
        $account = new ExchangeApiKey();
        $account->setRelation('exchange', new Exchange([
            'name' => 'Binance Spot',
            'driver' => 'binance_spot',
            'vendor' => 'binance',
            'market_type' => 'spot',
        ]));
        $bot->setRelation('exchangeApiKey', $account);

        $symbolInfo = [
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
        ];

        $message = $service->exposeQuantityValidationMessage($bot, '75000', $symbolInfo, 0.00005);

        $this->assertSame(
            'Quote spend of 4 USDT is below Binance Spot min notional of 5 USDT for BTCUSDT. Increase the bot investment before retrying.',
            $message
        );
    }

    private function service(): TestableBotOrderExecutionService
    {
        $manager = $this->createMock(ExchangeManager::class);
        $capabilities = new ExchangeCapabilityService();

        return new TestableBotOrderExecutionService(
            exchangeManager: $manager,
            settings: new BotSettingsService(),
            exchangeCapabilities: $capabilities,
            orderRules: new ExchangeOrderRulesService($capabilities, new ExchangeLabelService()),
            exchangeLabels: new ExchangeLabelService(),
            redactor: new BotSensitiveDataRedactor(),
            copyService: $this->createMock(BotCopyTradeExecutionService::class),
            slTpService: $this->createMock(BotSlTpService::class),
            marginModes: new BotMarginModeService($manager, $capabilities),
            exchangeSettings: $this->createMock(ExchangeSettingsService::class),
        );
    }
}

class TestableBotOrderExecutionService extends BotOrderExecutionService
{
    private bool $forcedSpotBot = false;

    public function forceSpotBot(bool $forcedSpotBot): void
    {
        $this->forcedSpotBot = $forcedSpotBot;
    }

    public function exposeQuantityValidationMessage(Bot $bot, string $price, array $symbolInfo, float $quantity): ?string
    {
        return $this->quantityValidationMessage($bot, $price, $symbolInfo, $quantity);
    }

    protected function isSpotBot(Bot $bot): bool
    {
        return $this->forcedSpotBot;
    }
}
