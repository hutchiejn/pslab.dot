<?php

namespace Tests\Unit\TradingBots;

use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\TradingBots\BotActivationService;
use App\Services\TradingBots\BotSymbolReservationService;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotActiveEditPositionSyncFastPathTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_activation_can_preserve_safety_checks_without_exchange_position_lookup(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');

        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $activatedAt = now()->subMinute()->startOfSecond();

        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'admin_activated_at' => $activatedAt,
            'symbol' => 'BTCUSDT',
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $service = new BotActivationService(
            $manager,
            app(BotSymbolReservationService::class),
            app(ExchangeSettingsService::class)
        );

        $activated = $service->activate(
            $bot,
            false,
            false
        );

        $this->assertSame(1, (int) $activated->status);
        $this->assertNotNull($activated->admin_activated_at);
        $this->assertSame(
            $activatedAt->format('Y-m-d H:i:s'),
            $activated->admin_activated_at->format('Y-m-d H:i:s')
        );
    }

    public function test_same_scope_active_edit_uses_activation_without_position_resync(): void
    {
        $creation = str_replace(
            "\r\n",
            "\n",
            file_get_contents(app_path('Services/TradingBots/BotCreationService.php'))
        );

        $activation = str_replace(
            "\r\n",
            "\n",
            file_get_contents(app_path('Services/TradingBots/BotActivationService.php'))
        );

        $this->assertStringContainsString(
            'return $this->activation->activate($bot, $reservationScopeChanged, $reservationScopeChanged);',
            $creation
        );

        $this->assertStringContainsString(
            'public function activate(Bot $bot, bool $enforceSymbolReservation = true, bool $syncExistingExchangePosition = true): Bot',
            $activation
        );

        $this->assertStringContainsString(
            'return DB::transaction(function () use ($bot, $enforceSymbolReservation, $syncExistingExchangePosition) {',
            $activation
        );

        $this->assertStringContainsString(
            'if ($syncExistingExchangePosition && !$bot->is_child_bot) {',
            $activation
        );
    }
}