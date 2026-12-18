<?php

namespace Tests\Feature\TradingBots;

use App\Jobs\PropagateParentAction;
use App\Jobs\ExecuteChildBotAction;
use App\Http\Controllers\User\BotController;
use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Models\BotPositionPnl;
use App\Models\BotShare;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\TradingBots\BotClosedPnlHistoryService;
use App\Services\TradingBots\BotCompoundingMarginHistoryService;
use App\Services\TradingBots\BotDetailSnapshotService;
use App\Services\TradingBots\BotInitialMarginHistoryService;
use App\Services\TradingBots\BotLeverageHistoryService;
use App\Services\TradingBots\BotListService;
use App\Services\TradingBots\BotCopierDisplayService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotPerformanceBreakdownService;
use App\Services\TradingBots\BotScheduledActionService;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\BotShareService;
use App\Services\TradingBots\BotTradingDaysService;
use App\Services\TradingBots\SymbolService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class UserBotLifecycleControllerTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
        $this->mockExchangePositionLookup(['data' => ['positionAmt' => 0]]);
    }

    public function test_user_store_enables_the_bot_immediately_and_marks_it_ready_for_trading_alerts(): void
    {
        $acceptedAt = now()->startOfSecond();
        $this->travelTo($acceptedAt);
        config(['trading_bots.trusted_proxies' => null]);
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $response = $this
            ->actingAs($user)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.27', 'HTTP_X_FORWARDED_FOR' => '198.51.100.16'])
            ->post(route('user.bots.store'), [
                'bot_terms_accepted' => '1',
                'bot_terms_revision' => \App\Services\TradingBots\BotTermsAcceptance::currentRevision(),
                'bot_terms_accepted_at' => '2001-01-01 00:00:00',
                'bot_terms_accepted_ip' => '198.51.100.22',
                'exchange_api_key_id' => $account->id,
                'symbol' => 'BTCUSDT',
                'name' => 'User Draft Bot',
                'description' => 'Created from controller',
                'bot_type' => 'oneway',
                'investment_type' => 'Fixed',
                'investment_value' => 100,
                'order_size' => 1000,
                'leverage' => 10,
                'margin_mode' => 'isolated',
                'status' => 'active',
            ]);

        $bot = Bot::query()->latest('id')->firstOrFail();

        $response->assertRedirect(route('user.bots.show', $bot));
        $this->assertSame($acceptedAt->toDateTimeString(), $bot->bot_terms_accepted_at->toDateTimeString());
        $this->assertSame('203.0.113.27', $bot->bot_terms_accepted_ip);
        $this->assertSame(\App\Services\TradingBots\BotTermsAcceptance::currentRevision(), $bot->bot_terms_revision);
        $this->assertNotSame('203.0.113.27', $bot->getRawOriginal('bot_terms_accepted_ip'));
        $this->assertArrayNotHasKey('bot_terms_accepted_ip', $bot->toArray());
        $this->assertSame(1, (int) $bot->status);
        $this->assertSame(Bot::WEBHOOK_CONNECTION_VERIFIED, $bot->webhook_connection_status);
        $this->assertNotNull($bot->webhook_verified_at);
        $this->assertNotNull($bot->admin_activated_at);
        // Creating one bot must not grant consent for the next request.
        $this->postJson(route('user.bots.store'), [])
            ->assertUnprocessable()->assertJsonValidationErrors('bot_terms_accepted');
        $this->assertSame(1, Bot::count());
    }

    public function test_user_update_keeps_existing_symbol_and_bot_ready(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'symbol' => 'BTCUSDT',
            'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_VERIFIED,
            'webhook_verified_at' => now()->subMinute(),
            'admin_activated_at' => now()->subMinute(),
            'scale_in_enabled' => true,
            'scale_in_mode' => 'percentage',
            'scale_in_value' => 25,
            'max_scale_ins' => 4,
            'max_position_margin' => 300,
        ]);

        $response = $this
            ->actingAs($user)
            ->put(route('user.bots.update', $bot), [
                'exchange_api_key_id' => $account->id,
                'symbol' => 'ETHUSDT',
                'name' => 'User Draft Bot',
                'description' => 'Changed symbol',
                'bot_type' => 'oneway',
                'investment_type' => 'Fixed',
                'investment_value' => 100,
                'order_size' => 1000,
                'leverage' => 10,
                'margin_mode' => 'isolated',
            ]);

        $response->assertRedirect(route('user.bots.show', $bot));

        $bot->refresh();

        $this->assertSame('BTCUSDT', $bot->symbol);
        $this->assertSame(1, (int) $bot->status);
        $this->assertSame(Bot::WEBHOOK_CONNECTION_VERIFIED, $bot->webhook_connection_status);
        $this->assertNotNull($bot->webhook_verified_at);
        $this->assertNotNull($bot->admin_activated_at);
        $this->assertTrue($bot->scale_in_enabled);
        $this->assertSame('percentage', $bot->scale_in_mode);
        $this->assertSame('25.00000000', $bot->scale_in_value);
        $this->assertSame(4, $bot->max_scale_ins);
        $this->assertSame('300.00000000', $bot->max_position_margin);
    }

    public function test_scale_in_default_migration_enables_existing_bots_without_overriding_protection_failures(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $enabledBot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'scale_in_enabled' => false,
        ]);
        $protectedBot = $this->createBot($user, $account, [
            'symbol' => 'ETHUSDT',
            'scale_in_enabled' => false,
        ]);

        BotHistory::query()->create([
            'bot_id' => $protectedBot->id,
            'type' => 'trade',
            'name' => 'scale_in_protection_degraded',
            'description' => 'Protection reconciliation requires review.',
            'pnl' => 0,
        ]);

        $migration = require database_path('migrations/2026_09_01_000001_enable_scale_in_by_default.php');
        $migration->up();
        $migration->up();

        $this->assertTrue($enabledBot->fresh()->scale_in_enabled);
        $this->assertFalse($protectedBot->fresh()->scale_in_enabled);
    }

    public function test_user_show_returns_404_when_numeric_bot_id_is_used_in_url(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        $this->actingAs($user)
            ->getJson('/user/bots/' . $bot->id)
            ->assertNotFound();
    }

    public function test_user_show_hides_close_position_button_when_bot_has_no_open_position(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'bot_opened' => now()->subDay(),
            'bot_closed' => now()->subHour(),
            'position_sync_state' => Bot::POSITION_SYNC_READY,
        ]);

        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 75540.6,
            'price_exit' => 75559.9,
            'contracts' => 0.001,
            'pnl' => 0.02,
            'opening_data' => ['status' => 'open'],
            'closing_data' => ['status' => 'closed'],
            'is_manual_close' => true,
            'close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
        ]);

        $this->actingAs($user);

        $controller = app(BotController::class);
        $view = $controller->show(
            $bot,
            app(BotDetailSnapshotService::class),
            app(BotClosedPnlHistoryService::class),
            app(BotInitialMarginHistoryService::class),
            app(BotCompoundingMarginHistoryService::class),
            app(BotLeverageHistoryService::class),
            app(BotPerformanceBreakdownService::class),
            app(SymbolService::class),
            app(BotTradingDaysService::class)
        );

        $this->assertFalse($view->getData()['canClosePosition'] ?? true);
        $this->assertTrue($view->getData()['canOpenPosition'] ?? false);
    }

    public function test_user_can_manually_open_parent_position_and_queue_each_child_copy(): void
    {
        Queue::fake();

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $parent = $this->createBot($user, $account, ['status' => 1]);
        $childUser = $this->createSubscribedUser();
        $childAccount = $this->createExchangeApiKey($childUser, $exchange);
        $child = $this->createBot($childUser, $childAccount, [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
            'status' => 1,
        ]);
        $share = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $user->id,
            'share_code' => 'manualopen',
            'status' => 'active',
        ]);
        BotCopier::query()->create([
            'share_id' => $share->id,
            'parent_bot_id' => $parent->id,
            'child_bot_id' => $child->id,
            'copier_user_id' => $childUser->id,
            'status' => 'active',
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn(['data' => ['positionAmt' => 0]]);
        $adapter->shouldReceive('changeLeverage')->once()->andReturn(['ok' => true]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('50000');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturn([
            'ok' => true,
            'data' => ['avgPrice' => '50000', 'executedQty' => '0.002'],
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $this->actingAs($user)
            ->from(route('user.bots.show', $parent))
            ->post(route('user.bots.open-position', $parent), [
                'position_type' => 'long',
                'open_request_id' => '33333333-3333-4333-8333-333333333333',
            ])
            ->assertRedirect(route('user.bots.show', $parent));

        $this->assertDatabaseHas('bot_positions', [
            'bot_id' => $parent->id,
            'type' => 'long',
            'price_exit' => null,
        ]);
        Queue::assertPushed(PropagateParentAction::class, function (PropagateParentAction $job) use ($parent) {
            return $job->parentBotId === $parent->id
                && $job->action === 'open'
                && ($job->context['position_type'] ?? null) === 'long'
                && $job->connection === 'database'
                && $job->queue === 'bot-copy';
        });

        (new PropagateParentAction($parent->id, 'open', ['position_type' => 'long']))->handle();

        Queue::assertPushedOn('bot-copy', ExecuteChildBotAction::class, function (ExecuteChildBotAction $job) use ($child) {
            return $job->childBotId === $child->id
                && $job->action === 'open'
                && ($job->context['position_type'] ?? null) === 'long'
                && $job->connection === 'database';
        });
    }

    public function test_user_show_keeps_close_position_button_available_when_bot_has_open_position(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'bot_opened' => now()->subMinute(),
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
        ]);

        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 75540.6,
            'price_exit' => null,
            'contracts' => 0.001,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $this->actingAs($user);

        $controller = app(BotController::class);
        $view = $controller->show(
            $bot,
            app(BotDetailSnapshotService::class),
            app(BotClosedPnlHistoryService::class),
            app(BotInitialMarginHistoryService::class),
            app(BotCompoundingMarginHistoryService::class),
            app(BotLeverageHistoryService::class),
            app(BotPerformanceBreakdownService::class),
            app(SymbolService::class),
            app(BotTradingDaysService::class)
        );

        $this->assertTrue($view->getData()['canClosePosition'] ?? false);
    }

    public function test_user_can_add_position_margin_by_percentage_and_queue_child_copy(): void
    {
        Queue::fake();

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'order_size' => 1000,
            'leverage' => 10,
            'bot_opened' => now()->subMinute(),
            'bot_closed' => null,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.02,
            'pnl' => 12.3456,
            'opening_data' => ['status' => 'open'],
        ]);
        $childUser = $this->createSubscribedUser();
        $childAccount = $this->createExchangeApiKey($childUser, $exchange);
        $child = $this->createBot($childUser, $childAccount, [
            'parent_bot_id' => $bot->id,
            'is_child_bot' => true,
            'status' => 1,
        ]);
        $share = BotShare::query()->create([
            'parent_bot_id' => $bot->id,
            'owner_user_id' => $user->id,
            'share_code' => 'margincopy',
            'status' => 'active',
        ]);
        BotCopier::query()->create([
            'share_id' => $share->id,
            'parent_bot_id' => $bot->id,
            'child_bot_id' => $child->id,
            'copier_user_id' => $childUser->id,
            'status' => 'active',
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('addPositionMargin')
            ->once()
            ->with(Mockery::on(fn ($key) => (int) $key->id === (int) $account->id), 'BTCUSDT', '20', 'long')
            ->andReturn(['ok' => true, 'message' => 'ok']);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $this->actingAs($user)
            ->from(route('user.bots.show', $bot))
            ->post(route('user.bots.add-margin', $bot), ['margin_percentage' => 20])
            ->assertRedirect(route('user.bots.show', $bot));

        $position->refresh();
        $this->assertSame(20.0, (float) data_get($position->opening_data, 'manual_added_margin_total'));

        $this->assertSame(
            120.0,
            app(BotInitialMarginHistoryService::class)->currentPositionAmount($bot->fresh(), $position)
        );

        $marginActivity = BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('name', 'add_margin_success')
            ->firstOrFail();
        $this->assertSame(20.0, (float) $marginActivity->amount);
        $this->assertSame(120.0, (float) $marginActivity->margin_after);
        $this->assertSame(12.3456, (float) $marginActivity->pnl);

        $scheduledActions = Mockery::mock(BotScheduledActionService::class);
        $scheduledActions->shouldReceive('pendingForBot')->once()->andReturn(collect());
        $scheduledActions->shouldReceive('historyForBot')->once()->andReturn(
            new \Illuminate\Pagination\LengthAwarePaginator([], 0, 20)
        );
        $this->app->instance(BotScheduledActionService::class, $scheduledActions);

        $view = app(BotController::class)->show(
            $bot->fresh(),
            app(BotDetailSnapshotService::class),
            app(BotClosedPnlHistoryService::class),
            app(BotInitialMarginHistoryService::class),
            app(BotCompoundingMarginHistoryService::class),
            app(BotLeverageHistoryService::class),
            app(BotPerformanceBreakdownService::class),
            app(SymbolService::class),
            app(BotTradingDaysService::class)
        );

        $this->assertSame(120.0, $view->getData()['currentPositionMargin']);
        // The new Bot Setup layout uses definition rows rather than the removed
        // legacy bot-row-meta markup. The live isolated margin must still be shown
        // for single-target bots after collateral adjustments.
        $botDetailsTemplate = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $this->assertStringContainsString('<dt>Current Position Margin</dt>', $botDetailsTemplate);
        $this->assertStringContainsString(
            '<dd>{{ number_format($currentPositionMargin, 2) }} USDT</dd>',
            $botDetailsTemplate
        );
        $this->assertStringContainsString('@if (!is_null($currentPositionMargin ?? null))', $botDetailsTemplate);

        Queue::assertPushed(PropagateParentAction::class, function (PropagateParentAction $job) use ($bot) {
            return $job->parentBotId === $bot->id
                && $job->action === 'add_margin'
                && (float) ($job->context['margin_percentage'] ?? 0) === 20.0;
        });
    }

    public function test_user_add_margin_rejects_when_plan_margin_limit_would_be_exceeded(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $planId = DB::table('subscriptions')->where('user_id', $user->id)->value('plan_id');
        DB::table('plans')->where('id', $planId)->update(['max_margin_per_bot' => 25]);

        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'order_size' => 250,
            'leverage' => 10,
            'bot_opened' => now()->subMinute(),
            'bot_closed' => null,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.005,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $this->app->instance(ExchangeManager::class, $manager);

        $this->actingAs($user)
            ->from(route('user.bots.show', $bot))
            ->post(route('user.bots.add-margin', $bot), ['margin_percentage' => 10])
            ->assertRedirect(route('user.bots.show', $bot));

        $position->refresh();
        $this->assertNull(data_get($position->opening_data, 'manual_added_margin_total'));
        $this->assertTrue(BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('name', 'add_margin_limit_exceeded')
            ->where('description', 'like', '%Upgrade your plan%')
            ->exists());
    }

    public function test_child_add_margin_uses_child_margin_not_parent_amount(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $parentUser = $this->createSubscribedUser();
        $childUser = $this->createSubscribedUser();
        $parentAccount = $this->createExchangeApiKey($parentUser, $exchange);
        $childAccount = $this->createExchangeApiKey($childUser, $exchange);
        $parent = $this->createBot($parentUser, $parentAccount);
        $child = $this->createBot($childUser, $childAccount, [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
            'status' => 1,
            'order_size' => 500,
            'leverage' => 10,
            'bot_opened' => now()->subMinute(),
            'bot_closed' => null,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $child->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.01,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('addPositionMargin')
            ->once()
            ->with(Mockery::on(fn ($key) => (int) $key->id === (int) $childAccount->id), 'BTCUSDT', '10', 'long')
            ->andReturn(['ok' => true, 'message' => 'ok']);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $result = app(\App\Services\TradingBots\BotCopyTradeExecutionService::class)
            ->executeForChild($child->fresh(), 'add_margin', ['margin_percentage' => 20]);

        $this->assertSame('success', $result['status']);
        $position->refresh();
        $this->assertSame(10.0, (float) data_get($position->opening_data, 'manual_added_margin_total'));
    }

    public function test_child_add_margin_failure_is_logged_without_rollback(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $parentUser = $this->createSubscribedUser();
        $childUser = $this->createSubscribedUser();
        $parentAccount = $this->createExchangeApiKey($parentUser, $exchange);
        $childAccount = $this->createExchangeApiKey($childUser, $exchange);
        $parent = $this->createBot($parentUser, $parentAccount);
        $child = $this->createBot($childUser, $childAccount, [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
            'status' => 1,
        ]);
        BotPosition::query()->create([
            'bot_id' => $child->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.01,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->allows('addPositionMargin')->andReturn(['ok' => false, 'message' => 'insufficient margin']);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $result = app(\App\Services\TradingBots\BotCopyTradeExecutionService::class)
            ->executeForChild($child->fresh(), 'add_margin', ['margin_percentage' => 20]);

        // An insufficient-margin response is a terminal copy skip, not a
        // generic retryable failure. Preserve the original failure audit entry.
        $this->assertSame('skipped_insufficient_balance', $result['status']);
        $this->assertSame('insufficient_balance', $result['error_code']);
        $this->assertTrue(BotHistory::query()
            ->where('bot_id', $child->id)
            ->where('name', 'add_margin_failed')
            ->where('description', 'insufficient margin')
            ->exists());
    }

    public function test_user_add_margin_requires_active_position_before_exchange_call(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['status' => 1]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $this->app->instance(ExchangeManager::class, $manager);

        $this->actingAs($user)
            ->from(route('user.bots.show', $bot))
            ->post(route('user.bots.add-margin', $bot), ['margin_percentage' => 20])
            ->assertRedirect(route('user.bots.show', $bot));
    }

    public function test_plan_can_allow_user_to_create_bot_share_link(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $planId = DB::table('subscriptions')->where('user_id', $user->id)->value('plan_id');
        DB::table('plans')->where('id', $planId)->update(['allow_bot_sharing' => true]);
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        $this->actingAs($user)
            ->from(route('user.bots.show', $bot))
            ->post(route('user.bots.shares.store', $bot), ['email' => null])
            ->assertRedirect(route('user.bots.show', $bot));

        $this->assertTrue(BotShare::query()
            ->where('parent_bot_id', $bot->id)
            ->where('owner_user_id', $user->id)
            ->exists());
    }

    public function test_user_can_submit_manual_scale_in_with_a_durable_request_reference(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['status' => 1]);
        $requestId = (string) \Illuminate\Support\Str::uuid();

        $executionService = Mockery::mock(BotOrderExecutionService::class);
        $executionService->shouldReceive('executeManualScaleIn')
            ->once()
            ->with(Mockery::on(fn (Bot $candidate) => $candidate->is($bot)), $requestId, 20.0)
            ->andReturn(['status' => 'success', 'message' => 'Position scaled in.']);
        $this->app->instance(BotOrderExecutionService::class, $executionService);

        $this->actingAs($user)
            ->from(route('user.bots.show', $bot))
            ->post(route('user.bots.scale-in', $bot), [
                'scale_in_request_id' => $requestId,
                'margin_percentage' => 20,
            ])
            ->assertRedirect(route('user.bots.show', $bot));
    }

    public function test_generating_manual_share_links_creates_a_new_link_each_time(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $planId = DB::table('subscriptions')->where('user_id', $user->id)->value('plan_id');
        DB::table('plans')->where('id', $planId)->update(['allow_bot_sharing' => true]);
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);
        $creationTransactionLevel = 0;

        BotShare::creating(function () use (&$creationTransactionLevel): void {
            $creationTransactionLevel = DB::transactionLevel();
        });

        $first = app(BotShareService::class)->generateShareLink($bot, $user);
        $second = app(BotShareService::class)->generateShareLink($bot, $user);

        $this->assertSame(1, $creationTransactionLevel);
        $this->assertNotSame($first->id, $second->id);
        $this->assertNotSame($first->share_code, $second->share_code);
        $this->assertSame(2, BotShare::query()->where('parent_bot_id', $bot->id)->count());
    }

    public function test_duplicate_guard_migration_resumes_and_preserves_share_references(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $parent = $this->createBot($user, $account);
        $keeper = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $user->id,
            'share_code' => 'keeper-share-link',
            'source' => BotShareService::SOURCE_MANUAL,
            'status' => 'active',
        ]);
        $duplicate = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $user->id,
            'share_code' => 'duplicate-share',
            'source' => BotShareService::SOURCE_MANUAL,
            'status' => 'active',
        ]);
        $child = $this->createBot($user, $account, [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
            'share_id' => $duplicate->id,
        ]);
        $copier = BotCopier::query()->create([
            'share_id' => $duplicate->id,
            'parent_bot_id' => $parent->id,
            'child_bot_id' => $child->id,
            'copier_user_id' => $user->id,
            'status' => 'active',
        ]);

        $migration = require database_path('migrations/2026_08_05_000001_add_duplicate_guards.php');
        $migration->up();
        $migration->up();

        $this->assertTrue(Schema::hasIndex('exchange_api_keys', 'exchange_api_keys_scope_unique'));
        $this->assertTrue(Schema::hasIndex('bot_shares', 'bot_shares_target_unique'));
        $this->assertDatabaseHas('bot_shares', ['id' => $keeper->id]);
        $this->assertDatabaseMissing('bot_shares', ['id' => $duplicate->id]);
        $this->assertSame($keeper->id, (int) $child->fresh()->share_id);
        $this->assertSame($keeper->id, (int) $copier->fresh()->share_id);
    }

    public function test_multiple_manual_share_migration_removes_the_target_unique_guard(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);
        $first = BotShare::query()->create([
            'parent_bot_id' => $bot->id,
            'owner_user_id' => $user->id,
            'share_code' => 'first-manual-link',
            'source' => BotShareService::SOURCE_MANUAL,
            'status' => 'active',
        ]);

        $duplicateGuard = require database_path('migrations/2026_08_05_000001_add_duplicate_guards.php');
        $duplicateGuard->up();

        $migration = require database_path('migrations/2026_08_12_000001_allow_multiple_manual_bot_shares.php');
        $migration->up();
        $migration->up();

        $this->assertTrue(Schema::hasIndex('bot_shares', 'bot_shares_target_index'));
        $this->assertFalse(Schema::hasIndex('bot_shares', 'bot_shares_target_unique'));
        $this->assertDatabaseHas('bot_shares', ['id' => $first->id]);

        BotShare::query()->create([
            'parent_bot_id' => $bot->id,
            'owner_user_id' => $user->id,
            'share_code' => 'second-manual-link',
            'source' => BotShareService::SOURCE_MANUAL,
            'status' => 'active',
        ]);

        $this->assertSame(2, BotShare::query()
            ->where('parent_bot_id', $bot->id)
            ->where('source', BotShareService::SOURCE_MANUAL)
            ->count());
    }
    public function test_deleting_bot_share_redirects_to_the_share_tab(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);
        $share = BotShare::query()->create([
            'parent_bot_id' => $bot->id,
            'owner_user_id' => $user->id,
            'share_code' => 'delete-share-link',
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)
            ->from(route('user.bots.shares.destroy', [$bot, $share]))
            ->delete(route('user.bots.shares.destroy', [$bot, $share]));

        $response->assertRedirect(route('user.bots.show', $bot).'#bot-shares-pane');
        $this->assertDatabaseMissing('bot_shares', ['id' => $share->id]);
    }

    public function test_deleting_bot_share_ajax_returns_share_tab_redirect(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        $share = BotShare::query()->create([
            'parent_bot_id' => $bot->id,
            'owner_user_id' => $user->id,
            'share_code' => 'delete-share-link-ajax',
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)
            ->deleteJson(
                route(
                    'user.bots.shares.destroy',
                    [$bot, $share]
                )
            );

        $response
            ->assertOk()
            ->assertJson([
                'status' => 'success',
                'message' => 'Share link deleted and all active copiers have been stopped.',
                'redirect' => route(
                    'user.bots.show',
                    $bot
                ).'#bot-shares-pane',
            ]);

        $this->assertDatabaseMissing(
            'bot_shares',
            [
                'id' => $share->id
            ]
        );
    }

    public function test_guest_can_view_copy_trade_invitation_page(): void
    {
        $exchange = $this->createExchange();
        $owner = $this->createSubscribedUser();
        $ownerPlanId = DB::table('subscriptions')->where('user_id', $owner->id)->value('plan_id');
        DB::table('plans')->where('id', $ownerPlanId)->update(['allow_bot_sharing' => true]);
        $account = $this->createExchangeApiKey($owner, $exchange);
        $bot = $this->createBot($owner, $account, ['status' => 1, 'name' => 'Alpha Mirror']);
        $share = BotShare::query()->create([
            'parent_bot_id' => $bot->id,
            'owner_user_id' => $owner->id,
            'share_code' => 'guest-copy-link',
            'status' => 'active',
        ]);

        $this->get(route('copy-trade.show', $share->share_code))
            ->assertOk()
            ->assertSeeText('Alpha Mirror')
            ->assertSeeText('Sign in to continue');
    }

    public function test_guest_sees_invalid_copy_trade_page_after_share_link_is_deleted(): void
    {
        $exchange = $this->createExchange();
        $owner = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($owner, $exchange);
        $bot = $this->createBot($owner, $account, ['status' => 1]);
        $share = BotShare::query()->create([
            'parent_bot_id' => $bot->id,
            'owner_user_id' => $owner->id,
            'share_code' => 'deleted-share-link',
            'status' => 'active',
        ]);

        app(BotShareService::class)->revokeShareLink($share);

        $this->get(route('copy-trade.show', 'deleted-share-link'))
            ->assertOk()
            ->assertSee('Invalid or Expired Link')
            ->assertSee('This copy trading link is invalid.')
            ->assertSee('What happened?')
            ->assertSee('Learn About Copy Trading')
            ->assertSee('No copy trade was started and no exchange action was taken on your account.');
    }

    public function test_user_can_accept_copy_invitation_and_create_child_bot(): void
    {
        $this->withoutExceptionHandling();

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $owner = $this->createSubscribedUser();
        $ownerPlanId = DB::table('subscriptions')->where('user_id', $owner->id)->value('plan_id');
        DB::table('plans')->where('id', $ownerPlanId)->update(['allow_bot_sharing' => true]);
        $parentAccount = $this->createExchangeApiKey($owner, $exchange);
        $parent = $this->createBot($owner, $parentAccount, ['status' => 1]);
        $copier = $this->createSubscribedUser();
        $copierAccount = $this->createExchangeApiKey($copier, $exchange);
        $share = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $owner->id,
            'share_code' => 'accept-copy-link',
            'status' => 'active',
        ]);

        $this->actingAs($copier)
            ->withServerVariables(['REMOTE_ADDR' => '2001:db8::7'])
            ->post(route('copy-trade.accept', $share->share_code), [
                'bot_terms_accepted' => '1',
                'bot_terms_revision' => \App\Services\TradingBots\BotTermsAcceptance::currentRevision(),
                'exchange_api_key_id' => $copierAccount->id,
                'investment_type' => 'Fixed',
                'investment_value' => 25,
                'leverage' => 5,
            ])
            ->assertRedirect(route('user.bots.index'));

        $child = Bot::query()
            ->where('user_id', $copier->id)
            ->where('parent_bot_id', $parent->id)
            ->sole();

        $this->assertTrue($child->is_child_bot);
        $this->assertNotNull($child->bot_terms_accepted_at);
        $this->assertSame('2001:db8::7', $child->bot_terms_accepted_ip);
        $this->assertSame(\App\Services\TradingBots\BotTermsAcceptance::currentRevision(), $child->bot_terms_revision);
        $this->assertNull($parent->fresh()->bot_terms_accepted_at);
        $this->assertSame(Bot::MARGIN_MODE_ISOLATED, $child->margin_mode);
        $this->assertSame(5, (int) $child->leverage);
        $this->assertSame(125.0, (float) $child->order_size);
        $this->assertTrue($child->isActive());
        $this->assertDatabaseHas('bot_copiers', [
            'share_id' => $share->id,
            'parent_bot_id' => $parent->id,
            'child_bot_id' => $child->id,
            'copier_user_id' => $copier->id,
            'status' => 'active',
        ]);
    }

    public function test_copy_invitation_rejects_an_exchange_account_that_does_not_allow_the_parent_symbol(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $owner = $this->createSubscribedUser();
        $ownerPlanId = DB::table('subscriptions')->where('user_id', $owner->id)->value('plan_id');
        DB::table('plans')->where('id', $ownerPlanId)->update(['allow_bot_sharing' => true]);
        $parentAccount = $this->createExchangeApiKey($owner, $exchange);
        $parent = $this->createBot($owner, $parentAccount, ['status' => 1]);
        $copier = $this->createSubscribedUser();
        $copierAccount = $this->createExchangeApiKey($copier, $exchange, [
            'allowed_symbols' => 'ETHUSDT',
        ]);
        $share = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $owner->id,
            'share_code' => 'blocked-symbol-copy-link',
            'status' => 'active',
        ]);

        $this->actingAs($copier)
            ->from(route('copy-trade.show', $share->share_code))
            ->post(route('copy-trade.accept', $share->share_code), [
                'bot_terms_accepted' => '1',
                'bot_terms_revision' => \App\Services\TradingBots\BotTermsAcceptance::currentRevision(),
                'exchange_api_key_id' => $copierAccount->id,
                'investment_type' => 'Fixed',
                'investment_value' => 25,
                'leverage' => 5,
            ])
            ->assertRedirect(route('copy-trade.show', $share->share_code))
            ->assertSessionHas('error');

        // Multi-exchange copy validation names the symbol and the selected accounts.
        // Keep testing the rejection and its reason, not the removed singular wording.
        $this->assertStringContainsString('BTCUSDT', session('error') ?? '');
        $this->assertStringContainsString(
            'not enabled for one or more selected Exchange API accounts',
            session('error') ?? ''
        );

        $this->assertFalse(Bot::query()
            ->where('user_id', $copier->id)
            ->where('parent_bot_id', $parent->id)
            ->exists());
        $this->assertFalse(BotCopier::query()
            ->where('parent_bot_id', $parent->id)
            ->where('copier_user_id', $copier->id)
            ->exists());
    }

    public function test_copy_invitation_rejects_when_copier_already_has_an_active_bot_for_the_same_symbol_on_that_account(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $owner = $this->createSubscribedUser();
        $ownerPlanId = DB::table('subscriptions')->where('user_id', $owner->id)->value('plan_id');
        DB::table('plans')->where('id', $ownerPlanId)->update(['allow_bot_sharing' => true]);
        $parentAccount = $this->createExchangeApiKey($owner, $exchange);
        $parent = $this->createBot($owner, $parentAccount, ['status' => 1]);
        $copier = $this->createSubscribedUser();
        $copierAccount = $this->createExchangeApiKey($copier, $exchange);
        $this->createBot($copier, $copierAccount, [
            'status' => 1,
            'symbol' => 'BTCUSDT',
        ]);
        $share = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $owner->id,
            'share_code' => 'reserved-symbol-copy',
            'status' => 'active',
        ]);

        $this->actingAs($copier)
            ->from(route('copy-trade.show', $share->share_code))
            ->post(route('copy-trade.accept', $share->share_code), [
                'bot_terms_accepted' => '1',
                'bot_terms_revision' => \App\Services\TradingBots\BotTermsAcceptance::currentRevision(),
                'exchange_api_key_id' => $copierAccount->id,
                'investment_type' => 'Fixed',
                'investment_value' => 25,
                'leverage' => 5,
            ])
            ->assertRedirect(route('copy-trade.show', $share->share_code))
            ->assertSessionHas('error');

        $this->assertStringContainsString(
            'already has',
            strtolower(session('error') ?? '')
        );

        $this->assertFalse(Bot::query()
            ->where('user_id', $copier->id)
            ->where('parent_bot_id', $parent->id)
            ->exists());
    }

    public function test_copy_sets_copier_status_to_paused_when_activation_fails(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $owner = $this->createSubscribedUser();
        $ownerPlanId = DB::table('subscriptions')->where('user_id', $owner->id)->value('plan_id');
        DB::table('plans')->where('id', $ownerPlanId)->update(['allow_bot_sharing' => true]);
        $parentAccount = $this->createExchangeApiKey($owner, $exchange);
        $parent = $this->createBot($owner, $parentAccount, ['status' => 1]);
        $copier = $this->createSubscribedUser();
        $copierAccount = $this->createExchangeApiKey($copier, $exchange);
        $share = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $owner->id,
            'share_code' => 'paused-on-fail-copy',
            'status' => 'active',
        ]);

        $settingsMock = Mockery::mock(ExchangeSettingsService::class);
        // Copy creation is permitted; only subsequent activation is denied.
        // The acceptance service now checks creation/accessibility before
        // building the child, so these preconditions must be explicit.
        $settingsMock->allows('isExchangeAccessibleToUser')->andReturns(true);
        $settingsMock->allows('canCreateInMode')->andReturns(true);
        $settingsMock->allows('canExecuteInMode')->andReturns(false);
        $settingsMock->allows('executionDisabledMessage')->andReturn('Execution is disabled for this exchange.');
        $this->app->instance(ExchangeSettingsService::class, $settingsMock);

        $this->actingAs($copier)
            ->post(route('copy-trade.accept', $share->share_code), [
                'bot_terms_accepted' => '1',
                'bot_terms_revision' => \App\Services\TradingBots\BotTermsAcceptance::currentRevision(),
                'exchange_api_key_id' => $copierAccount->id,
                'investment_type' => 'Fixed',
                'investment_value' => 25,
                'leverage' => 5,
            ])
            ->assertRedirect(route('user.bots.index'));

        $child = Bot::query()
            ->where('user_id', $copier->id)
            ->where('parent_bot_id', $parent->id)
            ->sole();

        $this->assertFalse($child->isActive());
        $this->assertDatabaseHas('bot_copiers', [
            'share_id' => $share->id,
            'child_bot_id' => $child->id,
            'copier_user_id' => $copier->id,
            'status' => 'paused',
        ]);
    }

    public function test_plan_blocks_bot_share_link_and_email_invites_when_not_allowed(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        $this->actingAs($user)
            ->from(route('user.bots.show', $bot))
            ->post(route('user.bots.shares.store', $bot), ['email' => 'copier@example.com'])
            ->assertRedirect(route('user.bots.show', $bot))
            ->assertSessionHasErrors('subscription');

        $this->assertFalse(BotShare::query()->where('parent_bot_id', $bot->id)->exists());
    }

    public function test_existing_bot_share_link_is_invalid_when_owner_plan_disallows_sharing(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['status' => 1]);
        $share = BotShare::query()->create([
            'parent_bot_id' => $bot->id,
            'owner_user_id' => $user->id,
            'share_code' => 'blocked-share-link',
            'status' => 'active',
        ]);

        try {
            app(BotShareService::class)->validateShareCode($share->share_code);
            $this->fail('Expected blocked share link validation to fail.');
        } catch (ValidationException $e) {
            $this->assertSame(
                'This copy trading link is not available because the owner plan does not include bot sharing.',
                collect($e->errors())->flatten()->first()
            );
        }
    }

    public function test_existing_bot_share_link_remains_valid_during_grandfathered_period(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser([], [
            'bot_sharing_grandfathered_until' => now()->addMonth(),
        ]);
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['status' => 1]);
        $share = BotShare::query()->create([
            'parent_bot_id' => $bot->id,
            'owner_user_id' => $user->id,
            'share_code' => 'grandfathered-share',
            'status' => 'active',
        ]);

        $resolved = app(BotShareService::class)->validateShareCode($share->share_code);

        $this->assertSame($share->id, $resolved->id);
        $this->assertDatabaseHas('bot_shares', ['id' => $share->id, 'status' => 'active']);
    }

    public function test_spot_bot_add_margin_is_unsupported_without_exchange_call(): void
    {
        $exchange = $this->createExchange(['name' => 'Binance Spot']);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'bot_opened' => now()->subMinute(),
            'bot_closed' => null,
        ]);
        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.01,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $this->app->instance(ExchangeManager::class, $manager);

        $this->actingAs($user)
            ->from(route('user.bots.show', $bot))
            ->post(route('user.bots.add-margin', $bot), ['margin_percentage' => 20])
            ->assertRedirect(route('user.bots.show', $bot));

        $this->assertTrue(BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('name', 'add_margin_unsupported')
            ->exists());
    }

    public function test_user_show_exposes_trading_days_since_bot_creation(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);
        $bot->forceFill([
            'created_at' => now()->copy()->subDays(5)->setTime(9, 30, 0),
        ])->save();

        $this->actingAs($user);

        $controller = app(BotController::class);
        $view = $controller->show(
            $bot->fresh(),
            app(BotDetailSnapshotService::class),
            app(BotClosedPnlHistoryService::class),
            app(BotInitialMarginHistoryService::class),
            app(BotCompoundingMarginHistoryService::class),
            app(BotLeverageHistoryService::class),
            app(BotPerformanceBreakdownService::class),
            app(SymbolService::class),
            app(BotTradingDaysService::class)
        );

        $this->assertSame(5, $view->getData()['tradingDays'] ?? null);
    }

    public function test_user_show_marks_pause_as_closing_position_when_bot_has_open_position(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'bot_opened' => now()->subMinute(),
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
        ]);

        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 75540.6,
            'price_exit' => null,
            'contracts' => 0.001,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $this->actingAs($user);

        $controller = app(BotController::class);
        $view = $controller->show(
            $bot,
            app(BotDetailSnapshotService::class),
            app(BotClosedPnlHistoryService::class),
            app(BotInitialMarginHistoryService::class),
            app(BotCompoundingMarginHistoryService::class),
            app(BotLeverageHistoryService::class),
            app(BotPerformanceBreakdownService::class),
            app(SymbolService::class),
            app(BotTradingDaysService::class)
        );

        $this->assertTrue($view->getData()['pauseWillClosePosition'] ?? false);
    }

    public function test_user_show_keeps_pause_message_plain_when_bot_has_no_open_position(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'bot_opened' => now()->subDay(),
            'bot_closed' => now()->subHour(),
            'position_sync_state' => Bot::POSITION_SYNC_READY,
        ]);

        $this->actingAs($user);

        $controller = app(BotController::class);
        $view = $controller->show(
            $bot,
            app(BotDetailSnapshotService::class),
            app(BotClosedPnlHistoryService::class),
            app(BotInitialMarginHistoryService::class),
            app(BotCompoundingMarginHistoryService::class),
            app(BotLeverageHistoryService::class),
            app(BotPerformanceBreakdownService::class),
            app(SymbolService::class),
            app(BotTradingDaysService::class)
        );

        $this->assertFalse($view->getData()['pauseWillClosePosition'] ?? true);
    }

    public function test_user_show_keeps_pause_message_plain_when_bot_is_only_awaiting_flat(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'bot_opened' => now()->subMinute(),
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ]);

        $this->actingAs($user);

        $controller = app(BotController::class);
        $view = $controller->show(
            $bot,
            app(BotDetailSnapshotService::class),
            app(BotClosedPnlHistoryService::class),
            app(BotInitialMarginHistoryService::class),
            app(BotCompoundingMarginHistoryService::class),
            app(BotLeverageHistoryService::class),
            app(BotPerformanceBreakdownService::class),
            app(SymbolService::class),
            app(BotTradingDaysService::class)
        );

        $this->assertFalse($view->getData()['pauseWillClosePosition'] ?? true);
        $this->assertFalse($view->getData()['canClosePosition'] ?? true);
    }

    public function test_user_show_places_performance_breakdown_tab_after_positions(): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => 'general'],
            ['value' => json_encode([
                'site_name' => 'PinescriptLab',
                'date_format' => 0,
            ])]
        );

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        DB::table('bot_positions')->insert([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 75540.6,
            'price_exit' => 75559.9,
            'contracts' => 0.001,
            'pnl' => 0.02,
            'gross_pnl' => 0.02,
            'opening_data' => json_encode(['status' => 'open']),
            'closing_data' => json_encode(['status' => 'closed']),
            'is_manual_close' => false,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
            'close_requested_at' => '2026-04-21 00:04:00',
            'close_synced_at' => '2026-04-21 00:06:00',
            'created_at' => '2026-04-20 23:41:00',
            'updated_at' => '2026-04-21 00:06:00',
        ]);

        DB::table('bot_cumulative_pnls')->insert([
            'bot_id' => $bot->id,
            'net_pnl' => 0.02,
            'net_pnl_percentage' => 0.02,
            'total_cumulative_pnl' => 0.02,
            'total_cumulative_pnl_percentage' => 0.02,
            'created_at' => '2026-04-21 00:06:00',
            'updated_at' => '2026-04-21 00:06:00',
        ]);

        $this->actingAs($user);

        $controller = app(BotController::class);
        $view = $controller->show(
            $bot->fresh(),
            app(BotDetailSnapshotService::class),
            app(BotClosedPnlHistoryService::class),
            app(BotInitialMarginHistoryService::class),
            app(BotCompoundingMarginHistoryService::class),
            app(BotLeverageHistoryService::class),
            app(BotPerformanceBreakdownService::class),
            app(SymbolService::class),
            app(BotTradingDaysService::class)
        );

        $this->assertNotEmpty($view->getData()['botPerformanceBreakdown']['trade_breakdown'] ?? []);

        $html = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $positionsTabIndex = strpos($html, 'id="bot-positions-tab"');
        $performanceTabIndex = strpos($html, 'id="bot-performance-breakdown-tab"');
        $activityTabIndex = strpos($html, 'id="bot-activity-tab"');

        $this->assertIsInt($positionsTabIndex);
        $this->assertIsInt($performanceTabIndex);
        $this->assertIsInt($activityTabIndex);
        $this->assertTrue($positionsTabIndex < $performanceTabIndex);
        $this->assertTrue($performanceTabIndex < $activityTabIndex);
    }

    public function test_user_show_exposes_hidden_top_level_performance_metrics_for_toggle_panel(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'order_size' => 100,
        ]);

        DB::table('bot_positions')->insert([
            [
                'bot_id' => $bot->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => 50000,
                'price_exit' => 50500,
                'contracts' => 0.002,
                'pnl' => 12,
                'gross_pnl' => 12,
                'opening_data' => json_encode(['status' => 'open']),
                'closing_data' => json_encode(['status' => 'closed']),
                'is_manual_close' => false,
                'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
                'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
                'close_requested_at' => '2026-01-15 10:00:00',
                'close_synced_at' => '2026-01-15 10:05:00',
                'created_at' => '2026-01-15 09:00:00',
                'updated_at' => '2026-01-15 10:05:00',
            ],
            [
                'bot_id' => $bot->id,
                'side' => 'sell',
                'type' => 'short',
                'price_entry' => 52000,
                'price_exit' => 51800,
                'contracts' => 0.003,
                'pnl' => -4,
                'gross_pnl' => -4,
                'opening_data' => json_encode(['status' => 'open']),
                'closing_data' => json_encode(['status' => 'closed']),
                'is_manual_close' => true,
                'close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
                'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
                'close_requested_at' => '2026-02-03 12:00:00',
                'close_synced_at' => '2026-02-03 12:03:00',
                'created_at' => '2026-02-03 11:00:00',
                'updated_at' => '2026-02-03 12:03:00',
            ],
        ]);

        DB::table('bot_cumulative_pnls')->insert([
            [
                'bot_id' => $bot->id,
                'net_pnl' => 12,
                'net_pnl_percentage' => 12,
                'total_cumulative_pnl' => 12,
                'total_cumulative_pnl_percentage' => 12,
                'created_at' => '2026-01-15 10:05:00',
                'updated_at' => '2026-01-15 10:05:00',
            ],
            [
                'bot_id' => $bot->id,
                'net_pnl' => -4,
                'net_pnl_percentage' => -4,
                'total_cumulative_pnl' => 8,
                'total_cumulative_pnl_percentage' => 8,
                'created_at' => '2026-02-03 12:03:00',
                'updated_at' => '2026-02-03 12:03:00',
            ],
        ]);

        $this->actingAs($user);

        $controller = app(BotController::class);
        $view = $controller->show(
            $bot->fresh(),
            app(BotDetailSnapshotService::class),
            app(BotClosedPnlHistoryService::class),
            app(BotInitialMarginHistoryService::class),
            app(BotCompoundingMarginHistoryService::class),
            app(BotLeverageHistoryService::class),
            app(BotPerformanceBreakdownService::class),
            app(SymbolService::class),
            app(BotTradingDaysService::class)
        );

        $metrics = $view->getData()['botPerformanceBreakdown'] ?? [];

        $this->assertArrayHasKey('profit_at_new_peak_total', $metrics);
        $this->assertArrayHasKey('max_drawdown', $metrics);
        $this->assertArrayHasKey('best_trade', $metrics);
        $this->assertArrayHasKey('avg_raw_pnl_per_month', $metrics);
        $this->assertSame(4.0, (float) $metrics['avg_raw_pnl_per_month']);
        $showTemplate = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $extraMetricsTemplate = file_get_contents(resource_path('views/user/bots/partials/extra-metrics.blade.php'));

        $this->assertStringContainsString('botMoreMetricsToggle', $showTemplate);
        $this->assertStringContainsString('bot-more-metrics-toggle-row', $showTemplate);
        $this->assertStringContainsString('Cumulative P&amp;L', $showTemplate);
        $this->assertStringContainsString('Average Monthly P&amp;L', $extraMetricsTemplate);
        // The Shares & Copiers panel has its own "Cumulative PNL" caption;
        // only the top-level metric labels must use the P&L terminology.
        preg_match_all('/<span class="bot-metric-label">([^<]+)<\/span>/', $showTemplate, $metricMatches);
        $this->assertContains('Cumulative P&amp;L', $metricMatches[1]);
        $this->assertNotContains('Cumulative PNL', $metricMatches[1]);
        $this->assertStringNotContainsString('Average Monthly PNL', $extraMetricsTemplate);
    }

    public function test_user_show_top_metric_cards_prefer_service_summary_values_when_breakdown_exists(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'order_size' => 100,
            'cumulative_pnl' => 999,
            'total_trades' => 99,
            'total_wins' => 88,
            'total_losses' => 11,
        ]);

        DB::table('bot_positions')->insert([
            [
                'bot_id' => $bot->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => 50000,
                'price_exit' => 50500,
                'contracts' => 0.002,
                'pnl' => 12,
                'gross_pnl' => 12,
                'opening_data' => json_encode(['status' => 'open']),
                'closing_data' => json_encode(['status' => 'closed']),
                'is_manual_close' => false,
                'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
                'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
                'close_requested_at' => '2026-01-15 10:00:00',
                'close_synced_at' => '2026-01-15 10:05:00',
                'created_at' => '2026-01-15 09:00:00',
                'updated_at' => '2026-01-15 10:05:00',
            ],
            [
                'bot_id' => $bot->id,
                'side' => 'sell',
                'type' => 'short',
                'price_entry' => 52000,
                'price_exit' => 51800,
                'contracts' => 0.003,
                'pnl' => -4,
                'gross_pnl' => -4,
                'opening_data' => json_encode(['status' => 'open']),
                'closing_data' => json_encode(['status' => 'closed']),
                'is_manual_close' => true,
                'close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
                'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
                'close_requested_at' => '2026-02-03 12:00:00',
                'close_synced_at' => '2026-02-03 12:03:00',
                'created_at' => '2026-02-03 11:00:00',
                'updated_at' => '2026-02-03 12:03:00',
            ],
            [
                'bot_id' => $bot->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => 53000,
                'price_exit' => 53400,
                'contracts' => 0.0015,
                'pnl' => 8,
                'gross_pnl' => 8,
                'opening_data' => json_encode(['status' => 'open']),
                'closing_data' => json_encode(['status' => 'closed']),
                'is_manual_close' => false,
                'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
                'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
                'close_requested_at' => '2026-02-10 15:00:00',
                'close_synced_at' => '2026-02-10 15:04:00',
                'created_at' => '2026-02-10 14:00:00',
                'updated_at' => '2026-02-10 15:04:00',
            ],
        ]);

        DB::table('bot_cumulative_pnls')->insert([
            [
                'bot_id' => $bot->id,
                'net_pnl' => 12,
                'net_pnl_percentage' => 12,
                'total_cumulative_pnl' => 12,
                'total_cumulative_pnl_percentage' => 12,
                'created_at' => '2026-01-15 10:05:00',
                'updated_at' => '2026-01-15 10:05:00',
            ],
            [
                'bot_id' => $bot->id,
                'net_pnl' => -4,
                'net_pnl_percentage' => -4,
                'total_cumulative_pnl' => 8,
                'total_cumulative_pnl_percentage' => 8,
                'created_at' => '2026-02-03 12:03:00',
                'updated_at' => '2026-02-03 12:03:00',
            ],
            [
                'bot_id' => $bot->id,
                'net_pnl' => 8,
                'net_pnl_percentage' => 8,
                'total_cumulative_pnl' => 16,
                'total_cumulative_pnl_percentage' => 16,
                'created_at' => '2026-02-10 15:04:00',
                'updated_at' => '2026-02-10 15:04:00',
            ],
        ]);

        $this->actingAs($user);

        $controller = app(BotController::class);
        $view = $controller->show(
            $bot->fresh(),
            app(BotDetailSnapshotService::class),
            app(BotClosedPnlHistoryService::class),
            app(BotInitialMarginHistoryService::class),
            app(BotCompoundingMarginHistoryService::class),
            app(BotLeverageHistoryService::class),
            app(BotPerformanceBreakdownService::class),
            app(SymbolService::class),
            app(BotTradingDaysService::class)
        );

        $metrics = $view->getData()['botPerformanceBreakdown'] ?? [];
        $showTemplate = file_get_contents(resource_path('views/user/bots/show.blade.php'));

        $this->assertSame(16.0, (float) ($metrics['summary_cumulative_pnl'] ?? 0));
        $this->assertSame(3, (int) ($metrics['summary_total_trades'] ?? 0));
        $this->assertSame(2, (int) ($metrics['summary_total_wins'] ?? 0));
        $this->assertSame(1, (int) ($metrics['summary_total_losses'] ?? 0));
        $this->assertEqualsWithDelta(66.666667, (float) ($metrics['summary_win_rate'] ?? 0), 0.000001);
        $this->assertStringContainsString('$summaryCumulativePnl', $showTemplate);
        $this->assertStringContainsString('$summaryWinRate', $showTemplate);
        $this->assertStringContainsString('$summaryTotalTrades', $showTemplate);
        $this->assertStringNotContainsString("number_format(\$bot->cumulative_pnl, 2)", $showTemplate);
        $this->assertStringNotContainsString("(\$bot->total_wins / \$bot->total_trades) * 100", $showTemplate);
        $this->assertStringNotContainsString('{{ $bot->total_trades }} ({{ $bot->total_wins }}W / {{ $bot->total_losses }}L)', $showTemplate);
    }

    public function test_performance_breakdown_tables_center_empty_placeholders_and_sync_nested_tabs(): void
    {
        $tradeBreakdownTemplate = file_get_contents(resource_path('views/scripts/partials/performance/trade-breakdown-table.blade.php'));
        $peakDrawdownTemplate = file_get_contents(resource_path('views/scripts/partials/performance/peak-drawdown-table.blade.php'));
        $botShowScript = file_get_contents(base_path('../assets/extra/js/bot-show.js'));
        $performanceTablesScript = file_get_contents(base_path('../assets/extra/js/performance-tables.js'));
        $extraCss = file_get_contents(base_path('../assets/extra/css/extra.css'));

        $this->assertStringContainsString('performance-placeholder', $tradeBreakdownTemplate);
        // Peak/drawdown cells are generated by DataTables; the Blade view
        // supplies the table and serialized data, not the rendered cells.
        // The optional prefix gives every exchange-scoped tab a unique table ID.
        $this->assertStringContainsString('id="{{ $tablePrefix ?? \'\' }}peakDrawdownTable"', $peakDrawdownTemplate);
        $this->assertStringContainsString('data-table-data=', $peakDrawdownTemplate);
        $this->assertStringContainsString('initPeakDrawdown(containerId, data)', $performanceTablesScript);
        $this->assertStringContainsString('PerformanceTables.initPeakDrawdown(el.id, data)', $performanceTablesScript);
        $this->assertStringContainsString('class="performance-placeholder"', $performanceTablesScript);
        $this->assertStringContainsString('.performance-placeholder', $extraCss);
        $this->assertStringNotContainsString('.performance-metrics .performance-placeholder', $extraCss);
        $this->assertStringContainsString('initBotPerformanceBreakdownTabs', $botShowScript);
        $this->assertStringContainsString('[data-bot-breakdown-scope]', $botShowScript);
        $this->assertStringContainsString('performancePane.addEventListener(\'shown.bs.tab\', refreshTables)', $botShowScript);
    }

    public function test_user_bot_index_template_exposes_market_order_and_status_filters(): void
    {
        $template = file_get_contents(resource_path('views/user/bots/index.blade.php'));
        $extraCss = file_get_contents(base_path('../assets/extra/css/extra.css'));
        $publicExtraCss = file_get_contents(public_path('assets/extra/css/extra.css'));

        $this->assertStringContainsString('$botListSummary', $template);
        $this->assertStringContainsString('$bot->normalizedMarginMode()', $template);
        // Preserve the bot-level margin mode label after the target-aware list redesign.
        $this->assertStringContainsString('{{ ucfirst($marginMode) }} margin', $template);
        $this->assertStringContainsString('Cumulative P&amp;L', $template);
        $this->assertStringContainsString('Win Rate', $template);
        $this->assertStringContainsString('Trades', $template);
        $this->assertStringContainsString('$botMarketOptions', $template);
        $this->assertStringContainsString('$botMarketFilter', $template);
        $this->assertStringContainsString('name="order"', $template);
        $this->assertStringContainsString('name="status"', $template);
        $this->assertStringContainsString('name="position"', $template);
        $this->assertStringContainsString('name="exchange"', $template);
        $this->assertStringContainsString('$botOrderOptions', $template);
        $this->assertStringContainsString('$botStatusOptions', $template);
        $this->assertStringContainsString('$botPositionOptions', $template);
        $this->assertStringContainsString('$botExchangeOptions', $template);
        $this->assertStringContainsString('bot-market-tabs', $template);
        $this->assertStringContainsString("class=\"btn {{ \$botMarketFilter === \$value ? 'btn-primary' : 'btn-light' }} btn-sm\"", $template);
        $this->assertStringContainsString("class=\"btn btn-outline-light btn-sm bot-filter-clear\"", $template);
        $this->assertStringContainsString('data-bs-toggle="tooltip"', $template);
        $this->assertStringContainsString('title="Total Trades"', $template);
        $this->assertStringContainsString('title="Winning Trades"', $template);
        $this->assertStringContainsString('title="Losing Trades"', $template);
        $this->assertStringContainsString('title="Wins"', $template);
        $this->assertStringContainsString('title="Losses"', $template);
        $this->assertStringContainsString('title="Recorded trades"', $template);
        $this->assertStringContainsString('new bootstrap.Tooltip', $template);
        $this->assertStringContainsString('Bot creation is disabled while impersonating this user.', $template);
        $this->assertStringContainsString('@if (!$isImpersonatingSession)', $template);
        $this->assertStringContainsString('bot-metric-grid', $template);
        $this->assertStringContainsString('bot-status-stack', $template);
        $this->assertStringContainsString('bot-status-ready', $template);
        $this->assertStringContainsString('.bot-ui .bot-market-tabs', $extraCss);
        $this->assertStringContainsString('.bot-ui .bot-status-stack', $extraCss);
        $this->assertStringContainsString('.bot-ui .bot-status-ready', $extraCss);
        $this->assertStringNotContainsString('<style', $template);
        $this->assertStringContainsString('.bot-ui .bot-filter-bar', $extraCss);
        $this->assertStringContainsString('align-self: center;', $extraCss);
        $this->assertStringContainsString('.bot-ui .bot-filter-menu', $extraCss);
        $this->assertStringContainsString('display: none;', $extraCss);
        $this->assertStringContainsString('.bot-ui .bot-filter-menu.show', $extraCss);
        $this->assertStringContainsString('display: grid;', $extraCss);
        $this->assertStringContainsString('gap: 0.35rem;', $extraCss);
        $this->assertStringContainsString('padding: 1rem 0.65rem;', $extraCss);
        $this->assertStringContainsString('padding: 0.8rem 0.75rem;', $extraCss);
        $this->assertStringContainsString('.bot-ui .bot-filter-menu', $publicExtraCss);
        $this->assertStringContainsString('display: none;', $publicExtraCss);
        $this->assertStringContainsString('.bot-ui .bot-filter-menu.show', $publicExtraCss);
        $this->assertStringContainsString('display: grid;', $publicExtraCss);
        $this->assertStringContainsString('gap: 0.35rem;', $publicExtraCss);
        $this->assertStringContainsString('padding: 1rem 0.65rem;', $publicExtraCss);
        $this->assertStringContainsString('padding: 0.8rem 0.75rem;', $publicExtraCss);
    }

    public function test_user_bot_index_uses_reusable_status_confirmation_modal(): void
    {
        $template = file_get_contents(resource_path('views/user/bots/index.blade.php'));
        $modalComponent = file_get_contents(resource_path('views/components/modal.blade.php'));
        $ajaxSubmitScript = file_get_contents(base_path('../assets/extra/js/ajax-submit.js'));
        $processingSubmitScript = file_get_contents(base_path('../assets/extra/js/processing-submit.js'));

        // The bot status dialog is a shared Blade component, not duplicated inline Bootstrap markup.
        $this->assertStringContainsString('<x-modal id="botStatusConfirmModal" theme="dark" footerAlign="end">', $template);
        $this->assertStringContainsString('data-bs-target="#botStatusConfirmModal"', $template);
        $this->assertStringContainsString('data-bot-status-trigger="true"', $template);
        $this->assertStringContainsString('data-form-id="{{ $statusFormId }}"', $template);
        $this->assertStringContainsString('data-bot-status-modal-title', $template);
        $this->assertStringContainsString('data-bot-status-modal-body', $template);
        $this->assertStringContainsString('data-ajax-submit', $template);
        $this->assertStringContainsString('data-processing-submit', $template);
        $this->assertStringContainsString('data-processing-text="Processing..."', $template);
        $this->assertStringContainsString('show.bs.modal', $template);
        $this->assertStringContainsString('event.relatedTarget', $template);
        $this->assertStringContainsString("confirmButton.setAttribute('form', formId)", $template);

        // Shared component retains the static/keyboard-safe modal behavior previously inlined here.
        $this->assertStringContainsString("'backdrop' => 'static'", $modalComponent);
        $this->assertStringContainsString("'keyboard' => false", $modalComponent);
        $this->assertStringContainsString('modal-dialog modal-dialog-centered', $modalComponent);
        $this->assertStringContainsString('modal-content {{ $contentClasses }}', $modalComponent);
        $this->assertStringContainsString('data-bs-backdrop="{{ $backdrop }}"', $modalComponent);

        // Submission locking/loading is now implemented by shared AJAX and processing handlers.
        $this->assertStringContainsString('pendingForms.add(form);', $ajaxSubmitScript);
        $this->assertStringContainsString("form.dataset.isSubmitting = 'true';", $processingSubmitScript);
        $this->assertStringContainsString("submitButton.setAttribute('aria-busy', 'true')", $processingSubmitScript);
        $this->assertStringNotContainsString('return confirm(', $template);
        $this->assertStringNotContainsString('onsubmit="return confirm', $template);
    }

    public function test_user_bot_index_uses_cookie_filters_on_revisit_when_query_is_missing(): void
    {
        $exchangeA = $this->createExchange([
            'name' => 'Binance Futures',
        ]);
        $exchangeB = $this->createExchange([
            'name' => 'Bybit Futures',
            'driver' => 'bybit_futures',
            'vendor' => 'bybit',
        ]);
        $user = $this->createSubscribedUser();
        $accountA = $this->createExchangeApiKey($user, $exchangeA);
        $accountB = $this->createExchangeApiKey($user, $exchangeB);
        $botA = $this->createBot($user, $accountA, [
            'name' => 'Binance Active',
            'status' => true,
        ]);
        $this->createBot($user, $accountB, [
            'name' => 'Bybit Paused',
            'status' => false,
        ]);

        $request = Request::create('/user/bots', 'GET', [], [
            'user_bot_list_filters_' . $user->id => json_encode([
                'status' => 'active',
                'exchange' => (string) $exchangeA->id,
            ]),
        ]);
        $this->app->instance('request', $request);
        $this->actingAs($user);

        $telegramPairingService = Mockery::mock(\App\Services\Telegram\TelegramPairingService::class);
        $telegramPairingService
            ->shouldReceive('shouldPromptConnection')
            ->once()
            ->andReturnFalse();

        $view = app(BotController::class)->index(
            $request,
            app(SymbolService::class),
            app(BotListService::class),
            $telegramPairingService
        );
        $bots = $view->getData()['bots']->getCollection();

        $this->assertSame('active', $view->getData()['botStatusFilter']);
        $this->assertSame((string) $exchangeA->id, $view->getData()['botExchangeFilter']);
        $this->assertSame([$botA->id], $bots->pluck('id')->all());
    }

    public function test_user_bot_index_filter_cookie_is_scoped_to_current_user(): void
    {
        $exchangeA = $this->createExchange([
            'name' => 'Binance Futures',
        ]);
        $exchangeB = $this->createExchange([
            'name' => 'Bybit Futures',
            'driver' => 'bybit_futures',
            'vendor' => 'bybit',
        ]);
        $currentUser = $this->createSubscribedUser();
        $otherUser = $this->createSubscribedUser();
        $accountA = $this->createExchangeApiKey($currentUser, $exchangeA);
        $accountB = $this->createExchangeApiKey($currentUser, $exchangeB);
        $botA = $this->createBot($currentUser, $accountA, [
            'name' => 'Binance Active',
            'status' => true,
        ]);
        $this->createBot($currentUser, $accountB, [
            'name' => 'Bybit Paused',
            'status' => false,
        ]);

        $request = Request::create('/user/bots', 'GET', [], [
            'user_bot_list_filters' => json_encode([
                'status' => 'paused',
                'exchange' => (string) $exchangeB->id,
            ]),
            'user_bot_list_filters_' . $currentUser->id => json_encode([
                'status' => 'active',
                'exchange' => (string) $exchangeA->id,
            ]),
            'user_bot_list_filters_' . $otherUser->id => json_encode([
                'status' => 'paused',
                'exchange' => (string) $exchangeB->id,
            ]),
        ]);
        $this->app->instance('request', $request);
        $this->actingAs($currentUser);

        $telegramPairingService = Mockery::mock(\App\Services\Telegram\TelegramPairingService::class);
        $telegramPairingService
            ->shouldReceive('shouldPromptConnection')
            ->once()
            ->andReturnFalse();

        $view = app(BotController::class)->index(
            $request,
            app(SymbolService::class),
            app(BotListService::class),
            $telegramPairingService
        );
        $bots = $view->getData()['bots']->getCollection();

        $this->assertSame('active', $view->getData()['botStatusFilter']);
        $this->assertSame((string) $exchangeA->id, $view->getData()['botExchangeFilter']);
        $this->assertSame([$botA->id], $bots->pluck('id')->all());
    }

    public function test_bot_webhook_setup_uses_message_template_label(): void
    {
        $template = file_get_contents(resource_path('views/partials/trading-bots/webhook-setup.blade.php'));

        $this->assertStringContainsString("{{ \$tradingTemplateLabel ?? 'Message Template' }}", $template);
        $this->assertStringContainsString('bot-webhook-heading mt-3 mb-2', $template);
        $this->assertStringNotContainsString("{{ \$tradingTemplateLabel ?? 'Trading Template' }}", $template);
    }

    public function test_bot_webhook_setup_includes_custom_strategy_integration_guide(): void
    {
        $template = file_get_contents(resource_path('views/partials/trading-bots/webhook-setup.blade.php'));
        $script = file_get_contents(public_path('assets/extra/js/trading-bot-webhook-setup.js'));
        $extraCss = file_get_contents(base_path('../assets/extra/css/extra.css'));

        $this->assertStringContainsString('TradingView Setup Tutorial', $template);
        $this->assertStringContainsString('data-tradingview-custom-strategy-guide', $template);
        $this->assertStringContainsString('Current Tradeless strategy contract', $template);
        $this->assertStringContainsString('strategy.order.alert_message', $template);
        $this->assertStringContainsString('The optional TradingView Native template below accepts explicit action and direction fields without those strategy-only placeholders.', $template);
        $this->assertStringContainsString('Action: Long Entry', $template);
        $this->assertStringContainsString('Action: Short Entry', $template);
        $this->assertStringContainsString('Action: Long Exit Only', $template);
        $this->assertStringContainsString('Action: Long Reverse', $template);
        $this->assertStringContainsString('Keep sending the normal Entry message; do not invent a separate external Scale-In action.', $template);
        $this->assertStringContainsString('Duplicate protection uses <code>alert_id + timestamp</code> together.', $template);
        $this->assertStringContainsString('Common webhook rejections', $template);
        $this->assertStringContainsString('$tutorialExchangeName', $template);
        $this->assertStringContainsString('$tutorialSymbolName', $template);
        $this->assertStringContainsString('<details class="bot-detail-disclosure bot-tutorial-guide" id="{{ $tutorialCollapseId }}"', $template);
        $this->assertStringContainsString('<summary class="bot-detail-disclosure-summary">', $template);
        $this->assertStringContainsString('Full Tutorial', $template);
        $this->assertStringNotContainsString('data-collapse-toggle-label', $template);
        $this->assertLessThan(
            strpos($template, "{{ \$webhookLabel ?? 'Webhook URL' }}"),
            strpos($template, 'data-tradingview-custom-strategy-guide')
        );
        $this->assertStringContainsString("window.addEventListener('hashchange', revealLinkedPanel)", $script);
        $this->assertStringContainsString('.bot-ui .bot-detail-disclosure-summary', $extraCss);
        $this->assertStringContainsString('.bot-detail-disclosure-summary:focus-visible', $extraCss);
    }

    public function test_user_show_passes_manual_test_payload_visibility_setting_to_webhook_setup(): void
    {
        $this->seedTradingBotSettings([
            'manual_test_payloads_enabled' => false,
        ]);

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        $this->actingAs($user);

        $controller = app(BotController::class);
        $view = $controller->show(
            $bot,
            app(BotDetailSnapshotService::class),
            app(BotClosedPnlHistoryService::class),
            app(BotInitialMarginHistoryService::class),
            app(BotCompoundingMarginHistoryService::class),
            app(BotLeverageHistoryService::class),
            app(BotPerformanceBreakdownService::class),
            app(SymbolService::class),
            app(BotTradingDaysService::class)
        );

        $template = file_get_contents(resource_path('views/partials/trading-bots/webhook-setup.blade.php'));

        $this->assertFalse($view->getData()['manualTestPayloadsEnabled'] ?? true);
        $this->assertStringContainsString("@if (\$manualTestPayloadsEnabled ?? true)", $template);
        $this->assertStringContainsString('Manual Tests', $template);
    }

    public function test_user_bot_activity_shows_details_button_for_plain_failure_reasons(): void
    {
        $showTemplate = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $logsTemplate = file_get_contents(resource_path('views/user/bots/logs.blade.php'));

        $this->assertStringContainsString('$detailContext = $activity->detail_context ?? [];', $showTemplate);
        $this->assertStringContainsString('$detailContext = $activity->detail_context ?? [];', $logsTemplate);
        $this->assertStringContainsString("@if(\$detailContext['has_details'] ?? false)", $showTemplate);
        $this->assertStringContainsString("@if(\$detailContext['has_details'] ?? false)", $logsTemplate);
        $this->assertStringContainsString("data-message=\"{{ \$detailContext['message'] ?? '' }}\"", $showTemplate);
        $this->assertStringContainsString("data-message=\"{{ \$detailContext['message'] ?? '' }}\"", $logsTemplate);
        $this->assertStringContainsString("{{ \$activity->description ?: '--' }}", $logsTemplate);
        $this->assertStringNotContainsString('Str::limit($activity->description', $logsTemplate);
    }

    public function test_user_bot_create_form_uses_processing_state(): void
    {
        $template = file_get_contents(resource_path('views/user/bots/create.blade.php'));
        $botCreateScript = file_get_contents(base_path('../assets/extra/js/bot-create.js'));
        $processingSubmitScript = file_get_contents(base_path('../assets/extra/js/processing-submit.js'));

        $this->assertStringContainsString('id="botWizardForm"', $template);
        $this->assertStringContainsString('class="bot-wizard-actions"', $template);
        $this->assertStringContainsString('data-processing-submit', $template);
        $this->assertStringContainsString('data-processing-text="Processing..."', $template);
        $this->assertStringContainsString('data-allowed-symbols="{{ implode(\',\', $account->allowedSymbols()) }}"', $template);
        $this->assertStringContainsString('id="symbolAvailabilityHelp"', $template);
        $this->assertStringContainsString('form.dataset.isSubmitting', $botCreateScript);
        $this->assertStringContainsString('selectedAccountAllowedSymbols', $botCreateScript);
        $this->assertStringContainsString('No symbols available for this API key', $botCreateScript);
        $this->assertStringContainsString('event.preventDefault();', $botCreateScript);
        $this->assertStringContainsString('setFormProcessing', $botCreateScript);
        $this->assertStringContainsString('submit.disabled = true', $botCreateScript);
        $this->assertStringContainsString('links.forEach', $botCreateScript);
        $this->assertStringContainsString('window.pslProcessingPendingForms', $processingSubmitScript);
        $this->assertStringContainsString('pendingForms.has(form)', $processingSubmitScript);
        $this->assertStringContainsString('pendingForms.add(form)', $processingSubmitScript);
        $this->assertStringNotContainsString(
            "if (form.dataset.isSubmitting === 'true') return event.preventDefault();",
            $processingSubmitScript
        );
    }

    public function test_user_bot_webhook_samples_only_show_on_edit_form(): void
    {
        $template = file_get_contents(resource_path('views/user/bots/create.blade.php'));
        $botCreateScript = file_get_contents(base_path('../assets/extra/js/bot-create.js'));

        $this->assertStringContainsString("data-bot-is-edit=\"{{ \$isEdit ? 'true' : 'false' }}\"", $template);
        $this->assertStringContainsString("\$sampleWebhookUrl = \$isEdit ? route('tradingview-bots.webhook', \$bot->webhook_url) : url('api/v1/bot/webhook/{WEBHOOK_URL}');", $template);
        $this->assertStringContainsString('@if ($isEdit)', $template);
        $this->assertStringContainsString('TradingView Message Template (JSON)', $template);
        $this->assertStringContainsString('Example Open Alerts', $template);
        $this->assertStringContainsString('Example Close Alerts', $template);
        $this->assertStringContainsString("const isEditMode = form.dataset.botIsEdit === 'true';", $botCreateScript);
        $this->assertStringContainsString('if (openAlertExamples) {', $botCreateScript);
        $this->assertStringContainsString('if (closeAlertExamples) {', $botCreateScript);
        $this->assertStringContainsString('config.checklist(symbol, isEditMode)', $botCreateScript);
    }

    public function test_user_bot_logs_filter_uses_dedicated_spacing_classes(): void
    {
        $template = file_get_contents(resource_path('views/user/bots/logs.blade.php'));
        $extraCss = file_get_contents(base_path('../assets/extra/css/extra.css'));

        $this->assertStringContainsString('bot-log-filter-form', $template);
        $this->assertStringContainsString('bot-log-filter-label', $template);
        $this->assertStringContainsString('bot-log-filter-select', $template);
        $this->assertStringContainsString('.bot-ui .bot-log-filter-form', $extraCss);
        $this->assertStringContainsString('.bot-ui .bot-log-filter-label', $extraCss);
    }

    public function test_user_show_positions_tab_uses_direction_badges(): void
    {
        $showTemplate = file_get_contents(resource_path('views/user/bots/show.blade.php'))
            . "\n" . file_get_contents(resource_path('views/user/bots/partials/position-explorer.blade.php'));
        $extraCss = file_get_contents(base_path('../assets/extra/css/extra.css'));

        $this->assertStringContainsString('bot-direction-badge', $showTemplate);
        $this->assertStringContainsString('bot-direction-long', $showTemplate);
        $this->assertStringContainsString('bot-direction-short', $showTemplate);
        $this->assertStringContainsString('.bot-direction-badge', $extraCss);
        $this->assertStringContainsString('.bot-direction-long', $extraCss);
        $this->assertStringContainsString('.bot-direction-short', $extraCss);
    }

    public function test_user_show_includes_compounding_preview_panel_markup(): void
    {
        $showTemplate = file_get_contents(resource_path('views/user/bots/show.blade.php'));

        $this->assertStringContainsString('$isCompounding = strtolower((string) $bot->investment_type) === \'compounding\';', $showTemplate);
        $this->assertStringContainsString('id="compoundingPreviewPanel"', $showTemplate);
        $this->assertStringContainsString('Compounding Preview', $showTemplate);
        $this->assertStringContainsString('If net PnL is +{{ number_format($samplePositiveNetPnl, 2) }}', $showTemplate);
        $this->assertStringContainsString('If net PnL is {{ number_format($sampleNegativeNetPnl, 2) }}', $showTemplate);
    }

    public function test_user_show_trade_breakdown_uses_bot_row_divider_colors(): void
    {
        $rootExtraCss = file_get_contents(base_path('../assets/extra/css/extra.css'));
        $publicExtraCss = file_get_contents(public_path('assets/extra/css/extra.css'));
        $rootCustomCss = file_get_contents(base_path('../assets/extra/css/custom.css'));
        $publicCustomCss = file_get_contents(public_path('assets/extra/css/custom.css'));

        $this->assertStringContainsString('.trade-breakdown-exit > td:not([rowspan])', $rootExtraCss);
        $this->assertStringContainsString('.performance-section .trade-breakdown-table .trade-breakdown-exit > td:not([rowspan])', $rootExtraCss);
        $this->assertStringContainsString('border-bottom-color: #554678 !important;', $rootExtraCss);
        $this->assertStringContainsString('.trade-breakdown-exit > td[rowspan],', $rootExtraCss);
        $this->assertStringContainsString('.performance-section .trade-breakdown-table .trade-breakdown-entry > td', $rootExtraCss);
        $this->assertStringContainsString('.trade-breakdown-entry > td', $rootExtraCss);
        $this->assertStringContainsString('border-top-color: #554678 !important;', $rootExtraCss);
        $this->assertStringContainsString('border-bottom-color: #443762 !important;', $rootExtraCss);

        $this->assertStringContainsString('.trade-breakdown-exit > td:not([rowspan])', $publicExtraCss);
        $this->assertStringContainsString('.performance-section .trade-breakdown-table .trade-breakdown-exit > td:not([rowspan])', $publicExtraCss);
        $this->assertStringContainsString('border-bottom-color: #554678 !important;', $publicExtraCss);
        $this->assertStringContainsString('.trade-breakdown-exit > td[rowspan],', $publicExtraCss);
        $this->assertStringContainsString('.performance-section .trade-breakdown-table .trade-breakdown-entry > td', $publicExtraCss);
        $this->assertStringContainsString('.trade-breakdown-entry > td', $publicExtraCss);
        $this->assertStringContainsString('border-top-color: #554678 !important;', $publicExtraCss);
        $this->assertStringContainsString('border-bottom-color: #443762 !important;', $publicExtraCss);

        $this->assertStringContainsString('.dark .table tbody td {', $rootCustomCss);
        $this->assertStringContainsString('color: #e3e3e3 !important;', $rootCustomCss);
        $this->assertStringContainsString('.dark .table tbody td {', $publicCustomCss);
        $this->assertStringContainsString('color: #e3e3e3 !important;', $publicCustomCss);
    }

    public function test_user_show_bot_mutations_use_global_single_flight_submit_state(): void
    {
        $showTemplate = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $indexTemplate = file_get_contents(resource_path('views/user/bots/index.blade.php'));
        $ajaxSubmitScript = file_get_contents(base_path('../assets/extra/js/ajax-submit.js'));
        $processingSubmitScript = file_get_contents(base_path('../assets/extra/js/processing-submit.js'));

        $this->assertStringContainsString('id="{{ $statusActionFormId }}"', $showTemplate);
        $this->assertStringContainsString('action="{{ $statusActionRoute }}" method="POST" data-ajax-submit', $showTemplate);
        $this->assertStringContainsString('id="botClosePositionForm"', $showTemplate);
        $this->assertStringContainsString('name="pause_request_id"', $showTemplate);
        $this->assertStringContainsString('name="close_request_id"', $showTemplate);
        $this->assertStringContainsString('name="open_request_id"', $showTemplate);
        $this->assertStringContainsString('id="botScaleInForm"', $showTemplate);
        $this->assertStringContainsString("route('user.bots.scale-in', \$bot)", $showTemplate);
        $this->assertStringContainsString('id="botScaleInModal"', $showTemplate);
        $this->assertStringContainsString('This does not add isolated collateral.', $showTemplate);
        $this->assertStringNotContainsString('id="botAddMarginForm"', $showTemplate);
        $this->assertStringContainsString("route('user.bots.open-position', \$bot)", $showTemplate);
        $this->assertStringContainsString("route('user.bots.duplicate', \$bot)", $showTemplate);
        $this->assertStringContainsString('id="{{ $statusFormId }}"', $indexTemplate);

        $this->assertStringContainsString('window.pslAjaxSubmitReady', $ajaxSubmitScript);
        $this->assertStringContainsString('window.pslAjaxPendingForms', $ajaxSubmitScript);
        $this->assertStringContainsString('window.pslAjaxPendingRequestKeys', $ajaxSubmitScript);
        $this->assertStringContainsString('pendingForms.has(form)', $ajaxSubmitScript);
        $this->assertStringContainsString('pendingForms.add(form)', $ajaxSubmitScript);
        $this->assertStringContainsString('pendingForms.delete(form)', $ajaxSubmitScript);
        $this->assertStringContainsString('pendingRequestKeys.has(requestKey)', $ajaxSubmitScript);
        $this->assertStringContainsString('pendingRequestKeys.add(requestKey)', $ajaxSubmitScript);
        $this->assertStringContainsString('pendingRequestKeys.delete(requestKey)', $ajaxSubmitScript);
        $this->assertStringContainsString('event.stopImmediatePropagation()', $ajaxSubmitScript);

        $this->assertStringContainsString('window.pslProcessingSubmitReady', $processingSubmitScript);
        $this->assertStringContainsString('window.pslProcessingPendingForms', $processingSubmitScript);
        $this->assertStringContainsString('pendingForms.has(form)', $processingSubmitScript);
        $this->assertStringContainsString('pendingForms.add(form)', $processingSubmitScript);
        $this->assertStringContainsString("form.dataset.isSubmitting = 'true';", $processingSubmitScript);
        $this->assertStringNotContainsString(
            "if (form.dataset.isSubmitting === 'true') return event.preventDefault();",
            $processingSubmitScript
        );
    }
    public function test_user_show_charts_hide_axis_tick_labels(): void
    {
        $showTemplate = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $botShowScript = file_get_contents(base_path('../assets/extra/js/bot-show.js'));

        $this->assertStringContainsString('id="botClosedPnlChart"', $showTemplate);
        $this->assertStringContainsString('id="botCumulativePnlChart"', $showTemplate);
        $this->assertStringContainsString('id="botInitialMarginChart"', $showTemplate);
        $this->assertStringContainsString('id="botLeverageChart"', $showTemplate);
        $this->assertStringContainsString("initHistoryChart('botCumulativePnlChart')", $botShowScript);
        $this->assertStringContainsString('originalIndex', $botShowScript);
        $this->assertStringContainsString('filter(tooltipItem, index, tooltipItems)', $botShowScript);
        $this->assertStringContainsString("title() {\n                            return '';", $botShowScript);
        $this->assertStringContainsString("ticks: {\n                        display: false,", $botShowScript);
        $this->assertStringContainsString('const chartEdgePadding = segmentByZero ? 0.15 : 0;', $botShowScript);
        $this->assertStringContainsString('min: segmentByZero ? 0 - chartEdgePadding : undefined,', $botShowScript);
        $this->assertStringContainsString('max: segmentByZero ? Math.max(dataset.labels.length - 1, 0) + chartEdgePadding : undefined,', $botShowScript);
        $this->assertStringContainsString("position: 'right',", $botShowScript);
        $this->assertStringContainsString("ticks: {\n                        display: true,\n                        color: textColor,", $botShowScript);
        $this->assertStringContainsString('padding: 10,', $botShowScript);
        $this->assertStringContainsString('callback(value) {', $botShowScript);
    }

    public function test_user_pause_and_resume_routes_toggle_bot_status(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $activeBot = $this->createBot($user, $account, [
            'status' => 1,
            'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_VERIFIED,
            'webhook_verified_at' => now()->subMinute(),
            'admin_activated_at' => now()->subMinute(),
        ]);

        $inactiveBot = $this->createBot($user, $account, [
            'status' => 0,
            'name' => 'Inactive Bot',
            'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_VERIFIED,
            'webhook_verified_at' => now()->subMinute(),
            'admin_activated_at' => null,
        ]);

        $this->actingAs($user)
            ->from(route('user.bots.show', $activeBot))
            ->post(route('user.bots.pause', $activeBot), [
                'pause_request_id' => '55555555-5555-4555-8555-555555555555',
            ])
            ->assertRedirect(route('user.bots.show', $activeBot));

        $this->actingAs($user)
            ->from(route('user.bots.show', $inactiveBot))
            ->post(route('user.bots.resume', $inactiveBot))
            ->assertRedirect(route('user.bots.show', $inactiveBot));

        $this->assertSame(0, (int) $activeBot->fresh()->status);
        $this->assertSame(1, (int) $inactiveBot->fresh()->status);
        $this->assertNotNull($inactiveBot->fresh()->admin_activated_at);
        $this->assertTrue(
            BotHistory::query()
                ->where('bot_id', $activeBot->id)
                ->where('type', 'status')
                ->where('name', 'bot_paused')
                ->exists()
        );
        $this->assertTrue(
            BotHistory::query()
                ->where('bot_id', $inactiveBot->id)
                ->where('type', 'status')
                ->where('name', 'bot_resumed')
                ->exists()
        );
    }

    public function test_user_can_confirm_a_stale_awaiting_flat_state_when_the_exchange_is_flat(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'bot_opened' => now()->subMinute(),
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ]);

        $this->actingAs($user)
            ->from(route('user.bots.show', $bot))
            ->post(route('user.bots.confirm-exchange-flat', $bot))
            ->assertRedirect(route('user.bots.show', $bot));

        $bot->refresh();

        $this->assertSame(Bot::POSITION_SYNC_READY, $bot->position_sync_state);
        $this->assertNull($bot->inherited_position_type);
        $this->assertNull($bot->bot_opened);
    }

    public function test_multi_target_confirm_flat_updates_primary_target_and_legacy_snapshot_only(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $primaryAccount = $this->createExchangeApiKey($user, $exchange);
        $secondaryAccount = $this->createExchangeApiKey($user, $exchange, ['name' => 'Secondary Binance']);
        $awaitingFlat = [
            'bot_opened' => '2026-10-07 11:00:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ];
        $bot = $this->createBot($user, $primaryAccount, array_merge(['status' => 1], $awaitingFlat));
        $primaryTarget = $bot->executionTargets()->create(array_merge([
            'exchange_api_key_id' => $primaryAccount->id,
            'investment_type' => $bot->investment_type,
            'compounding_percentage' => $bot->compounding_percentage,
            'order_size' => $bot->order_size,
            'leverage' => $bot->leverage,
            'enabled' => true,
        ], $awaitingFlat));
        $secondaryTarget = $bot->executionTargets()->create([
            'exchange_api_key_id' => $secondaryAccount->id,
            'investment_type' => $bot->investment_type,
            'compounding_percentage' => $bot->compounding_percentage,
            'order_size' => $bot->order_size,
            'leverage' => $bot->leverage,
            'enabled' => true,
            'bot_opened' => '2026-10-07 11:02:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'short',
        ]);
        $runtimeState = static fn ($model): array => [
            'bot_opened' => $model->fresh()->getRawOriginal('bot_opened'),
            'bot_closed' => $model->fresh()->getRawOriginal('bot_closed'),
            'position_sync_state' => $model->fresh()->getRawOriginal('position_sync_state'),
            'inherited_position_type' => $model->fresh()->getRawOriginal('inherited_position_type'),
        ];
        $secondarySnapshot = $runtimeState($secondaryTarget);
        $secondaryUpdatedAt = $secondaryTarget->fresh()->getRawOriginal('updated_at');

        Carbon::setTestNow('2026-10-07 11:05:00');
        try {
            $this->actingAs($user)
                ->from(route('user.bots.show', $bot))
                ->post(route('user.bots.confirm-exchange-flat', $bot))
                ->assertRedirect(route('user.bots.show', $bot));
        } finally {
            Carbon::setTestNow();
        }

        $expected = [
            'bot_opened' => null,
            'bot_closed' => '2026-10-07 11:05:00',
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
        ];
        $this->assertSame($expected, $runtimeState($primaryTarget));
        $this->assertSame($expected, $runtimeState($bot));
        $this->assertSame($secondarySnapshot, $runtimeState($secondaryTarget));
        $this->assertSame($secondaryUpdatedAt, $secondaryTarget->fresh()->getRawOriginal('updated_at'));
    }

    public function test_user_resume_route_rejects_bot_when_its_exchange_mode_is_disabled(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'is_live' => false,
        ]);
        $bot = $this->createBot($user, $account, [
            'status' => 0,
            'name' => 'Disabled Mode Bot',
            'admin_activated_at' => null,
        ]);

        DB::table('settings')->updateOrInsert(
            ['key' => 'exchange_' . $exchange->id],
            ['value' => json_encode([
                'enabled' => true,
                'testnet_enabled' => false,
                'live_enabled' => true,
                'testnet_base_url' => 'https://testnet.binancefuture.com',
                'demo_base_url' => 'https://demo-fapi.binance.com',
                'live_base_url' => 'https://fapi.binance.com',
                'ca_bundle_path' => '',
                'ssl_verify' => true,
            ])]
        );

        $response = $this->actingAs($user)
            ->from(route('user.bots.show', $bot))
            ->post(route('user.bots.resume', $bot));

        $response->assertRedirect(route('user.bots.show', $bot));
        $response->assertSessionHasErrors('status');
        $this->assertSame(0, (int) $bot->fresh()->status);
    }

    public function test_user_pause_route_passes_stable_operation_reference_to_pause_service(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'is_child_bot' => false,
        ]);

        $requestId = '66666666-6666-4666-8666-666666666666';

        $pauseService = Mockery::mock(
            \App\Services\TradingBots\BotPauseService::class
        );

        $pauseService->shouldReceive('pause')
            ->once()
            ->with(
                Mockery::on(
                    fn ($candidate): bool =>
                        (int) $candidate->id === (int) $bot->id
                ),
                'manual-ui:pause:' . $requestId
            )
            ->andReturn([
                'status' => 'success',
                'message' => 'Bot paused.',
            ]);

        $this->app->instance(
            \App\Services\TradingBots\BotPauseService::class,
            $pauseService
        );

        $this->actingAs($user)
            ->postJson(route('user.bots.pause', $bot), [
                'pause_request_id' => $requestId,
            ])
            ->assertOk()
            ->assertJson([
                'status' => 'success',
                'message' => 'Bot paused.',
            ]);
    }

    public function test_pause_pending_parent_close_keeps_bot_active_for_retry(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'is_child_bot' => false,
            'bot_opened' => now()->subMinute(),
            'bot_closed' => null,
        ]);

        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 76000,
            'price_exit' => null,
            'contracts' => 0.00125,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $reference =
            'manual-ui:pause:77777777-7777-4777-8777-777777777777';

        $orders = Mockery::mock(
            \App\Services\TradingBots\BotOrderExecutionService::class
        );

        $orders->shouldReceive('executeManualClose')
            ->once()
            ->with(
                Mockery::on(
                    fn ($candidate): bool =>
                        (int) $candidate->id === (int) $bot->id
                ),
                false,
                $reference
            )
            ->andReturn([
                'status' => 'pending',
                'message' => 'CLOSE order outcome remains unresolved.',
            ]);

        $history = Mockery::mock(
            \App\Services\TradingBots\BotStatusHistoryService::class
        );

        $history->shouldNotReceive('recordPaused');

        $copy = Mockery::mock(
            \App\Services\TradingBots\BotCopyTradeExecutionService::class
        );

        $copy->shouldReceive('closeActiveChildPositionsForParent')
            ->once()
            ->with(
                Mockery::on(
                    fn ($candidate): bool =>
                        (int) $candidate->id === (int) $bot->id
                ),
                $reference
            )
            ->andReturn([
                'status' => 'success',
                'message' => 'Copied positions are closed.',
                'closed_count' => 0,
            ]);

        $copy->shouldNotReceive('pauseChildBotsForParent');

        $result = (
            new \App\Services\TradingBots\BotPauseService(
                $orders,
                $history,
                $copy
            )
        )->pause($bot, $reference);

        $this->assertSame('pending', $result['status']);
        $this->assertSame(1, (int) $bot->fresh()->status);
        $this->assertTrue(
            $bot->fresh()->activePosition()->exists()
        );
    }

    public function test_pause_pending_child_close_keeps_parent_active_and_skips_parent_close(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'is_child_bot' => false,
        ]);

        $reference =
            'manual-ui:pause:88888888-8888-4888-8888-888888888888';

        $orders = Mockery::mock(
            \App\Services\TradingBots\BotOrderExecutionService::class
        );

        $orders->shouldNotReceive('executeManualClose');

        $history = Mockery::mock(
            \App\Services\TradingBots\BotStatusHistoryService::class
        );

        $history->shouldNotReceive('recordPaused');

        $copy = Mockery::mock(
            \App\Services\TradingBots\BotCopyTradeExecutionService::class
        );

        $copy->shouldReceive('closeActiveChildPositionsForParent')
            ->once()
            ->with(
                Mockery::on(
                    fn ($candidate): bool =>
                        (int) $candidate->id === (int) $bot->id
                ),
                $reference
            )
            ->andReturn([
                'status' => 'pending',
                'message' => 'Waiting for copied position CLOSE reconciliation.',
                'child_bot_id' => 99,
                'closed_count' => 0,
            ]);

        $copy->shouldNotReceive('pauseChildBotsForParent');

        $result = (
            new \App\Services\TradingBots\BotPauseService(
                $orders,
                $history,
                $copy
            )
        )->pause($bot, $reference);

        $this->assertSame('pending', $result['status']);
        $this->assertSame(1, (int) $bot->fresh()->status);
    }

    public function test_user_pause_route_closes_open_position_before_pausing_bot(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'bot_opened' => now()->subMinute(),
            'bot_closed' => null,
            'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_VERIFIED,
            'webhook_verified_at' => now()->subMinute(),
            'admin_activated_at' => now()->subMinute(),
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 76000,
            'price_exit' => null,
            'contracts' => 0.00125,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => [
                'positionAmt' => 0.00125,
                'baseAmount' => 0.00125,
                'baseAsset' => 'BTC',
                'quoteAsset' => 'USDT',
            ],
        ]);
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.00001',
                    'maxQty' => '1000',
                    'stepSize' => '0.00001',
                ],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')
            ->once()
            ->withArgs(function ($passedAccount, $order) use ($account) {
                return $passedAccount->is($account)
                    && $order['symbol'] === 'BTCUSDT'
                    && $order['side'] === 'SELL'
                    && abs((float) $order['quantity'] - 0.00125) < 0.000000000001;
            })
            ->andReturn([
                'ok' => true,
                'data' => [
                    'executedQty' => '0.00125000',
                    'cummulativeQuoteQty' => '100.00000000',
                    'fills' => [
                        [
                            'price' => '80000.00000000',
                            'qty' => '0.00125000',
                            'commission' => '0.00000000',
                            'commissionAsset' => 'USDT',
                        ],
                    ],
                ],
            ]);


        $adapter->shouldReceive('supportsNativeProtectionOrders')
            ->once()
            ->andReturnFalse();

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $this->actingAs($user)
            ->from(route('user.bots.show', $bot))
            ->post(route('user.bots.pause', $bot), [
                'pause_request_id' => '55555555-5555-4555-8555-555555555555',
            ])
            ->assertRedirect(route('user.bots.show', $bot));

        $bot->refresh();
        $position->refresh();

        $this->assertSame(0, (int) $bot->status);
        $this->assertTrue($position->is_manual_close);
        $this->assertSame(BotPosition::CLOSE_SOURCE_MANUAL_UI, $position->close_source);
        $this->assertSame(BotPosition::CLOSE_STATUS_PENDING_SYNC, $position->close_status);
        $this->assertTrue(
            BotHistory::query()
                ->where('bot_id', $bot->id)
                ->where('type', 'trade')
                ->where('name', 'manual_close_success')
                ->exists()
        );
        $this->assertTrue(
            BotHistory::query()
                ->where('bot_id', $bot->id)
                ->where('type', 'status')
                ->where('name', 'bot_paused')
                ->exists()
        );
    }

    public function test_parent_pause_closes_child_position_before_pausing_copier(): void
    {
        Queue::fake();

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $parentUser = $this->createSubscribedUser();
        $parentAccount = $this->createExchangeApiKey($parentUser, $exchange);
        $parent = $this->createBot($parentUser, $parentAccount, [
            'status' => 1,
            'bot_opened' => now()->subMinute(),
            'bot_closed' => null,
        ]);
        $childUser = $this->createSubscribedUser();
        $childAccount = $this->createExchangeApiKey($childUser, $exchange);
        $child = $this->createBot($childUser, $childAccount, [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
            'status' => 1,
            'bot_opened' => now()->subMinute(),
            'bot_closed' => null,
        ]);
        $share = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $parentUser->id,
            'share_code' => 'pauseclose',
            'status' => 'active',
        ]);
        $copier = BotCopier::query()->create([
            'share_id' => $share->id,
            'parent_bot_id' => $parent->id,
            'child_bot_id' => $child->id,
            'copier_user_id' => $childUser->id,
            'status' => 'active',
        ]);

        foreach ([$parent, $child] as $bot) {
            BotPosition::query()->create([
                'bot_id' => $bot->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => 76000,
                'price_exit' => null,
                'contracts' => 0.001,
                'pnl' => 0,
                'opening_data' => ['status' => 'open'],
                'is_manual_close' => false,
                'close_source' => null,
            ]);
        }

        $closeOrder = [];
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('supportsNativeProtectionOrders')->andReturn(false);
        $adapter->shouldReceive('position')->twice()->andReturn([
            'data' => ['positionAmt' => 0.001, 'baseAmount' => 0.001, 'baseAsset' => 'BTC', 'quoteAsset' => 'USDT'],
        ]);
        $adapter->shouldReceive('symbolInfo')->twice()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.00001', 'maxQty' => '1000', 'stepSize' => '0.00001'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->twice()
            ->withArgs(function ($account) use (&$closeOrder) {
                $closeOrder[] = (int) $account->id;
                return true;
            })
            ->andReturn(['ok' => true, 'data' => ['executedQty' => '0.001']]);


        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $this->actingAs($parentUser)
            ->post(route('user.bots.pause', $parent), [
                'pause_request_id' => '55555555-5555-4555-8555-555555555555',
            ])
            ->assertRedirect();

        $this->assertSame([$childAccount->id, $parentAccount->id], $closeOrder);
        $this->assertSame(0, (int) $parent->fresh()->status);
        $this->assertSame(0, (int) $child->fresh()->status);
        $this->assertSame('active', $copier->fresh()->status);
        $this->assertNotNull($copier->fresh()->parent_paused_at);
        $this->assertSame(
            BotPosition::CLOSE_SOURCE_MANUAL_UI,
            BotPosition::query()->where('bot_id', $child->id)->first()?->close_source
        );
        Queue::assertNotPushed(PropagateParentAction::class);
    }

    public function test_parent_resume_restores_only_parent_paused_active_copiers(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $parentUser = $this->createSubscribedUser();
        $parentAccount = $this->createExchangeApiKey($parentUser, $exchange);
        $parent = $this->createBot($parentUser, $parentAccount, ['status' => 0]);
        $childUser = $this->createSubscribedUser();
        $childAccount = $this->createExchangeApiKey($childUser, $exchange);
        $child = $this->createBot($childUser, $childAccount, [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
            'status' => 0,
        ]);
        $manualChild = $this->createBot($childUser, $childAccount, [
            'name' => 'Manual Pause Child',
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
            'status' => 0,
        ]);
        $share = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $parentUser->id,
            'share_code' => 'pauseresume',
            'status' => 'active',
        ]);
        $activeCopier = BotCopier::query()->create([
            'share_id' => $share->id,
            'parent_bot_id' => $parent->id,
            'child_bot_id' => $child->id,
            'copier_user_id' => $childUser->id,
            'status' => 'active',
            'parent_paused_at' => now()->subMinute(),
        ]);
        $manualCopier = BotCopier::query()->create([
            'share_id' => $share->id,
            'parent_bot_id' => $parent->id,
            'child_bot_id' => $manualChild->id,
            'copier_user_id' => $childUser->id,
            'status' => 'paused',
            'parent_paused_at' => now()->subMinute(),
        ]);

        $this->actingAs($parentUser)
            ->post(route('user.bots.resume', $parent))
            ->assertRedirect();

        $this->assertSame(1, (int) $parent->fresh()->status);
        $this->assertSame(1, (int) $child->fresh()->status);
        $this->assertNull($activeCopier->fresh()->parent_paused_at);
        $this->assertSame(0, (int) $manualChild->fresh()->status);
        $this->assertSame('paused', $manualCopier->fresh()->status);
        $this->assertNull($manualCopier->fresh()->parent_paused_at);
    }

    public function test_parent_paused_copier_is_excluded_from_propagation(): void
    {
        Queue::fake();

        $exchange = $this->createExchange();
        $parentUser = $this->createSubscribedUser();
        $parentAccount = $this->createExchangeApiKey($parentUser, $exchange);
        $parent = $this->createBot($parentUser, $parentAccount, ['status' => 1]);
        $childUser = $this->createSubscribedUser();
        $childAccount = $this->createExchangeApiKey($childUser, $exchange);
        $child = $this->createBot($childUser, $childAccount, [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
            'status' => 0,
        ]);
        $share = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $parentUser->id,
            'share_code' => 'blockedcopy',
            'status' => 'active',
        ]);
        BotCopier::query()->create([
            'share_id' => $share->id,
            'parent_bot_id' => $parent->id,
            'child_bot_id' => $child->id,
            'copier_user_id' => $childUser->id,
            'status' => 'active',
            'parent_paused_at' => now(),
        ]);

        app(\App\Services\TradingBots\BotCopyTradeExecutionService::class)
            ->propagateToChildren($parent, 'open', ['position_type' => 'long']);
        (new PropagateParentAction($parent->id, 'open', ['position_type' => 'long']))->handle();

        Queue::assertNotPushed(PropagateParentAction::class);
        Queue::assertNotPushed(ExecuteChildBotAction::class);
    }

    public function test_user_manual_close_route_still_works_when_exchange_mode_is_disabled(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'is_live' => false,
        ]);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'bot_opened' => now()->subMinute(),
            'bot_closed' => null,
            'leverage' => 1,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 76000,
            'price_exit' => null,
            'contracts' => 0.00125,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        DB::table('settings')->updateOrInsert(
            ['key' => 'exchange_' . $exchange->id],
            ['value' => json_encode([
                'enabled' => true,
                'testnet_enabled' => false,
                'live_enabled' => true,
                'demo_base_url' => 'https://demo-api.binance.com',
                'legacy_testnet_base_url' => '',
                'live_base_url' => 'https://api.binance.com',
                'ca_bundle_path' => '',
                'ssl_verify' => true,
            ])]
        );

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => [
                'positionAmt' => 0.00125,
                'baseAmount' => 0.00125,
                'baseAsset' => 'BTC',
                'quoteAsset' => 'USDT',
            ],
        ]);
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.00001',
                    'maxQty' => '1000',
                    'stepSize' => '0.00001',
                ],
            ],
        ]);
        $adapter->shouldReceive('supportsNativeProtectionOrders')
            ->once()
            ->andReturn(false);
        $adapter->shouldReceive('placeMarketOrder')
            ->once()
            ->andReturn([
                'ok' => true,
                'data' => [
                    'executedQty' => '0.00125000',
                    'cummulativeQuoteQty' => '100.00000000',
                    'fills' => [
                        [
                            'price' => '80000.00000000',
                            'qty' => '0.00125000',
                            'commission' => '0.00000000',
                            'commissionAsset' => 'USDT',
                        ],
                    ],
                ],
            ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $response = $this->actingAs($user)
            ->from(route('user.bots.show', $bot))
            ->post(route('user.bots.close-position', $bot), [
                'close_request_id' => '44444444-4444-4444-8444-444444444444',
            ]);

        $response->assertRedirect(route('user.bots.show', $bot));

        $position->refresh();

        $this->assertTrue($position->is_manual_close);
        $this->assertSame(BotPosition::CLOSE_SOURCE_MANUAL_UI, $position->close_source);
        $this->assertSame(BotPosition::CLOSE_STATUS_SYNCED, $position->close_status);
    }

    public function test_user_pause_route_does_not_close_position_when_only_other_same_symbol_bot_is_open(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $otherBot = $this->createBot($user, $account, [
            'name' => 'Other Same Symbol Bot',
            'status' => 1,
            'symbol' => 'BTCUSDT',
            'bot_opened' => now()->subMinute(),
            'bot_closed' => null,
        ]);
        BotPosition::query()->create([
            'bot_id' => $otherBot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 76000,
            'price_exit' => null,
            'contracts' => 0.00125,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $bot = $this->createBot($user, $account, [
            'name' => 'Paused Awaiting Flat Bot',
            'status' => 1,
            'symbol' => 'BTCUSDT',
            'bot_opened' => now()->subMinute(),
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $this->app->instance(ExchangeManager::class, $manager);

        $this->actingAs($user)
            ->from(route('user.bots.show', $bot))
            ->post(route('user.bots.pause', $bot), [
                'pause_request_id' => '55555555-5555-4555-8555-555555555555',
            ])
            ->assertRedirect(route('user.bots.show', $bot));

        $bot->refresh();
        $otherBot->refresh();

        $this->assertSame(0, (int) $bot->status);
        $this->assertSame(Bot::POSITION_SYNC_AWAITING_FLAT, $bot->position_sync_state);
        $this->assertSame(1, (int) $otherBot->status);
        $this->assertTrue($otherBot->activePosition()->exists());
        $this->assertTrue(
            BotHistory::query()
                ->where('bot_id', $bot->id)
                ->where('type', 'status')
                ->where('name', 'bot_paused')
                ->exists()
        );
    }

    public function test_user_bot_pages_show_symbol_logo_when_symbol_metadata_has_logo_url(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance',
        ]);
        $futuresExchange = $this->createExchange([
            'name' => 'Binance Futures',
        ]);
        $symbol = $this->createSymbol($exchange, 'Bitcoin');
        $symbol->forceFill([
            'symbol' => 'BTCUSDT',
            'logo_url' => 'https://example.com/btc-logo.png',
        ])->save();

        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $futuresExchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
        ]);

        $this->actingAs($user);

        $controller = app(BotController::class);

        $telegramPairingService = Mockery::mock(\App\Services\Telegram\TelegramPairingService::class);
        $telegramPairingService
            ->shouldReceive('shouldPromptConnection')
            ->once()
            ->andReturnFalse();

        $indexView = $controller->index(
            request(),
            app(SymbolService::class),
            app(BotListService::class),
            $telegramPairingService
        );
        $indexData = $indexView->getData();
        $indexSymbolInfo = $indexData['botSymbolMetadata'][$bot->id] ?? null;

        $this->assertNotNull($indexSymbolInfo);
        $this->assertSame('https://example.com/btc-logo.png', $indexSymbolInfo->logo_url);

        $showView = $controller->show(
            $bot,
            app(BotDetailSnapshotService::class),
            app(BotClosedPnlHistoryService::class),
            app(BotInitialMarginHistoryService::class),
            app(BotCompoundingMarginHistoryService::class),
            app(BotLeverageHistoryService::class),
            app(BotPerformanceBreakdownService::class),
            app(SymbolService::class),
            app(BotTradingDaysService::class)
        );
        $showData = $showView->getData();
        $showSymbolInfo = $showData['botSymbolInfo'] ?? null;

        $this->assertNotNull($showSymbolInfo);
        $this->assertSame('https://example.com/btc-logo.png', $showSymbolInfo->logo_url);
    }

    public function test_user_snapshot_preserves_history_when_the_exchange_does_not_verify_an_open_position(): void
    {
        $this->mockExchangePositionLookup([
            'data' => ['positionAmt' => 0],
        ], '42272.85');

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 42125.25,
            'contracts' => 0.125,
            'pnl' => 18.45,
        ]);

        BotPositionPnl::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'amount' => 11.2,
            'created_at' => now()->subMinute(),
            'updated_at' => now()->subMinute(),
        ]);

        BotPositionPnl::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'amount' => 17.8,
            'created_at' => now()->subSeconds(30),
            'updated_at' => now()->subSeconds(30),
        ]);

        $response = $this
            ->actingAs($user)
            ->getJson(route('user.bots.snapshot', $bot));

        $response
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'has_active_position' => true,
                    'active_position' => [
                        'id' => $position->id,
                        'type' => 'long',
                        'side' => 'buy',
                        'unrealized_pnl' => null,
                        'pnl_status' => 'unavailable',
                    ],
                ],
            ])
            ->assertJsonPath('data.active_position.entry_price', 42125.25)
            ->assertJsonPath('data.active_position.contracts', 0.125)
            ->assertJsonPath('data.active_position.pnl_change', null)
            ->assertJsonStructure(['data' => ['active_position' => ['calculated_at', 'last_tracked_at']]])
            ->assertJsonPath('data.pnl_history.0.amount', 17.8)
            ->assertJsonPath('data.pnl_history.1.amount', 11.2)
            ->assertJsonCount(2, 'data.pnl_history');
    }

    public function test_user_snapshot_uses_scaled_exchange_position_for_current_pnl_and_roi(): void
    {
        $this->mockExchangePositionLookup([
            'ok' => true,
            'data' => [
                'positionAmt' => '-661.3',
                'markPrice' => '0.6646',
                'unRealizedProfit' => '26.90',
                'positionInitialMargin' => '43.95',
                'isolatedMargin' => '101.45',
            ],
        ], '999');

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'VIRTUALUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'VIRTUALUSDT',
            'order_size' => 399.94,
            'leverage' => 10,
        ]);

        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'sell',
            'type' => 'short',
            'price_entry' => 0.70528,
            'contracts' => 661.3,
            'pnl' => 0,
            'opening_data' => [
                'manual_added_margin_total' => 57.50,
                'scale_in_margin_total' => 6.65,
            ],
        ]);

        $response = $this
            ->actingAs($user)
            ->getJson(route('user.bots.snapshot', $bot));

        $response
            ->assertOk()
            ->assertJsonPath('data.active_position.contracts', 661.3)
            ->assertJsonPath('data.active_position.unrealized_pnl', 26.9)
            ->assertJsonPath('data.active_position.position_initial_margin', 43.95)
            ->assertJsonPath('data.active_position.unrealized_roi_percentage', 61.2059);
    }

    public function test_user_snapshot_withholds_roi_without_verified_position_margin(): void
    {
        $this->mockExchangePositionLookup([
            'data' => ['positionAmt' => 0],
        ], '19');

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'leverage' => 10,
        ]);

        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'sell',
            'type' => 'short',
            'price_entry' => 19.7037,
            'contracts' => 35.526,
            'pnl' => 0,
            'opening_data' => [
                'manual_added_margin_total' => 100,
                'scale_in_margin_total' => 20,
            ],
        ]);

        $response = $this
            ->actingAs($user)
            ->getJson(route('user.bots.snapshot', $bot));

        $response
            ->assertOk()
            ->assertJsonPath('data.active_position.unrealized_pnl', null)
            ->assertJsonPath('data.active_position.position_initial_margin', null)
            ->assertJsonPath('data.active_position.unrealized_roi_percentage', null);
    }

    public function test_user_spot_snapshot_uses_bot_cost_basis_instead_of_unrelated_account_holdings(): void
    {
        $this->mockExchangePositionLookup([
            'ok' => true,
            'data' => ['baseAmount' => 10],
        ], '120');

        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
            'driver' => 'binance_spot',
            'vendor' => 'binance',
            'market_type' => 'spot',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'leverage' => 1,
            'margin_mode' => null,
        ]);

        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'contracts' => 2,
            'pnl' => 0,
            'opening_data' => ['scale_in_investment_total' => 50],
        ]);

        $response = $this
            ->actingAs($user)
            ->getJson(route('user.bots.snapshot', $bot));

        $response
            ->assertOk()
            ->assertJsonPath('data.active_position.contracts', 2)
            ->assertJsonPath('data.active_position.entry_price', 100)
            ->assertJsonPath('data.active_position.current_price', 120)
            ->assertJsonPath('data.active_position.position_cost_basis', 200)
            ->assertJsonPath('data.active_position.unrealized_pnl', 40)
            ->assertJsonPath('data.active_position.unrealized_roi_percentage', 20);
    }

    public function test_user_snapshot_withholds_current_pnl_while_manual_close_is_unfinalized(): void
    {
        $this->mockExchangePositionLookup([
            'data' => ['positionAmt' => 0],
        ], '42272.85');

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 42125.25,
            'contracts' => 0.125,
            'pnl' => 18.45,
            'is_manual_close' => true,
            'close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'close_status' => null,
            'close_requested_at' => now(),
        ]);

        $response = $this
            ->actingAs($user)
            ->getJson(route('user.bots.snapshot', $bot));

        $response
            ->assertOk()
            ->assertJsonPath('data.has_active_position', true)
            ->assertJsonPath('data.active_position.id', $position->id)
            ->assertJsonPath('data.active_position.unrealized_pnl', null)
            ->assertJsonCount(0, 'data.pnl_history');
    }

    public function test_share_page_counts_only_active_copiers_excluding_disabled_ones(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $planId = DB::table('subscriptions')->where('user_id', $user->id)->value('plan_id');
        DB::table('plans')->where('id', $planId)->update(['allow_bot_sharing' => true]);
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        $share = BotShare::query()->create([
            'parent_bot_id' => $bot->id,
            'owner_user_id' => $user->id,
            'share_code' => 'active-count-test',
            'status' => 'active',
        ]);

        $copierUser = $this->createSubscribedUser();
        $copierAccount = $this->createExchangeApiKey($copierUser, $exchange);
        $childBot = $this->createBot($copierUser, $copierAccount, [
            'parent_bot_id' => $bot->id,
            'is_child_bot' => true,
            'status' => 1,
        ]);

        BotCopier::query()->create([
            'share_id' => $share->id,
            'parent_bot_id' => $bot->id,
            'child_bot_id' => $childBot->id,
            'copier_user_id' => $copierUser->id,
            'status' => 'active',
        ]);

        $disabledChildBot = $this->createBot($copierUser, $copierAccount, [
            'parent_bot_id' => $bot->id,
            'is_child_bot' => true,
            'status' => 0,
        ]);

        BotCopier::query()->create([
            'share_id' => $share->id,
            'parent_bot_id' => $bot->id,
            'child_bot_id' => $disabledChildBot->id,
            'copier_user_id' => $copierUser->id,
            'status' => 'paused',
        ]);

        // PHASE4_TEST_SCHEMA_BOT_SCHEDULED_ACTIONS
        // Shared bot UI queries pending scheduled actions while rendering.
        // This focused SQLite fixture does not run the full production migration set.
        if (!\Illuminate\Support\Facades\Schema::hasTable('bot_scheduled_actions')) {
            \Illuminate\Support\Facades\Schema::create(
                'bot_scheduled_actions',
                function (\Illuminate\Database\Schema\Blueprint $table): void {
                    $table->id();
                    $table->unsignedBigInteger('bot_id')->index();
                    $table->string('status')->default('pending')->index();
                    $table->timestamps();
                }
            );
        }
        // Assert shares page shows only active copiers count
        $this->actingAs($user);
        $response = $this->get(route('user.bots.shares.index', $bot));
        $response->assertOk();
        $response->assertSee('Active Copiers (1)');  // not (2) because disabled excluded

        // Assert bot show page tab badge shows only active copiers count
        $controller = app(BotController::class);
        $view = $controller->show(
            $bot->fresh(),
            app(BotDetailSnapshotService::class),
            app(BotClosedPnlHistoryService::class),
            app(BotInitialMarginHistoryService::class),
            app(BotCompoundingMarginHistoryService::class),
            app(BotLeverageHistoryService::class),
            app(BotPerformanceBreakdownService::class),
            app(SymbolService::class),
            app(BotTradingDaysService::class)
        );
        $this->assertSame(1, (int) $view->getData()['bot']->active_copiers_count);

        // Assert display service returns all copiers (table shows all, count is separate)
        $copierData = app(BotCopierDisplayService::class)->copiersForParent($bot);
        $this->assertSame(2, $copierData->total());
    }

    protected function mockExchangePositionLookup(array $positionResponse, string $latestPrice = '0'): void
    {
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->allows('position')->andReturn($positionResponse);
        $adapter->allows('symbolInfo')->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.001',
                    'maxQty' => '1000',
                    'stepSize' => '0.001',
                ],
            ],
        ]);
        $adapter->allows('latestPrice')->andReturn($latestPrice);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);

        $this->app->instance(ExchangeManager::class, $manager);
    }
}
