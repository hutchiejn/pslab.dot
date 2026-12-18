<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinTarget;
use App\Services\TradingBots\BotManualCoinTargetService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ManualMultiCoinConfigurationTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('bot_manual_coin_targets');
        $this->bootMinimalTradingBotSchema();
        (require database_path('migrations/2026_10_26_170000_create_bot_manual_coin_targets_table.php'))->up();
    }

    public function test_one_bot_can_save_independent_coin_and_exchange_allocations_without_changing_webhook_symbol(): void
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange(['name' => 'Binance Futures']);
        foreach (['BTCUSDT', 'ETHUSDT', 'SOLUSDT'] as $symbol) {
            $this->createSymbol($exchange, $symbol);
        }
        $accountA = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT,ETHUSDT,SOLUSDT']);
        $accountB = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT,ETHUSDT,SOLUSDT']);
        $bot = $this->createBot($owner, $accountA);
        foreach ([$accountA, $accountB] as $account) {
            BotExecutionTarget::query()->create([
                'bot_id' => $bot->id, 'exchange_api_key_id' => $account->id,
                'investment_type' => 'Fixed', 'order_size' => 100, 'leverage' => 5, 'enabled' => true,
            ]);
        }

        $service = app(BotManualCoinTargetService::class);
        $btc = $service->create($bot, ['exchange_api_key_id' => $accountA->id, 'symbol' => 'btcusdt', 'margin_amount' => 25, 'leverage' => 5]);
        $eth = $service->create($bot, ['exchange_api_key_id' => $accountA->id, 'symbol' => 'ETHUSDT', 'margin_amount' => 60, 'leverage' => 10]);
        $otherExchangeBtc = $service->create($bot, ['exchange_api_key_id' => $accountB->id, 'symbol' => 'BTCUSDT', 'margin_amount' => 75, 'leverage' => 3]);

        $this->assertSame('BTCUSDT', $btc->symbol);
        $this->assertSame('ETHUSDT', $eth->symbol);
        $this->assertSame('25.00000000', $btc->margin_amount);
        $this->assertSame(10, $eth->leverage);
        $this->assertSame(3, $otherExchangeBtc->leverage);
        $this->assertCount(3, $bot->manualCoinTargets);
        $this->assertSame('BTCUSDT', $bot->fresh()->symbol);
        $this->assertSame(0, $bot->positions()->count());
        $this->assertSame(0, $bot->webhookEvents()->count());

        $service->update($bot, $eth, ['margin_amount' => 90, 'leverage' => 7, 'enabled' => false]);
        $this->assertSame('90.00000000', $eth->fresh()->margin_amount);
        $this->assertFalse($eth->fresh()->enabled);
        $service->delete($bot, $btc);
        $this->assertSame(2, BotManualCoinTarget::query()->where('bot_id', $bot->id)->count());
    }

    public function test_unselected_accounts_unavailable_symbols_and_duplicate_pairs_are_rejected(): void
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange(['name' => 'Binance Futures']);
        foreach (['BTCUSDT', 'ETHUSDT', 'SOLUSDT'] as $symbol) {
            $this->createSymbol($exchange, $symbol);
        }
        $account = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT,ETHUSDT']);
        $unselected = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'ETHUSDT']);
        $bot = $this->createBot($owner, $account);
        $service = app(BotManualCoinTargetService::class);

        foreach ([
            ['exchange_api_key_id' => $unselected->id, 'symbol' => 'ETHUSDT'],
            ['exchange_api_key_id' => $account->id, 'symbol' => 'SOLUSDT'],
        ] as $invalid) {
            try {
                $service->create($bot, [...$invalid, 'margin_amount' => 25, 'leverage' => 2]);
                $this->fail('Invalid account or symbol was accepted.');
            } catch (ValidationException $expected) {
                $this->assertNotEmpty($expected->errors());
            }
        }

        $data = ['exchange_api_key_id' => $account->id, 'symbol' => 'ETHUSDT', 'margin_amount' => 25, 'leverage' => 2];
        $service->create($bot, $data);
        $this->expectException(ValidationException::class);
        $service->create($bot, $data);
    }

    public function test_spot_leverage_is_one_and_copiers_cannot_manage_manual_allocations(): void
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange(['name' => 'Binance Spot', 'market_type' => 'spot']);
        $this->createSymbol($exchange, 'BTCUSDT');
        $account = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT']);
        $bot = $this->createBot($owner, $account);
        $service = app(BotManualCoinTargetService::class);

        $this->expectException(ValidationException::class);
        $service->create($bot, [
            'exchange_api_key_id' => $account->id, 'symbol' => 'BTCUSDT', 'margin_amount' => 10, 'leverage' => 10,
        ]);
    }

    public function test_child_cannot_save_manual_coin_allocations(): void
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $account = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT']);
        $child = $this->createBot($owner, $account, ['is_child_bot' => true]);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(BotManualCoinTargetService::class)->create($child, [
            'exchange_api_key_id' => $account->id, 'symbol' => 'BTCUSDT', 'margin_amount' => 10, 'leverage' => 1,
        ]);
    }

    public function test_manual_allocation_dropdown_only_contains_explicit_and_admin_enabled_account_symbols(): void
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange(['name' => 'Binance Futures']);
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT', false);
        $this->createSymbol($exchange, 'SOLUSDT');
        $selected = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT,ETHUSDT']);
        $blankLegacy = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => null]);
        $bot = $this->createBot($owner, $selected);
        foreach ([$selected, $blankLegacy] as $account) {
            BotExecutionTarget::query()->create([
                'bot_id' => $bot->id, 'exchange_api_key_id' => $account->id,
                'investment_type' => 'Fixed', 'order_size' => 25, 'leverage' => 1, 'enabled' => true,
            ]);
        }
        $service = app(BotManualCoinTargetService::class);
        $choices = $service->availableSymbolsForAccounts($service->eligibleAccounts($bot));
        $this->assertSame(['BTCUSDT'], $choices[$selected->id]);
        $this->assertSame([], $choices[$blankLegacy->id]);

        foreach ([[$selected, 'ETHUSDT'], [$selected, 'SOLUSDT'], [$blankLegacy, 'BTCUSDT']] as [$account, $symbol]) {
            try {
                $service->create($bot, [
                    'exchange_api_key_id' => $account->id,
                    'symbol' => $symbol, 'margin_amount' => 25, 'leverage' => 1,
                ]);
                $this->fail('Unapproved manual coin allocation was accepted.');
            } catch (ValidationException $expected) {
                $this->assertNotEmpty($expected->errors());
            }
        }
        // Explicitly selected + admin-enabled stays configurable.
        $created = $service->create($bot, [
            'exchange_api_key_id' => $selected->id, 'symbol' => 'BTCUSDT',
            'margin_amount' => 25, 'leverage' => 1,
        ]);
        $this->assertSame('BTCUSDT', $created->symbol);
    }

    public function test_bulk_create_is_atomic_rejects_duplicate_coins_and_preserves_webhook_symbol(): void
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange(['name' => 'Binance Futures']);
        foreach (['BTCUSDT', 'ETHUSDT', 'SOLUSDT'] as $symbol) {
            $this->createSymbol($exchange, $symbol);
        }
        $account = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT,ETHUSDT,SOLUSDT']);
        $bot = $this->createBot($owner, $account);
        $service = app(BotManualCoinTargetService::class);
        $data = ['exchange_api_key_id' => $account->id, 'margin_amount' => 35, 'leverage' => 4];
        $created = $service->bulkCreate($bot, $data, ['BTCUSDT', 'ETHUSDT']);
        $this->assertCount(2, $created);
        $this->assertSame('BTCUSDT', $bot->fresh()->symbol);
        $this->assertSame(0, $bot->positions()->count());
        $this->assertSame(0, $bot->webhookEvents()->count());

        try {
            $service->bulkCreate($bot, $data, ['SOLUSDT', 'BTCUSDT']);
            $this->fail('Bulk create incorrectly allowed duplicate symbol.');
        } catch (ValidationException $expected) {
            $this->assertNotEmpty($expected->errors());
        }
        $this->assertSame(2, $bot->manualCoinTargets()->count());
    }

    public function test_saved_allocation_can_be_disabled_after_admin_revokes_exchange_access(): void
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange(['name' => 'Binance Futures']);
        $this->createSymbol($exchange, 'BTCUSDT');
        $account = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT']);
        $bot = $this->createBot($owner, $account);
        $service = app(BotManualCoinTargetService::class);
        $saved = $service->create($bot, [
            'exchange_api_key_id' => $account->id, 'symbol' => 'BTCUSDT',
            'margin_amount' => 30, 'leverage' => 2,
        ]);
        $exchange->update(['is_visible' => false]);
        $this->assertCount(0, $service->eligibleAccounts($bot));
        $service->update($bot, $saved, [
            'margin_amount' => 30, 'leverage' => 2, 'enabled' => false,
        ]);
        $this->assertFalse($saved->fresh()->enabled);
        $this->assertSame(1, $bot->manualCoinTargets()->count());
    }

    public function test_new_configuration_never_routes_directly_to_orders_or_webhook(): void
    {
        $serviceSource = file_get_contents(app_path('Services/TradingBots/BotManualCoinTargetService.php'));
        $controllerSource = file_get_contents(app_path('Http/Controllers/User/BotManualCoinTargetController.php'));
        $show = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $routes = file_get_contents(base_path('routes/web.php'));

        foreach (['executeManualOpen(', 'execute(', 'dispatch(', 'OrderExecution', 'webhook_url'] as $unsafe) {
            $this->assertStringNotContainsString($unsafe, $serviceSource);
            $this->assertStringNotContainsString($unsafe, $controllerSource);
        }
        $manager = file_get_contents(resource_path('views/user/bots/manual-coins.blade.php'));
        $this->assertStringContainsString("@include('user.bots.partials.manual-coin-summary-card')", $show);
        $this->assertStringNotContainsString("@include('user.bots.partials.manual-coin-targets')", $show);
        $this->assertStringContainsString("@include('user.bots.partials.manual-coin-targets')", $manager);
        $this->assertStringContainsString("'BotManualCoinTargetController@store'", $routes);
        $this->assertStringContainsString("'BotController@openPosition'", $routes);
        $this->assertStringContainsString("'BotController@scaleIn'", $routes);
    }
    public function test_dedicated_manager_is_configuration_only_and_keeps_existing_webhook_routes(): void
    {
        $routes = file_get_contents(base_path('routes/web.php'));
        $controller = file_get_contents(app_path('Http/Controllers/User/BotManualCoinTargetController.php'));
        $show = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $manager = file_get_contents(resource_path('views/user/bots/partials/manual-coin-targets.blade.php'));

        $this->assertStringContainsString("'BotManualCoinTargetController@index'", $routes);
        $this->assertStringContainsString("name('manual-coins.index')", $routes);
        $this->assertStringContainsString("@include('user.bots.partials.manual-coin-summary-card')", $show);
        $this->assertStringNotContainsString("@include('user.bots.partials.manual-coin-targets')", $show);
        $this->assertStringContainsString('data-manual-coin-group', $manager);
        $this->assertStringContainsString('data-manual-coin-options', $manager);
        $this->assertStringContainsString("route('user.bots.manual-coins.index', \$bot)", $controller);
        $this->assertStringContainsString("'BotController@openPosition'", $routes);
        $this->assertStringContainsString("'BotController@scaleIn'", $routes);
    }

    public function test_manual_coin_feedback_uses_existing_toast_without_inline_success_banner(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/User/BotManualCoinTargetController.php'));
        $manager = file_get_contents(resource_path('views/user/bots/partials/manual-coin-targets.blade.php'));
        $globalScripts = file_get_contents(resource_path('views/global/scripts.blade.php'));

        // Each successful config action (single, bulk, update, remove) uses the same toast as the rest of PScriptLab.
        $this->assertSame(4, substr_count($controller, 'toastr()->success('));
        foreach ([
            'Manual coin allocation saved (configuration only).',
            'manual coin allocation(s) saved (configuration only).',
            'Manual coin allocation updated.',
            'Manual coin allocation deleted.',
        ] as $message) {
            $this->assertStringContainsString($message, $controller);
        }
        $this->assertStringContainsString('@toastrRender', $globalScripts);
        $this->assertStringNotContainsString('manual_coin_notice', $controller);
        $this->assertStringNotContainsString('manual_coin_notice', $manager);
        $this->assertStringNotContainsString('alert alert-success', $manager);
        // Validation feedback should remain accessible in the form.
        $this->assertStringContainsString('alert alert-danger', $manager);
    }
}
