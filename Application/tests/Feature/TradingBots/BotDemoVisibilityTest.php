<?php

namespace Tests\Feature\TradingBots;

use App\Models\Admin;
use App\Services\TradingBots\BotActivityLogService;
use App\Services\TradingBots\BotDemoVisibilityService;
use App\Services\TradingBots\BotListService;
use App\Services\TradingBots\BotPerformanceBreakdownService;
use App\Services\TradingBots\BotPositionOverviewCountService;
use App\Services\TradingBots\ExchangeAccountService;
use App\Services\TradingBots\UserBotDashboardMetricService;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotDemoVisibilityTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
        (require database_path('migrations/2026_11_13_000001_add_bot_demo_from_month_to_users.php'))->up();
    }

    public function test_admin_and_command_share_a_reversible_user_cutoff(): void
    {
        $user = $this->createSubscribedUser();
        $other = $this->createSubscribedUser();
        $route = route('admin.users.bot-demo-visibility', $user);

        $this->actingAs($user)->post($route, ['action' => 'apply', 'from_month' => '2026-09'])
            ->assertRedirect(route('admin.login'));
        $this->assertNull($user->fresh()->bot_demo_from_month);

        $admin = (new Admin())->forceFill(['id' => 1, 'google2fa_status' => false]);
        $this->actingAs($admin, 'admin')->post($route, ['action' => 'apply', 'from_month' => '2026-13'])
            ->assertSessionHasErrors('from_month');
        $this->post($route, ['action' => 'apply', 'from_month' => '2026-09'])->assertRedirect(route('admin.users.edit', $user));
        $this->assertSame('2026-09', $user->fresh()->bot_demo_from_month);
        $this->assertNull($other->fresh()->bot_demo_from_month);

        $this->artisan('bots:demo-visibility', ['email' => $user->email, '--from' => '2026-10'])->assertSuccessful();
        $this->assertSame('2026-10', $user->fresh()->bot_demo_from_month);
        $this->post($route, ['action' => 'restore', 'from_month' => 'ignored'])->assertRedirect();
        $this->assertNull($user->fresh()->bot_demo_from_month);
    }

    public function test_cutoff_filters_history_and_totals_and_restore_recovers_the_original_view(): void
    {
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $this->createExchange());
        $old = $this->createBot($user, $account)->forceFill(['created_at' => '2026-08-30 12:00:00']);
        $old->save();
        $bot = $this->createBot($user, $account, ['cumulative_pnl' => 12, 'total_trades' => 2, 'total_wins' => 2])
            ->forceFill(['created_at' => '2026-09-01 00:00:00']);
        $bot->save();
        $position = ['side' => 'buy', 'type' => 'long', 'price_entry' => 100, 'contracts' => 1];
        foreach ([[$old, 20, '2026-10-01'], [$bot, 9, '2026-08-30'], [$bot, 3, '2026-09-01']] as [$owner, $pnl, $date]) {
            $owner->positions()->create($position + ['price_exit' => 100 + $pnl, 'pnl' => $pnl, 'close_synced_at' => $date]);
        }
        $bot->positions()->create($position);
        foreach (['2026-08-30', '2026-09-01'] as $date) {
            $bot->histories()->create(['name' => 'close_success', 'type' => 'trade', 'description' => $date])
                ->forceFill(['created_at' => $date])->save();
        }

        $this->artisan('bots:demo-visibility', ['email' => $user->email, '--from' => '2026-09'])->assertSuccessful();
        $user->refresh();
        $visibility = app(BotDemoVisibilityService::class);
        $cutoff = $visibility->cutoff($user);
        $this->assertFalse($visibility->allowsBot($old, $cutoff));
        $this->actingAs($user)->get(route('user.bots.show', $old))->assertNotFound();
        $this->get(route('user.bots.logs', $old))->assertNotFound();
        $list = app(BotListService::class);
        $accounts = app(ExchangeAccountService::class);
        $this->assertSame(1, $accounts->listForUser($user)->sole()->bots_count);
        $this->assertSame([$bot->id], $list->listForUser($user, ['order' => 'profit'])->getCollection()->modelKeys());
        $this->assertEquals(3, $list->listForUser($user)->first()->cumulative_pnl);
        $this->assertSame($bot->id, $list->listForUser($user, ['order' => 'growth'])->first()->id);
        $this->assertSame($bot->id, $list->listForUser($user, ['order' => 'win_rate'])->first()->id);
        $this->assertEquals(3, $list->summaryForUser($user)['cumulative_pnl']);
        $this->assertEquals(3, app(BotPerformanceBreakdownService::class)->metricsData($bot, $cutoff)['summary_cumulative_pnl']);
        $this->assertEquals(3, app(UserBotDashboardMetricService::class)->readOnlySnapshotForUser($user->id, $cutoff)->cumulative_pnl);
        $this->assertSame(['open' => 1, 'pending' => 0, 'history' => 1], app(BotPositionOverviewCountService::class)->forBot($bot, cutoff: $cutoff));
        $this->assertSame(['2026-09-01'], app(BotActivityLogService::class)->recentForBot($bot, cutoff: $cutoff)->pluck('description')->all());

        $this->artisan('bots:demo-visibility', ['email' => $user->email, '--restore' => true])->assertSuccessful();
        $this->assertNull($user->fresh()->bot_demo_from_month);
        $this->assertSame(2, $list->listForUser($user->fresh())->total());
        $this->assertSame(2, $accounts->listForUser($user->fresh())->sole()->bots_count);
        $this->assertSame(3, $bot->positions()->count());
        $this->assertTrue($old->fresh()->isActive());
    }
}
