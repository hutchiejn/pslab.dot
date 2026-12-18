<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotPosition;
use App\Services\TradingBots\BotDetailTargetOverviewService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotDetailTargetOverviewTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();

        // The minimal lifecycle fixture predates the independent-allocation columns.
        Schema::table('bot_execution_targets', function (Blueprint $table): void {
            foreach (['investment_type', 'order_size'] as $column) {
                if (!Schema::hasColumn('bot_execution_targets', $column)) {
                    if ($column === 'investment_type') $table->string($column)->default('Fixed');
                    else $table->decimal($column, 24, 8)->default(0);
                }
            }
            if (!Schema::hasColumn('bot_execution_targets', 'leverage')) {
                $table->unsignedInteger('leverage')->default(1);
            }
            if (!Schema::hasColumn('bot_execution_targets', 'compounding_percentage')) {
                $table->decimal('compounding_percentage', 5, 2)->default(0);
            }
        });
    }

    public function test_overall_totals_include_both_targets_without_misattributing_legacy_history(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $primary = $this->createExchangeApiKey($user, $exchange, ['name' => 'Account A']);
        $secondary = $this->createExchangeApiKey($user, $exchange, ['name' => 'Account B']);
        $bot = $this->createBot($user, $primary);
        $one = $this->target($bot->id, $primary->id, 250, 5);
        $two = $this->target($bot->id, $secondary->id, 375, 5);
        $this->position($bot->id, $one, 12.75);
        $this->position($bot->id, $two, -3.25);
        $this->position($bot->id, null, 1.50);

        $result = app(BotDetailTargetOverviewService::class)->forBot($bot);
        $this->assertSame(2, $result['configured_count']);
        $this->assertEqualsWithDelta(125, $result['combined_initial_margin'], 0.001);
        $this->assertEqualsWithDelta(625, $result['combined_entry_notional'], 0.001);
        $this->assertEqualsWithDelta(11, $result['overall']['closed_pnl'], 0.001);
        $this->assertSame(3, $result['overall']['closed_trades']);
        $this->assertTrue($result['has_unattributed_history']);

        $targets = collect($result['targets'])->keyBy('key');
        $this->assertEqualsWithDelta(12.75, $targets['target-' . $one]['statistics']['closed_pnl'], 0.001);
        $this->assertEqualsWithDelta(-3.25, $targets['target-' . $two]['statistics']['closed_pnl'], 0.001);
        $this->assertEqualsWithDelta(1.5, $targets['unassigned']['statistics']['closed_pnl'], 0.001);
        $this->assertSame(2, $targets->filter(fn ($row) => $row['target_id'] !== null)->count());
    }

    public function test_pending_and_failed_closes_never_enter_closed_statistics(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);
        $target = $this->target($bot->id, $account->id, 300, 3);

        $this->position($bot->id, $target, 8.25);
        $this->position($bot->id, $target, 800, BotPosition::CLOSE_STATUS_PENDING_SYNC);
        $this->position($bot->id, $target, 900, BotPosition::CLOSE_STATUS_SYNC_FAILED);

        $result = app(BotDetailTargetOverviewService::class)->forBot($bot);
        $this->assertSame(1, $result['overall']['closed_trades']);
        $this->assertSame(2, $result['overall']['open_records']);
        $this->assertEqualsWithDelta(8.25, $result['overall']['closed_pnl'], 0.001);
        $this->assertSame(1, $result['overall']['wins']);
        $this->assertEqualsWithDelta(100, $result['overall']['win_rate'], 0.001);
    }

    public function test_legacy_single_account_bot_is_a_separate_fallback_not_a_missing_target(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['order_size' => 500, 'leverage' => 5]);
        $this->position($bot->id, null, 4.75);

        $result = app(BotDetailTargetOverviewService::class)->forBot($bot);
        $this->assertSame(1, $result['configured_count']);
        $this->assertSame('legacy', $result['targets'][0]['key']);
        $this->assertFalse($result['has_unattributed_history']);
        $this->assertEqualsWithDelta(100, $result['combined_initial_margin'], 0.001);
        $this->assertSame(1, $result['targets'][0]['statistics']['closed_trades']);
    }

    public function test_existing_detail_actions_are_not_removed_by_the_new_overview(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        foreach (['#botOpenPositionModal', '#botClosePositionConfirmModal', '#botScaleInModal',
            '#botScheduleActionModal', 'botDetailTabs', 'botChartTabs',
            'partials.trading-bots.webhook-setup', 'botTargetPriceNoticeModal',
            'rotateWebhookTokenConfirmModal', 'botScheduledActionsCollapse',
            'user.bots.partials.target-overview'] as $marker) {
            $this->assertStringContainsString($marker, $view, $marker);
        }
    }

    private function target(int $botId, int $accountId, int $notional, int $leverage): int
    {
        return DB::table('bot_execution_targets')->insertGetId([
            'bot_id' => $botId, 'exchange_api_key_id' => $accountId,
            'order_size' => $notional, 'leverage' => $leverage,
            'investment_type' => 'Fixed', 'compounding_percentage' => 0,
            'enabled' => true, 'position_sync_state' => 'ready',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function position(int $botId, ?int $targetId, float $pnl, ?string $closeStatus = null): void
    {
        DB::table('bot_positions')->insert([
            'bot_id' => $botId, 'bot_execution_target_id' => $targetId,
            'side' => 'buy', 'type' => 'long', 'price_entry' => 100,
            'price_exit' => $closeStatus === null ? 110 : null,
            'contracts' => 1, 'pnl' => $pnl,
            'close_status' => $closeStatus,
            'created_at' => now()->subDay(), 'updated_at' => now(),
        ]);
    }
}
