<?php

namespace Tests\Feature\Admin;

use App\Models\Settings;
use App\Services\TradingBots\BotSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ManualMultiCoinAdminAuthorizationTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
        config(['manual_coin_execution' => ['demo_enabled' => false, 'background_enabled' => false, 'operator_ids' => [], 'account_ids' => []]]);
        Http::preventStrayRequests();
        Http::fake();
    }

    private function policy(): array
    {
        return app(BotSettingsService::class)->manualCoinDemoSettings();
    }

    private function fixture(): array
    {
        $user = $this->createSubscribedUser();
        $exchange = $this->createExchange(['vendor' => 'binance', 'driver' => 'binance_futures', 'market_type' => 'futures']);
        return [$user, $this->createExchangeApiKey($user, $exchange)];
    }

    private function save(array $payload)
    {
        return $this->actingAs($this->createAdmin(), 'admin')->post(route('admin.trading-bots.testing-access.update'), $payload);
    }

    public function test_page_access_switches_alone_never_authorize_orders(): void
    {
        [$user] = $this->fixture();
        $this->save(['testing_user_allowlist_enabled' => true, 'testing_user_allowlist_ids' => [$user->id],
            'exchange_development_stage_enabled' => true, 'exchange_development_stage_user_ids' => [$user->id]])->assertSessionHasNoErrors();
        $this->assertFalse($this->policy()['demo_enabled']);
        $this->assertSame([], $this->policy()['account_ids']);
        Http::assertNothingSent();
    }

    public function test_explicit_admin_permission_uses_the_selected_testing_users_and_accounts_with_environment_off(): void
    {
        [$user, $account] = $this->fixture();
        $this->save(['testing_user_allowlist_ids' => [$user->id], 'manual_coin_demo' => [
            'configured' => true, 'demo_enabled' => true, 'account_ids' => [$account->id],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(['demo_enabled' => true, 'background_enabled' => false,
            'operator_ids' => [(int) $user->id], 'account_ids' => [(int) $account->id]], $this->policy());
        $this->assertFalse(config('manual_coin_execution.demo_enabled'));
        Http::assertNothingSent();
    }

    public function test_explicit_admin_disable_overrides_environment_enablement_and_disables_background(): void
    {
        [$user, $account] = $this->fixture();
        config(['manual_coin_execution.demo_enabled' => true, 'manual_coin_execution.background_enabled' => true,
            'manual_coin_execution.operator_ids' => [$user->id], 'manual_coin_execution.account_ids' => [$account->id]]);
        $this->save(['testing_user_allowlist_ids' => [$user->id], 'manual_coin_demo' => [
            'configured' => true, 'background_enabled' => true, 'account_ids' => [$account->id],
        ]])->assertSessionHasNoErrors();
        $this->assertFalse($this->policy()['demo_enabled']);
        $this->assertFalse($this->policy()['background_enabled']);
    }

    public function test_cached_page_settings_cannot_hide_a_revoked_demo_permission(): void
    {
        [$user, $account] = $this->fixture();
        $settings = app(BotSettingsService::class);
        $settings->update(['testing_user_allowlist_ids' => [$user->id], 'manual_coin_demo' => [
            'demo_enabled' => true, 'account_ids' => [$account->id],
        ]]);
        $this->assertTrue($this->policy()['demo_enabled']);
        $settings->all(); // Populate the ordinary settings cache.
        $raw = json_decode(DB::table('settings')->where('key', 'trading_bots')->value('value'), true);
        $raw['manual_coin_demo']['demo_enabled'] = false;
        DB::table('settings')->where('key', 'trading_bots')->update(['value' => json_encode($raw)]);
        $this->assertFalse($this->policy()['demo_enabled']);
        $raw['manual_coin_demo']['demo_enabled'] = true;
        $raw['testing_user_allowlist_ids'] = [];
        DB::table('settings')->where('key', 'trading_bots')->update(['value' => json_encode($raw)]);
        $this->assertSame([], $this->policy()['operator_ids']);
    }

    public function test_live_other_owner_and_unsupported_accounts_cannot_be_authorized(): void
    {
        [$user, $account] = $this->fixture();
        $other = $this->createSubscribedUser();
        $otherAccount = $this->createExchangeApiKey($other, $account->exchange);
        $live = $this->createExchangeApiKey($user, $account->exchange, ['is_live' => true]);
        $unsupported = $this->createExchange(['name' => 'KuCoin Futures', 'vendor' => 'kucoin', 'driver' => 'kucoin_futures', 'market_type' => 'futures']);
        $unsupportedAccount = $this->createExchangeApiKey($user, $unsupported);
        foreach ([$otherAccount, $live, $unsupportedAccount] as $invalid) {
            $this->save(['testing_user_allowlist_ids' => [$user->id], 'manual_coin_demo' => [
                'demo_enabled' => true, 'account_ids' => [$invalid->id],
            ]])->assertSessionHasErrors('manual_coin_demo.account_ids');
            $this->assertFalse($this->policy()['demo_enabled']);
        }
        Http::assertNothingSent();
    }

    public function test_enabling_requires_explicit_testing_users_and_demo_accounts(): void
    {
        [$user, $account] = $this->fixture();
        $this->save(['manual_coin_demo' => ['demo_enabled' => true, 'account_ids' => [$account->id]]])->assertSessionHasErrors('manual_coin_demo');
        $this->save(['testing_user_allowlist_ids' => [$user->id], 'manual_coin_demo' => ['demo_enabled' => true]])->assertSessionHasErrors('manual_coin_demo');
        $this->assertFalse($this->policy()['demo_enabled']);
    }

    public function test_legacy_environment_scope_is_retained_until_admin_explicitly_configures_the_feature(): void
    {
        config(['manual_coin_execution.demo_enabled' => true, 'manual_coin_execution.operator_ids' => [95], 'manual_coin_execution.account_ids' => [6]]);
        $this->assertTrue($this->policy()['demo_enabled']);
        $this->assertSame([95], $this->policy()['operator_ids']);
        app(BotSettingsService::class)->update(['testing_user_allowlist_enabled' => false]);
        $this->assertSame([6], $this->policy()['account_ids']);
    }

    public function test_malformed_policy_and_unavailable_database_fail_closed_instead_of_using_enabled_environment(): void
    {
        config(['manual_coin_execution.demo_enabled' => true, 'manual_coin_execution.operator_ids' => [95], 'manual_coin_execution.account_ids' => [6]]);
        DB::table('settings')->where('key', 'trading_bots')->update(['value' => '{invalid-json']);
        $this->assertFalse($this->policy()['demo_enabled']);
        $this->assertSame([], $this->policy()['operator_ids']);
        Schema::shouldReceive('hasTable')->with('settings')->andThrow(new \RuntimeException('Unavailable database'));
        $this->assertFalse($this->policy()['demo_enabled']);
    }

    public function test_mysql_authorization_query_uses_a_current_locking_read_without_contacting_mysql(): void
    {
        Schema::shouldReceive('hasTable')->with('settings')->andReturn(true);
        $connection = DB::connection();
        $grammar = $connection->getQueryGrammar();
        $mysqlGrammar = new \Illuminate\Database\Query\Grammars\MySqlGrammar($connection);
        $connection->setQueryGrammar($mysqlGrammar);
        try { $queries = $connection->pretend(fn () => $this->policy()); }
        finally { $connection->setQueryGrammar($grammar); }
        $this->assertCount(1, $queries);
        $this->assertStringContainsString('lock in share mode', $queries[0]['query']);
        $this->assertStringContainsString('`settings`', $queries[0]['query']);
        Http::assertNothingSent();
    }

    public function test_admin_page_lists_only_supported_demo_accounts_and_contains_no_credentials(): void
    {
        [$user, $account] = $this->fixture();
        $live = $this->createExchangeApiKey($user, $account->exchange, ['is_live' => true, 'name' => 'LIVE-EXCLUDED']);
        $unsupported = $this->createExchange(['name' => 'KuCoin Futures', 'vendor' => 'kucoin', 'driver' => 'kucoin_futures', 'market_type' => 'futures']);
        $this->createExchangeApiKey($user, $unsupported, ['name' => 'UNSUPPORTED-EXCLUDED']);
        $view = app(\App\Http\Controllers\Admin\TradingBotController::class)->testingAccess(app(BotSettingsService::class));
        $accounts = $view->getData()['manualCoinDemoAccounts'];
        $this->assertSame([(int) $account->id], $accounts->pluck('id')->all());
        $this->assertNotContains((int) $live->id, $accounts->pluck('id')->all());
        foreach ($accounts as $item) {
            $this->assertArrayNotHasKey('key', $item->getAttributes());
            $this->assertArrayNotHasKey('secret', $item->getAttributes());
        }
        $blade = file_get_contents(resource_path('views/admin/bots/testing-access.blade.php'));
        $this->assertStringContainsString('manual_coin_demo[demo_enabled]', $blade);
        $this->assertStringContainsString('manual_coin_demo[account_ids][]', $blade);
        Http::assertNothingSent();
    }
}
