<?php

namespace Tests\Feature\TradingBots;

use App\Http\Controllers\GlobalController;
use App\Http\Controllers\LandingController;
use App\Models\Settings;
use App\Services\Trading\StrategyPerformanceTableService;
use App\Services\TradingBots\MarketplaceAvailabilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class MarketplaceAvailabilityControlTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_marketplace_is_available_when_enabled_and_an_eligible_bot_exists(): void
    {
        $bot = $this->createPublicBot();

        $this->get(route('public-bots.index'))
            ->assertOk()
            ->assertSee($bot->public_title);

        $this->get(route('public-bots.show', $bot->public_slug))
            ->assertOk()
            ->assertSee($bot->public_title);
    }

    public function test_enabled_marketplace_shows_an_empty_list_when_no_eligible_bot_exists(): void
    {
        $privateBot = $this->createPublicBot([
            'is_public' => false,
            'public_slug' => 'private-marketplace-bot',
        ]);

        $this->get(route('public-bots.index'))->assertOk()
            ->assertSee('No Marketplace bots found')
            ->assertDontSee($privateBot->public_title);
        $this->get(route('public-bots.show', $privateBot->public_slug))->assertNotFound();
    }

    public function test_publication_changes_take_effect_on_the_next_request_and_search_can_be_empty(): void
    {
        $bot = $this->createPublicBot(['is_public' => false]);
        $this->get(route('public-bots.index'))->assertOk()->assertSee('No Marketplace bots found');

        $bot->update(['is_public' => true]);
        $this->get(route('public-bots.index', ['search' => 'no-such-bot']))
            ->assertOk()
            ->assertSee('No Marketplace bots found');

        $bot->update(['status' => false]);
        $this->get(route('public-bots.index'))->assertOk()->assertSee($bot->public_title)
            ->assertSee('Copy unavailable');
        $this->get(route('public-bots.show', $bot->public_slug))->assertOk()
            ->assertSee('Copying is unavailable');

        $bot->update(['status' => true]);
        $this->get(route('public-bots.index'))->assertOk()->assertSee($bot->public_title);

        $bot->update(['is_public' => false]);
        $this->get(route('public-bots.index'))->assertOk()->assertSee('No Marketplace bots found');
    }

    public function test_paused_public_bot_with_locked_metrics_is_discoverable_but_not_copyable(): void
    {
        $bot = $this->createPublicBot([
            'status' => false,
            'public_metrics_require_auth' => true,
        ]);

        $this->get(route('public-bots.index'))->assertOk()
            ->assertSee($bot->public_title)->assertSee('Performance locked')
            ->assertDontSee('All-time PnL');
        $this->get(route('public-bots.show', $bot->public_slug))->assertOk()
            ->assertSee('Sign in to view performance')->assertSee('Copying is unavailable');

        $this->actingAs($bot->user)->get(route('public-bots.index'))->assertOk()
            ->assertSee($bot->public_title)->assertSee('All-time PnL');
        $this->post(route('public-bots.copy', $bot->public_slug))->assertNotFound();
    }

    public function test_public_position_displays_fresh_estimates_and_withholds_stale_pnl(): void
    {
        $bot = $this->createPublicBot();
        $position = $bot->positions()->create([
            'side' => 'buy', 'type' => 'long', 'price_entry' => 100, 'contracts' => 2, 'pnl' => 99,
        ]);
        $point = $position->pnls()->create(['bot_id' => $bot->id, 'amount' => 23.45]);
        $url = route('public-bots.show', $bot->public_slug);

        $this->get($url)->assertOk()->assertSee('Estimated unrealized P&amp;L', false)->assertSee('23.45 USDT');

        $point->forceFill(['created_at' => now()->subMinutes(4)])->save();
        $this->get($url)->assertOk()->assertSee('P&amp;L is stale', false)->assertDontSee('23.45 USDT');
    }

    public function test_marketplace_is_unavailable_when_admin_disables_it_even_with_an_eligible_bot(): void
    {
        $bot = $this->createPublicBot();
        $copier = $this->createSubscribedUser(['email' => 'marketplace-copier@example.com']);

        $this->setMarketplaceEnabled(false);

        $this->get(route('public-bots.index'))->assertNotFound();
        $this->get(route('public-bots.show', $bot->public_slug))->assertNotFound();
        $this->actingAs($copier)
            ->post(route('public-bots.copy', $bot->public_slug))
            ->assertNotFound();
    }

    public function test_marketplace_is_unavailable_when_disabled_and_no_eligible_bot_exists(): void
    {
        $this->setMarketplaceEnabled(false);

        $this->get(route('public-bots.index'))->assertNotFound();
    }

    public function test_reenabling_marketplace_restores_access_without_republishing_bot(): void
    {
        $bot = $this->createPublicBot();
        $original = $bot->only(['is_public', 'status', 'public_slug']);

        $this->setMarketplaceEnabled(false);
        $this->get(route('public-bots.index'))->assertNotFound();

        $this->setMarketplaceEnabled(true);
        $this->get(route('public-bots.index'))->assertOk()->assertSee($bot->public_title);

        $this->assertSame($original, $bot->fresh()->only(['is_public', 'status', 'public_slug']));
    }

    public function test_disabling_marketplace_does_not_mutate_existing_copy_runtime_state(): void
    {
        $parent = $this->createPublicBot(['status' => true]);
        $copier = $this->createSubscribedUser(['email' => 'existing-copier@example.com']);
        $exchange = $parent->exchangeApiKey->exchange;
        $copierAccount = $this->createExchangeApiKey($copier, $exchange, ['name' => 'Existing Copier Account']);
        $child = $this->createBot($copier, $copierAccount, [
            'name' => 'Existing Copier Child',
            'is_child_bot' => true,
            'status' => true,
        ]);

        $shareId = DB::table('bot_shares')->insertGetId([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $parent->user_id,
            'share_code' => 'marketplace01',
            'source' => 'marketplace',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $copierId = DB::table('bot_copiers')->insertGetId([
            'share_id' => $shareId,
            'parent_bot_id' => $parent->id,
            'child_bot_id' => $child->id,
            'copier_user_id' => $copier->id,
            'status' => 'active',
            'initial_margin' => 100,
            'total_copied_pnl' => 0,
            'started_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->setMarketplaceEnabled(false);

        $this->assertSame(1, (int) $parent->fresh()->status);
        $this->assertSame(1, (int) $child->fresh()->status);
        $this->assertSame('active', DB::table('bot_shares')->where('id', $shareId)->value('status'));
        $this->assertSame('active', DB::table('bot_copiers')->where('id', $copierId)->value('status'));
    }

    public function test_marketplace_listing_filters_bots_by_the_visitors_plan(): void
    {
        $exchange = $this->createExchange();
        $owner = $this->createSubscribedUser(['email' => 'plan-owner@example.com']);
        $allowedUser = $this->createSubscribedUser(['email' => 'plan-allowed@example.com']);
        $account = $this->createExchangeApiKey($owner, $exchange);
        $allowedPlanId = (int) DB::table('subscriptions')
            ->where('user_id', $allowedUser->id)
            ->value('plan_id');

        $bot = $this->createBot($owner, $account, [
            'is_public' => true,
            'public_title' => 'Plan Restricted Marketplace Bot',
            'public_slug' => 'plan-restricted-marketplace-bot',
            'public_access_plan_ids' => [$allowedPlanId],
        ]);

        $this->get(route('public-bots.index'))->assertOk()
            ->assertSee('No Marketplace bots found')
            ->assertDontSee($bot->public_title);
        $this->get(route('public-bots.show', $bot->public_slug))->assertNotFound();

        $this->actingAs($allowedUser)
            ->get(route('public-bots.index'))
            ->assertOk()
            ->assertSee($bot->public_title);
    }

    public function test_navigation_markup_follows_authoritative_availability_result(): void
    {
        $bot = $this->createPublicBot(['is_public' => false]);
        $this->actingAs($bot->user);
        foreach ([true, false] as $enabled) {
            $this->setMarketplaceEnabled($enabled);
            $this->get(route('public-bots.index'))->assertStatus($enabled ? 200 : 404);
            foreach (['includes.navbar', 'user.includes.navbar'] as $view) {
                $html = view($view)->render();
                $this->assertSame($enabled, str_contains($html, route('public-bots.index')), $view);
            }

            $landing = $this->get(route('home'))->assertOk();
            $this->assertSame($enabled, str_contains($landing->getContent(), '>Browse Marketplace</a>'));
        }
    }

    public function test_homepage_footer_follows_marketplace_availability(): void
    {
        $this->createPublicBot();
        $footerLink = 'href="'.route('public-bots.index').'" class="ldp-footer-link">Marketplace</a>';

        foreach ([true, false] as $enabled) {
            $this->setMarketplaceEnabled($enabled);
            $landing = $this->get(route('home'))->assertOk();
            $this->assertSame($enabled, str_contains($landing->getContent(), $footerLink));
        }
    }

    public function test_strategy_analyzer_lists_only_bots_available_in_the_marketplace(): void
    {
        $publicBot = $this->createPublicBot([
            'public_title' => 'Analyzer Public Marketplace Bot',
            'public_slug' => 'analyzer-public-marketplace-bot',
        ]);
        $privateBot = $this->createPublicBot([
            'is_public' => false,
            'public_title' => 'Analyzer Private Bot',
            'public_slug' => 'analyzer-private-bot',
        ]);

        $view = app(GlobalController::class)->strategyAnalyzer(
            Request::create(route('tools.strategy-analyzer'), 'GET'),
            app(MarketplaceAvailabilityService::class)
        );
        $botTitles = $view->getData()['marketplaceBots']->pluck('public_title');

        $this->assertTrue($botTitles->contains($publicBot->public_title));
        $this->assertFalse($botTitles->contains($privateBot->public_title));
    }

    public function test_strategy_analyzer_calculates_from_public_marketplace_bot_history(): void
    {
        $bot = $this->createPublicBot([
            'public_title' => 'Analyzer Metrics Marketplace Bot',
            'public_slug' => 'analyzer-metrics-marketplace-bot',
        ]);

        DB::table('bot_imported_trades')->insert([
            'bot_id' => $bot->id,
            'source' => 'tradingview_import',
            'source_trade_number' => '1',
            'direction' => 'long',
            'entry_at' => '2026-01-01 00:00:00',
            'exit_at' => '2026-01-02 00:00:00',
            'entry_price' => 100,
            'exit_price' => 110,
            'position_size_value' => 200,
            'net_pnl_usdt' => 20,
            'net_pnl_percent' => 10,
            'source_file_name' => 'marketplace.xlsx',
            'source_file_hash' => str_repeat('a', 64),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = app(LandingController::class)->getStrategyMetrics(
            Request::create('/api/strategy-metrics', 'POST', [
                'strategy_id' => $bot->id,
                'order_size' => 50,
                'leverage' => 4,
            ]),
            app(MarketplaceAvailabilityService::class),
            app(StrategyPerformanceTableService::class)
        );
        $payload = $response->getData(true);

        $this->assertEqualsWithDelta(200.0, $payload['data']['config']['position_size'], 0.000001);
        $this->assertEqualsWithDelta(20.0, $payload['data']['metrics']['net_profit'], 0.000001);
        $this->assertSame($bot->public_title, $payload['data']['strategy']['name']);
        $this->assertStringContainsString('/marketplace/' . $bot->public_slug, $payload['data']['strategy']['url']);
    }

    public function test_non_admin_user_cannot_access_marketplace_global_setting(): void
    {
        $user = $this->createSubscribedUser(['email' => 'not-admin@example.com']);

        $this->actingAs($user)
            ->get(route('admin.settings.general'))
            ->assertRedirect(route('admin.login'));
    }

    private function createPublicBot(array $overrides = [])
    {
        $exchange = $this->createExchange();
        $owner = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($owner, $exchange);

        return $this->createBot($owner, $account, array_merge([
            'is_public' => true,
            'public_title' => 'Marketplace Availability Bot',
            'public_slug' => 'marketplace-availability-bot',
        ], $overrides));
    }

    private function setMarketplaceEnabled(bool $enabled): void
    {
        Settings::updateSettings('actions', [
            'marketplace_status' => $enabled ? 1 : 0,
        ], true);
        Settings::flushCache();
    }
}
