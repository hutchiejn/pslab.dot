<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Models\BotOrderExecution;
use App\Services\AccessStatusService;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\StripeBillingService;
use App\Services\TradingBots\BotPlanPolicyEnforcementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class AdminTradingBotManagementTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_admin_can_grant_execution_settings_for_all_bots_or_an_individual_bot(): void
    {
        $owner = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($owner, $this->createExchange());
        $bot = $this->createBot($owner, $account, ['execution_end_date' => '2000-01-01']);
        $otherBot = $this->createBot($owner, $account, ['symbol' => 'ETHUSDT']);
        $admin = $this->createAdmin();
        $adminSettings = route('admin.trading-bots.settings');
        $adminBots = route('admin.trading-bots.bots');
        $access = route('admin.trading-bots.bots.execution-settings-access', $bot);
        $detail = route('user.bots.show', $bot);
        $settings = [
            'entry-direction' => ['entry_direction' => 'short'],
            'execution-end-date' => ['execution_end_date' => '2099-11-30'],
            'entry-execution-limit' => ['entry_execution_limit' => 2],
        ];
        $globalSettings = [
            'max_leverage' => 20, 'max_fixed_investment' => 1000, 'max_daily_orders' => 20,
            'auto_pause_after_failures' => 5, 'bot_types' => ['oneway' => ['is_enabled' => 1]],
        ];

        View::share('settings', settings());
        $this->actingAs($owner)->post($access, ['execution_settings_editable' => 1])
            ->assertRedirect(route('admin.login'));
        $this->actingAs($admin, 'admin')->get($adminSettings)->assertOk()
            ->assertSee('Allow execution settings for all bots');
        $this->from($adminSettings)->post(route('admin.trading-bots.settings.update'), $globalSettings + [
            'execution_settings_editable' => '0',
        ])->assertRedirect($adminSettings);
        $this->get($adminBots)->assertOk()->assertSee($access, false)->assertSee('Enable execution settings editing');

        $response = $this->actingAs($owner)->get($detail)->assertOk()->assertSee(Bot::EXECUTION_CUTOFF_MESSAGE);
        foreach ($settings as $setting => $value) {
            $response->assertDontSee(route("user.bots.$setting.update", $bot), false);
            $this->patchJson(route("user.bots.$setting.update", $bot), $value)->assertNotFound();
        }
        $this->assertSame('2000-01-01', $bot->fresh()->execution_end_date);

        $this->actingAs($admin, 'admin')->from($adminBots)->post($access, [
            'execution_settings_editable' => 1, 'entry_direction' => 'long',
        ])->assertRedirect($adminBots);
        $this->assertSame('both', $bot->fresh()->entry_direction);
        $this->get($adminBots)->assertOk()->assertSee('Disable execution settings editing');
        $this->actingAs($owner);
        $response = $this->get($detail)->assertOk();
        foreach ($settings as $setting => $value) {
            $url = route("user.bots.$setting.update", $bot);
            $response->assertSee($url, false);
            $this->patch($url, $value)->assertRedirect();
            $this->patchJson(route("user.bots.$setting.update", $otherBot), $value)->assertNotFound();
        }
        $this->assertSame('short', $bot->fresh()->entry_direction);
        $this->assertSame(2, $bot->fresh()->entry_execution_limit);

        $this->actingAs($admin, 'admin')->from($adminBots)->post($access, [
            'execution_settings_editable' => 0,
        ])->assertRedirect($adminBots);
        $this->actingAs($owner)->patchJson(route('user.bots.execution-end-date.update', $bot), [
            'execution_end_date' => null,
        ])->assertNotFound();
        $this->assertSame('2099-11-30', $bot->fresh()->execution_end_date);

        $this->actingAs($admin, 'admin')->from($adminSettings)->post(route('admin.trading-bots.settings.update'), $globalSettings + [
            'execution_settings_editable' => '1',
        ])->assertRedirect($adminSettings);
        $this->actingAs($owner)->get(route('user.bots.show', $otherBot))->assertOk()
            ->assertSee(route('user.bots.entry-execution-limit.update', $otherBot), false);
    }

    public function test_owner_cannot_save_a_first_limit_while_an_entry_is_unsettled(): void
    {
        $owner = $this->createSubscribedUser();
        $bot = $this->createBot($owner, $this->createExchangeApiKey($owner, $this->createExchange()));
        BotOrderExecution::query()->create([
            'bot_id' => $bot->id, 'execution_key' => 'open:unsettled', 'client_order_id' => 'unsettled',
            'source' => 'manual', 'position_type' => 'long', 'side' => 'BUY', 'status' => BotOrderExecution::STATUS_PREPARED,
        ]);

        $this->actingAs($owner)->patchJson(route('user.bots.entry-execution-limit.update', $bot), [
            'entry_execution_limit' => 2,
        ])->assertUnprocessable()->assertJsonValidationErrors('entry_execution_limit');
        $this->assertNull($bot->fresh()->entry_execution_tracking_started_at);
    }

    public function test_owner_cannot_set_a_spot_bots_entry_direction(): void
    {
        $owner = $this->createSubscribedUser();
        $spot = $this->createExchange(['name' => 'Binance Spot']);
        $bot = $this->createBot($owner, $this->createExchangeApiKey($owner, $spot));

        $this->actingAs($owner)->patchJson(route('user.bots.entry-direction.update', $bot), [
            'entry_direction' => 'short',
        ])->assertNotFound();
        $this->patch(route('user.bots.entry-execution-limit.update', $bot), [
            'entry_execution_limit' => 3,
        ])->assertRedirect();
        $this->assertSame(3, $bot->fresh()->entry_execution_limit);
    }

    public function test_admin_users_index_includes_bots_link_for_each_user(): void
    {
        $admin = $this->createAdmin();
        $user = $this->createSubscribedUser();

        $response = $this
            ->actingAs($admin, 'admin')
            ->get(route('admin.users.index'));

        $response->assertOk();
        $response->assertSee(route('admin.trading-bots.bots', ['user' => $user->id]), false);
        $response->assertSee('Bots');
    }

    public function test_admin_bot_list_can_be_filtered_by_user(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');

        $firstUser = $this->createSubscribedUser(['email' => 'first-bot-user@example.com']);
        $secondUser = $this->createSubscribedUser(['email' => 'second-bot-user@example.com']);
        $firstAccount = $this->createExchangeApiKey($firstUser, $exchange, ['name' => 'First Account']);
        $secondAccount = $this->createExchangeApiKey($secondUser, $exchange, ['name' => 'Second Account']);

        $firstBot = $this->createBot($firstUser, $firstAccount, [
            'name' => 'Alpha Bot',
            'margin_mode' => Bot::MARGIN_MODE_CROSS,
        ]);
        $secondBot = $this->createBot($secondUser, $secondAccount, ['name' => 'Bravo Bot']);

        $response = $this
            ->actingAs($admin, 'admin')
            ->get(route('admin.trading-bots.bots', ['user' => $firstUser->id]));

        $response->assertOk();
        $response->assertSee($firstBot->name);
        $response->assertDontSee($secondBot->name);
        $response->assertSee($firstUser->email);
        $response->assertSee('Margin Mode');
        $response->assertSee('Cross');
        $response->assertSee('dropdown-menu dropdown-menu-end shadow-sm', false);
        $response->assertSee('fa fa-ellipsis-h text-muted', false);
    }

    public function test_admin_bot_list_keeps_global_sort_and_links_to_owner_filters(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');

        $firstUser = $this->createSubscribedUser([
            'firstname' => 'Aaron',
            'lastname' => 'Alpha',
            'email' => 'aaron-alpha@example.com',
        ]);
        $secondUser = $this->createSubscribedUser([
            'firstname' => 'Bella',
            'lastname' => 'Bravo',
            'email' => 'bella-bravo@example.com',
        ]);

        $firstAccount = $this->createExchangeApiKey($firstUser, $exchange, ['name' => 'Alpha Account']);
        $secondAccount = $this->createExchangeApiKey($secondUser, $exchange, ['name' => 'Bravo Account']);

        $firstBotOne = $this->createBot($firstUser, $firstAccount, ['name' => 'Alpha Bot One']);
        $firstBotTwo = $this->createBot($firstUser, $firstAccount, ['name' => 'Alpha Bot Two']);
        $secondBot = $this->createBot($secondUser, $secondAccount, ['name' => 'Bravo Bot One']);

        $response = $this
            ->actingAs($admin, 'admin')
            ->get(route('admin.trading-bots.bots'));

        $response->assertOk();
        // Default listing is globally newest-first, irrespective of owner.
        $response->assertSeeInOrder([
            $secondBot->name,
            $firstBotTwo->name,
            $firstBotOne->name,
        ]);
        $response->assertSee($firstUser->email);
        $response->assertSee($secondUser->email);
        $response->assertSee(route('admin.trading-bots.bots', ['user' => $firstUser->id]), false);
        $response->assertSee(route('admin.trading-bots.bots', ['user' => $secondUser->id]), false);

        // Explicit oldest-first selection must continue to work.
        $oldestFirst = $this->actingAs($admin, 'admin')
            ->get(route('admin.trading-bots.bots', ['order' => 'oldest']));
        $oldestFirst->assertOk()->assertSeeInOrder([
            $firstBotOne->name,
            $firstBotTwo->name,
            $secondBot->name,
        ]);
    }

    public function test_admin_bot_list_renders_legacy_plaintext_webhook_tokens_without_crashing(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, ['name' => 'Legacy Account']);
        $bot = $this->createBot($user, $account, ['name' => 'Legacy Token Bot']);

        DB::table('bots')
            ->where('id', $bot->id)
            ->update([
                'webhook_url' => 'legacyplaintexttoken1234567890AB',
                'webhook_token_hash' => hash('sha256', 'legacyplaintexttoken1234567890AB'),
            ]);

        $response = $this
            ->actingAs($admin, 'admin')
            ->get(route('admin.trading-bots.bots', ['user' => $user->id]));

        $response->assertOk();
        $response->assertSee('Legacy Token Bot');
    }

    public function test_admin_can_publish_parent_bot_to_public_marketplace(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['name' => 'Alpha Copier']);

        $response = $this
            ->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.public.update', $bot), [
                'is_public' => '1',
                'public_title' => 'Alpha Public Bot',
                'public_description' => 'Public copy trading bot.',
                'features' => [
                    'Mirrors parent trades',
                    'Uses child exchange account',
                ],
                'public_access_scope' => 'all',
            ]);

        $response->assertRedirect(route('admin.trading-bots.public'));

        $bot->refresh();

        $this->assertTrue($bot->is_public);
        $this->assertSame('alpha-public-bot', $bot->public_slug);
        $this->assertSame(['Mirrors parent trades', 'Uses child exchange account'], $bot->public_features);
    }

    public function test_admin_can_save_selected_public_bot_plan_access_and_reload_it_as_integer_ids(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['name' => 'Selected Plans Bot']);
        $firstPlanId = (int) DB::table('subscriptions')->where('user_id', $user->id)->value('plan_id');
        $secondPlanId = (int) DB::table('plans')->insertGetId([
            'name' => 'Secondary Bot Plan',
            'short_description' => 'Another eligible plan',
            'interval' => 1,
            'price' => 49,
            'scripts' => json_encode([]),
            'advertisements' => false,
            'custom_features' => null,
            'login_require' => true,
            'is_free' => false,
            'is_featured' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this
            ->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.public.update', $bot), [
                'is_public' => '1',
                'public_title' => 'Selected Plans Public Bot',
                'public_access_scope' => 'selected',
                'public_access_plan_ids' => [(string) $firstPlanId, (string) $secondPlanId],
            ]);

        $response->assertRedirect(route('admin.trading-bots.public'));
        $this->assertSame(
            [$firstPlanId, $secondPlanId],
            json_decode((string) DB::table('bots')->where('id', $bot->id)->value('public_access_plan_ids'), true)
        );

        $reloadedBot = Bot::query()->findOrFail($bot->id);
        $this->assertSame([$firstPlanId, $secondPlanId], $reloadedBot->public_access_plan_ids);
        $this->assertSame([$firstPlanId, $secondPlanId], $reloadedBot->getPublicAccessPlanIds());
    }

    public function test_admin_switching_public_bot_plan_access_to_all_clears_selected_restrictions(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $planId = (int) DB::table('subscriptions')->where('user_id', $user->id)->value('plan_id');
        $bot = $this->createBot($user, $account, [
            'name' => 'All Plans Bot',
            'public_access_plan_ids' => [$planId],
        ]);

        $response = $this
            ->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.public.update', $bot), [
                'is_public' => '1',
                'public_title' => 'All Plans Public Bot',
                'public_access_scope' => 'all',
                'public_access_plan_ids' => [999999],
            ]);

        $response->assertRedirect(route('admin.trading-bots.public'));
        $this->assertNull(DB::table('bots')->where('id', $bot->id)->value('public_access_plan_ids'));

        $bot->refresh();
        $this->assertNull($bot->public_access_plan_ids);
        $this->assertSame([], $bot->getPublicAccessPlanIds());
        $this->assertTrue($bot->isPublicAccessAvailableToAllPlans());
    }

    public function test_public_copy_bypasses_private_sharing_permission_and_reuses_marketplace_share(): void
    {
        $exchange = $this->createExchange();
        $owner = $this->createSubscribedUser();
        $copier = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($owner, $exchange);
        $bot = $this->createBot($owner, $account, [
            'is_public' => true,
            'public_title' => 'Copy Me',
            'public_slug' => 'copy-me',
        ]);

        $first = $this->actingAs($copier)->post(route('public-bots.copy', $bot->public_slug));
        $share = DB::table('bot_shares')->where('source', 'marketplace')->first();

        $first->assertRedirect(route('copy-trade.show', $share->share_code));
        $this->assertSame(1, DB::table('bot_shares')->where('source', 'marketplace')->count());

        $this->actingAs($copier)->post(route('public-bots.copy', $bot->public_slug));

        $this->assertSame(1, DB::table('bot_shares')->where('source', 'marketplace')->count());
    }

    public function test_public_marketplace_filters_and_sorts_parent_bots(): void
    {
        $binance = $this->createExchange(['name' => 'Binance Futures']);
        $kucoin = $this->createExchange(['name' => 'KuCoin Futures', 'driver' => 'kucoin_futures', 'vendor' => 'kucoin', 'market_type' => 'futures']);
        $user = $this->createSubscribedUser();
        $binanceAccount = $this->createExchangeApiKey($user, $binance);
        $kucoinAccount = $this->createExchangeApiKey($user, $kucoin);

        $alpha = $this->createBot($user, $binanceAccount, [
            'name' => 'Alpha Internal',
            'public_title' => 'Alpha Market Bot',
            'public_slug' => 'alpha-market-bot',
            'public_description' => 'Momentum BTC strategy',
            'is_public' => true,
            'symbol' => 'BTCUSDT',
            'bot_type' => 'oneway',
            'cumulative_pnl' => 50,
        ]);
        $bravo = $this->createBot($user, $kucoinAccount, [
            'name' => 'Bravo Internal',
            'public_title' => 'Bravo Market Bot',
            'public_slug' => 'bravo-market-bot',
            'is_public' => true,
            'symbol' => 'ETHUSDT',
            'bot_type' => 'reversal',
            'cumulative_pnl' => 150,
        ]);
        $private = $this->createBot($user, $binanceAccount, [
            'name' => 'Private Internal',
            'public_title' => 'Private Market Bot',
            'public_slug' => 'private-market-bot',
            'is_public' => false,
        ]);

        $filtered = $this->get(route('public-bots.index', [
            'search' => 'Momentum',
            'exchange' => $binance->id,
            'bot_type' => 'oneway',
        ]));

        $filtered->assertOk();
        $filtered->assertSee($alpha->public_title);
        $filtered->assertDontSee($bravo->public_title);
        $filtered->assertDontSee($private->public_title);

        $sorted = $this->get(route('public-bots.index', ['sort' => 'top_performance']));

        $sorted->assertOk();
        $sorted->assertSeeInOrder([$bravo->public_title, $alpha->public_title]);
    }

    public function test_public_marketplace_hides_selected_plan_bots_from_guests_and_other_plans(): void
    {
        $exchange = $this->createExchange();
        $owner = $this->createSubscribedUser();
        $otherPlanUser = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($owner, $exchange);
        $selectedPlanId = (int) DB::table('subscriptions')
            ->where('user_id', $owner->id)
            ->value('plan_id');

        $allPlansBot = $this->createBot($owner, $account, [
            'is_public' => true,
            'public_title' => 'All Plans Marketplace Bot',
            'public_slug' => 'all-plans-marketplace-bot',
        ]);
        $selectedPlanBot = $this->createBot($owner, $account, [
            'is_public' => true,
            'public_title' => 'Selected Plan Marketplace Bot',
            'public_slug' => 'selected-plan-marketplace-bot',
            'public_access_plan_ids' => [$selectedPlanId],
        ]);

        View::share('SeoConfiguration', null);
        View::share('settings', settings());
        View::share('languages', DB::table('languages')->get());
        View::share('navbarMenuLinks', collect());

        $guestIndex = $this->get(route('public-bots.index'));

        $guestIndex->assertOk();
        $guestIndex->assertSee($allPlansBot->public_title);
        $guestIndex->assertDontSee($selectedPlanBot->public_title);
        $this->get(route('public-bots.show', $selectedPlanBot->public_slug))->assertNotFound();

        $otherUserIndex = $this->actingAs($otherPlanUser)->get(route('public-bots.index'));

        $otherUserIndex->assertOk();
        $otherUserIndex->assertSee($allPlansBot->public_title);
        $otherUserIndex->assertDontSee($selectedPlanBot->public_title);
        $this->actingAs($otherPlanUser)
            ->get(route('public-bots.show', $selectedPlanBot->public_slug))
            ->assertNotFound();
    }

    public function test_public_marketplace_shows_selected_plan_bots_to_allowed_active_plan(): void
    {
        $exchange = $this->createExchange();
        $owner = $this->createSubscribedUser();
        $allowedPlanUser = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($owner, $exchange);
        $allowedPlanId = (int) DB::table('subscriptions')
            ->where('user_id', $allowedPlanUser->id)
            ->value('plan_id');

        $selectedPlanBot = $this->createBot($owner, $account, [
            'is_public' => true,
            'public_title' => 'Allowed Selected Plan Bot',
            'public_slug' => 'allowed-selected-plan-bot',
            'public_access_plan_ids' => [$allowedPlanId],
        ]);

        $index = $this->actingAs($allowedPlanUser)->get(route('public-bots.index'));

        $index->assertOk();
        $index->assertSee($selectedPlanBot->public_title);

        $this->actingAs($allowedPlanUser)
            ->get(route('public-bots.show', $selectedPlanBot->public_slug))
            ->assertOk()
            ->assertSee($selectedPlanBot->public_title);
    }

    public function test_public_marketplace_plan_visibility_lookup_does_not_refresh_or_enforce_pending_plan_limits(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser([], [
            'stripe_subscription_id' => 'sub_marketplace_read_only_' . uniqid(),
            'stripe_status' => 'active',
            'current_period_start_at' => now()->subMonth(),
            'current_period_end_at' => now()->addMonth(),
            'bot_limits_enforce_after' => now()->subMinute(),
            'bot_limits_enforced_at' => null,
            'bot_limits_blocked_due_to_open_positions_at' => now()->subHour(),
        ]);
        $account = $this->createExchangeApiKey($user, $exchange);
        $subscription = $user->subscription->fresh('plan');
        $subscription->plan->forceFill(['max_active_bots' => 1])->save();
        $originalEnforceAfter = $subscription->bot_limits_enforce_after;
        $originalBlockedAt = $subscription->bot_limits_blocked_due_to_open_positions_at;

        $firstBot = $this->createBot($user, $account, [
            'name' => 'Marketplace Read Only One',
            'status' => 1,
            'is_public' => true,
            'public_title' => 'Marketplace Read Only Bot',
            'public_slug' => 'marketplace-read-only-bot',
            'public_access_plan_ids' => [(int) $subscription->plan_id],
        ]);
        $secondBot = $this->createBot($user, $account, [
            'name' => 'Marketplace Read Only Two',
            'symbol' => 'ETHUSDT',
            'status' => 1,
        ]);

        $accessStatusService = Mockery::mock(AccessStatusService::class);
        $accessStatusService->shouldReceive('getUserAccessStatus')
            ->andReturn(['overall_status' => 'not-submitted']);
        $this->app->instance(AccessStatusService::class, $accessStatusService);

        $stripeBillingService = Mockery::mock(StripeBillingService::class);
        $stripeBillingService->shouldNotReceive('refreshLocalSubscriptionState');
        $this->app->instance(StripeBillingService::class, $stripeBillingService);

        $policyEnforcement = Mockery::mock(BotPlanPolicyEnforcementService::class);
        $policyEnforcement->shouldNotReceive('enforceForSubscription');
        $this->app->instance(BotPlanPolicyEnforcementService::class, $policyEnforcement);

        $response = $this->actingAs($user)->get(route('public-bots.index'));

        $response->assertOk();
        $response->assertSee($firstBot->public_title);
        $this->assertSame(1, (int) $firstBot->fresh()->status);
        $this->assertSame(1, (int) $secondBot->fresh()->status);

        $subscription->refresh();
        $this->assertTrue($subscription->bot_limits_enforce_after->equalTo($originalEnforceAfter));
        $this->assertNull($subscription->bot_limits_enforced_at);
        $this->assertTrue($subscription->bot_limits_blocked_due_to_open_positions_at->equalTo($originalBlockedAt));
    }

    public function test_admin_can_enable_bot_without_connection_test_gate(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 0,
            'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_PENDING,
            'webhook_verified_at' => null,
            'admin_activated_at' => null,
        ]);

        $this->mockExchangePositionLookup(['data' => ['positionAmt' => 0]]);

        $response = $this
            ->from(route('admin.trading-bots.bots', ['user' => $user->id]))
            ->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.bots.resume', $bot));

        $response->assertRedirect(route('admin.trading-bots.bots', ['user' => $user->id]));

        $bot->refresh();

        $this->assertSame(1, (int) $bot->status);
        $this->assertSame(Bot::WEBHOOK_CONNECTION_PENDING, $bot->webhook_connection_status);
        $this->assertNotNull($bot->admin_activated_at);
        $this->assertSame(Bot::POSITION_SYNC_READY, $bot->position_sync_state);
    }

    public function test_admin_can_enable_verified_bot_and_sync_existing_exchange_position(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 0,
            'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_VERIFIED,
            'webhook_verified_at' => now()->subMinute(),
            'admin_activated_at' => null,
        ]);

        $this->mockExchangePositionLookup(['data' => ['positionAmt' => 0.25]]);

        $response = $this
            ->from(route('admin.trading-bots.bots', ['user' => $user->id]))
            ->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.bots.resume', $bot));

        $response->assertRedirect(route('admin.trading-bots.bots', ['user' => $user->id]));

        $bot->refresh();

        $this->assertSame(1, (int) $bot->status);
        $this->assertNotNull($bot->admin_activated_at);
        $this->assertSame(Bot::POSITION_SYNC_AWAITING_FLAT, $bot->position_sync_state);
        $this->assertSame('long', $bot->inherited_position_type);
    }

    public function test_admin_deactivation_keeps_bot_verified(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_VERIFIED,
            'webhook_verified_at' => now()->subMinute(),
            'admin_activated_at' => now()->subMinute(),
        ]);

        $response = $this
            ->from(route('admin.trading-bots.bots', ['user' => $user->id]))
            ->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.bots.pause', $bot));

        $response->assertRedirect(route('admin.trading-bots.bots', ['user' => $user->id]));

        $bot->refresh();

        $this->assertSame(0, (int) $bot->status);
        $this->assertSame(Bot::WEBHOOK_CONNECTION_VERIFIED, $bot->webhook_connection_status);
        $this->assertNotNull($bot->webhook_verified_at);
        $this->assertNotNull($bot->admin_activated_at);
    }

    protected function mockExchangePositionLookup(array $positionResponse): void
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

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);

        $this->app->instance(ExchangeManager::class, $manager);
    }
}
