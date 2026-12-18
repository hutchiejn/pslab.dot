<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotPosition;
use App\Services\TradingBots\BotPositionOverviewCountService;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotPositionOverviewCountServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
    }

    private function createPosition(int $botId, array $attributes = []): BotPosition
    {
        return BotPosition::query()->create(array_merge([
            'bot_id' => $botId,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 2500,
            'contracts' => 0.01,
            'pnl' => 0,
        ], $attributes));
    }

    public function test_counts_include_every_page_without_counting_unfinalized_closes_as_history(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['symbol' => 'ETHUSDT']);
        $other = $this->createBot($user, $account, ['symbol' => 'ETHUSDT']);

        // More than one paginator page of real historical positions.
        for ($i = 0; $i < 27; $i++) {
            $this->createPosition($bot->id, [
                'price_exit' => 2501,
                'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
                'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            ]);
        }
        // An exchange-closed record can be history even without a recorded exit price.
        $this->createPosition($bot->id, [
            'close_source' => BotPosition::CLOSE_SOURCE_EXCHANGE_AUTO_CLOSED,
        ]);
        $this->createPosition($bot->id);
        $this->createPosition($bot->id);
        $this->createPosition($bot->id, ['close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC]);
        $this->createPosition($bot->id, ['close_status' => BotPosition::CLOSE_STATUS_SYNC_FAILED, 'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL]);
        $this->createPosition($bot->id, ['close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI]);
        $this->createPosition($other->id, ['price_exit' => 2501, 'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL]);

        $counts = app(BotPositionOverviewCountService::class)->forBot($bot);
        $this->assertSame(['open' => 2, 'pending' => 3, 'history' => 28], $counts);
        $this->assertSame(33, array_sum($counts));
        $this->assertSame(20, $bot->positions()->latest()->paginate(20)->count());
        $this->assertSame(['open' => 0, 'pending' => 0, 'history' => 1], app(BotPositionOverviewCountService::class)->forBot($other));
    }

    public function test_server_status_and_exchange_filters_match_global_counts_before_pagination(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['symbol' => 'ETHUSDT']);
        $other = $this->createBot($user, $account);
        $targetA = $bot->executionTargets()->create([
            'exchange_api_key_id' => $account->id, 'order_size' => 100, 'leverage' => 2, 'enabled' => true,
        ]);
        $accountB = $this->createExchangeApiKey($user, $exchange, ['name' => 'Second test account']);
        $targetB = $bot->executionTargets()->create([
            'exchange_api_key_id' => $accountB->id, 'order_size' => 100, 'leverage' => 2, 'enabled' => true,
        ]);

        // The one open position is older than the most recent 20 historical records.
        $open = $this->createPosition($bot->id, ['bot_execution_target_id' => $targetA->id]);
        for ($i = 0; $i < 31; $i++) {
            $this->createPosition($bot->id, [
                'bot_execution_target_id' => $i % 2 === 0 ? $targetA->id : $targetB->id,
                'price_exit' => 2501,
                'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
                'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            ]);
        }
        $this->createPosition($bot->id, [
            'bot_execution_target_id' => $targetB->id,
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
        ]);
        // SQL's three-valued NULL logic must not cause unclosed rows to disappear.
        $this->createPosition($other->id);

        $svc = app(BotPositionOverviewCountService::class);
        $counts = $svc->forBot($bot);
        $this->assertSame(['open' => 1, 'pending' => 1, 'history' => 31], $counts);
        $this->assertSame(['open' => 1, 'pending' => 0, 'history' => 16], $svc->forBot($bot, $targetA->id));
        $this->assertSame(['open' => 0, 'pending' => 1, 'history' => 15], $svc->forBot($bot, $targetB->id));
        $this->assertSame($open->id, $svc->forBotView($bot, 'open')->firstOrFail()->id);
        $this->assertSame(1, $svc->forBotView($bot, 'open')->paginate(20)->total());
        $this->assertSame(31, $svc->forBotView($bot, 'history')->paginate(20)->total());
        $this->assertSame(1, $svc->forBotView($bot, 'pending', $targetB->id)->count());
        $this->assertSame(0, $svc->forBotView($bot, 'open', $targetB->id)->count());
        $this->assertSame(16, $svc->forBotView($bot, 'history', $targetA->id)->count());
        $this->assertSame(15, $svc->forBotView($bot, 'history', $targetB->id)->count());
        $this->assertSame(1, $svc->forBotView($bot, 'invalid')->count());
    }

    public function test_pending_manual_close_overrides_history_even_with_close_source(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);
        $this->createPosition($bot->id, ['close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI]);
        $this->createPosition($bot->id, ['close_status' => BotPosition::CLOSE_STATUS_SYNC_FAILED, 'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL]);
        $this->createPosition($bot->id, ['close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL]);
        $svc = app(BotPositionOverviewCountService::class);
        $this->assertSame(['open' => 0, 'pending' => 2, 'history' => 1], $svc->forBot($bot));
        $this->assertSame(2, $svc->forBotView($bot, 'pending')->count());
        $this->assertSame(1, $svc->forBotView($bot, 'history')->count());
        $this->assertSame(0, $svc->forBotView($bot, 'open')->count());
    }

    public function test_empty_bot_has_zero_counts(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        $this->assertSame(['open' => 0, 'pending' => 0, 'history' => 0], app(BotPositionOverviewCountService::class)->forBot($bot));
    }

    public function test_bot_details_distinguishes_all_page_totals_from_current_page_visibility(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/User/BotController.php'));
        $showView = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $positionExplorer = file_get_contents(resource_path('views/user/bots/partials/position-explorer.blade.php'));

        // The shared fragment contains the position counts and filter controls.
        // Check that Bot Details includes it before asserting against both sources.
        $this->assertStringContainsString("@include('user.bots.partials.position-explorer')", $showView);
        $view = $showView . "\n" . $positionExplorer;

        $this->assertStringContainsString('BotPositionOverviewCountService::class', $controller);
        $this->assertStringContainsString("'positionCounts',", $controller);
        $this->assertStringContainsString("->paginate(20, ['*'], 'positions_page')", $controller);
        foreach (['open', 'pending', 'history'] as $state) {
            $this->assertStringContainsString("{{ \$positionCounts['{$state}'] }}", $view);
        }
        $this->assertStringContainsString('Position counts across all pages', $view);
        $this->assertStringContainsString('forBot($bot, $targetId, $demoCutoff)', $controller);
        $this->assertStringContainsString('Filters apply before pagination', $view);
        $this->assertStringNotContainsString("\$pagePositionCounts['open']", $view);
        $this->assertStringContainsString('forBotView($bot, $positionView, $targetId, $demoCutoff)', $controller);
        $this->assertStringContainsString('name="position_exchange"', $view);
        $this->assertStringContainsString("'positions_page' => 1", $view);
    }
}
