<?php

namespace Tests\Unit\TradingBots;

use App\Models\BotPosition;
use App\Models\UserBotDashboardMetric;
use App\Services\TradingBots\UserBotDashboardMetricService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class UserBotDashboardMetricServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();

        Schema::dropIfExists('user_bot_dashboard_metrics');
        Schema::create('user_bot_dashboard_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('total_bots')->default(0);
            $table->unsignedInteger('active_bots')->default(0);
            $table->unsignedInteger('total_trades')->default(0);
            $table->unsignedInteger('total_wins')->default(0);
            $table->unsignedInteger('total_losses')->default(0);
            $table->decimal('cumulative_pnl', 24, 8)->default(0);
            $table->decimal('win_rate', 8, 4)->nullable();
            $table->json('chart_data')->nullable();
            $table->timestamp('calculated_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_refresh_all_caches_overall_real_bot_performance_from_database_only(): void
    {
        $user = $this->createSubscribedUser();
        $exchange = $this->createExchange();
        $account = $this->createExchangeApiKey($user, $exchange);

        $activeBot = $this->createBot($user, $account, ['status' => true]);
        $pausedBot = $this->createBot($user, $account, [
            'name' => 'Paused Bot',
            'hash' => 'paused-metric-bot',
            'status' => false,
        ]);

        BotPosition::query()->create([
            'bot_id' => $activeBot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'price_exit' => 110,
            'contracts' => 1,
            'pnl' => 12,
        ]);

        BotPosition::query()->create([
            'bot_id' => $pausedBot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'price_exit' => 95,
            'contracts' => 1,
            'pnl' => -4,
        ]);

        // Open position must not count toward cached closed-trade performance.
        BotPosition::query()->create([
            'bot_id' => $activeBot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'price_exit' => null,
            'contracts' => 1,
            'pnl' => 999,
        ]);

        // A position awaiting authoritative exchange close reconciliation is
        // deliberately excluded, matching authenticated bot metrics semantics.
        BotPosition::query()->create([
            'bot_id' => $activeBot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'price_exit' => 120,
            'contracts' => 1,
            'pnl' => 25,
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
        ]);

        $updated = app(UserBotDashboardMetricService::class)->refreshAll();

        $this->assertSame(1, $updated);

        $metric = UserBotDashboardMetric::query()
            ->where('user_id', $user->id)
            ->firstOrFail();

        $this->assertSame(2, $metric->total_bots);
        $this->assertSame(1, $metric->active_bots);
        $this->assertSame(2, $metric->total_trades);
        $this->assertSame(1, $metric->total_wins);
        $this->assertSame(1, $metric->total_losses);
        $this->assertSame(8.0, (float) $metric->cumulative_pnl);
        $this->assertSame(50.0, (float) $metric->win_rate);
        $this->assertNotNull($metric->calculated_at);

        $chartData = $metric->chart_data;
        $this->assertIsArray($chartData);
        $this->assertCount(365, $chartData['equity_curve']);
        $this->assertSame(8.0, (float) collect($chartData['equity_curve'])->last()['value']);
        $this->assertCount(12, $chartData['monthly_pnl']);
        $this->assertSame(8.0, (float) collect($chartData['monthly_pnl'])->last()['value']);
        $this->assertCount(2, $chartData['bot_contributions']);
        $this->assertSame(12.0, (float) $chartData['bot_contributions'][0]['value']);
        $this->assertSame(-4.0, (float) $chartData['bot_contributions'][1]['value']);
    }

    public function test_read_only_dashboard_snapshot_includes_multi_target_closes_without_writing_cache(): void
    {
        $user = $this->createSubscribedUser();
        $otherUser = $this->createSubscribedUser();
        $exchange = $this->createExchange();
        $account = $this->createExchangeApiKey($user, $exchange);
        $otherAccount = $this->createExchangeApiKey($otherUser, $exchange);
        $bot = $this->createBot($user, $account);
        $otherBot = $this->createBot($otherUser, $otherAccount, [
            'hash' => 'other-dashboard-bot',
            'name' => 'Other dashboard bot',
        ]);

        foreach ([12, -4] as $pnl) {
            BotPosition::query()->create([
                'bot_id' => $bot->id,
                'side' => 'buy', 'type' => 'long',
                'price_entry' => 100, 'price_exit' => 101,
                'contracts' => 1, 'pnl' => $pnl,
            ]);
        }
        BotPosition::query()->create([
            'bot_id' => $otherBot->id,
            'side' => 'buy', 'type' => 'long',
            'price_entry' => 100, 'price_exit' => 101,
            'contracts' => 1, 'pnl' => 900,
        ]);
        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy', 'type' => 'long',
            'price_entry' => 100, 'price_exit' => null,
            'contracts' => 1, 'pnl' => 999,
        ]);

        $snapshot = app(UserBotDashboardMetricService::class)->readOnlySnapshotForUser($user->id);

        $this->assertFalse($snapshot->exists, 'Read-only fallback must not persist its results.');
        $this->assertSame(0, UserBotDashboardMetric::query()->count());
        $this->assertSame(1, $snapshot->total_bots);
        $this->assertSame(2, $snapshot->total_trades);
        $this->assertSame(1, $snapshot->total_wins);
        $this->assertSame(1, $snapshot->total_losses);
        $this->assertSame(8.0, (float) $snapshot->cumulative_pnl);
        $this->assertCount(365, $snapshot->chart_data['equity_curve']);
        $this->assertSame(8.0, (float) collect($snapshot->chart_data['equity_curve'])->last()['value']);
        $this->assertSame(8.0, (float) $snapshot->chart_data['bot_contributions'][0]['value']);
    }

    public function test_workspace_is_owner_scoped_and_exposes_only_safe_recorded_activity(): void
    {
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        $user = $this->createSubscribedUser();
        $other = $this->createSubscribedUser();
        $exchange = $this->createExchange();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['name' => 'Owned dashboard bot']);
        $foreign = $this->createBot($other, $this->createExchangeApiKey($other, $exchange), ['name' => 'Private foreign bot']);
        foreach ([$bot, $foreign] as $row) {
            \Illuminate\Support\Facades\DB::table('bot_histories')->insert([
                'bot_id' => $row->id, 'type' => 'buy', 'name' => 'Entry recorded',
                'description' => 'private-secret Activity source: TradingView.',
                'pnl' => 2, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $workspace = app(UserBotDashboardMetricService::class)->workspaceForUser($user);
        $this->assertSame([$bot->id], $workspace['bots']->pluck('id')->all());
        $this->assertCount(1, $workspace['activity']);
        $this->assertSame('tradingview', $workspace['activity'][0]['source']);
        $this->assertStringNotContainsString('private-secret', json_encode($workspace['activity']));
        $this->assertStringNotContainsString('Private foreign', json_encode($workspace['activity']));
        $this->assertSame('BTCUSDT', $workspace['allocation']['pair_allocations'][0]['symbol']);
        $this->assertSame(0, UserBotDashboardMetric::query()->count());
    }

    public function test_yearly_cache_uses_shared_daily_drawdown_rule_and_real_positions_only(): void
    {
        $user = $this->createSubscribedUser();
        $exchange = $this->createExchange();
        $bot = $this->createBot($user, $this->createExchangeApiKey($user, $exchange));
        foreach ([10, -4, 1] as $index => $pnl) {
            BotPosition::query()->create([
                'bot_id' => $bot->id, 'side' => 'buy', 'type' => 'long',
                'price_entry' => 100, 'price_exit' => 101, 'contracts' => 1, 'pnl' => $pnl,
                'close_synced_at' => now()->subDays(3 - $index),
            ]);
        }
        $snapshot = app(UserBotDashboardMetricService::class)->readOnlySnapshotForUser($user->id);
        $this->assertCount(365, $snapshot->chart_data['equity_curve']);
        $this->assertSame(4.0, (float) $snapshot->chart_data['summary']['max_drawdown']);
        $this->assertSame(7.0, (float) $snapshot->cumulative_pnl);
        $this->assertSame(7.0, (float) collect($snapshot->chart_data['equity_curve'])->last()['value']);
        $this->assertSame(0, UserBotDashboardMetric::query()->count());
    }

    public function test_refresh_all_resets_existing_cache_after_user_deletes_last_bot(): void
    {
        $user = $this->createSubscribedUser();
        $exchange = $this->createExchange();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        app(UserBotDashboardMetricService::class)->refreshAll();
        $this->assertSame(
            1,
            UserBotDashboardMetric::query()->where('user_id', $user->id)->value('total_bots')
        );

        $bot->delete();

        app(UserBotDashboardMetricService::class)->refreshAll();

        $metric = UserBotDashboardMetric::query()
            ->where('user_id', $user->id)
            ->firstOrFail();

        $this->assertSame(0, $metric->total_bots);
        $this->assertSame(0, $metric->active_bots);
        $this->assertSame(0, $metric->total_trades);
        $this->assertSame(0.0, (float) $metric->cumulative_pnl);
        $this->assertNull($metric->win_rate);
        $this->assertSame([], $metric->chart_data['bot_contributions']);
        $this->assertSame(0.0, (float) collect($metric->chart_data['equity_curve'])->last()['value']);
    }
}
