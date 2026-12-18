<?php

namespace Tests\Feature\TradingBots;

use Illuminate\Support\Facades\DB;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\TradingBots\BotSettingsService;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class UserExchangeAccountControllerTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_legacy_plaintext_exchange_credentials_can_still_be_read_and_masked(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'name' => 'Legacy Plaintext Account',
        ]);

        DB::table('exchange_api_keys')
            ->where('id', $account->id)
            ->update([
                'key' => 'legacyplaintextapikey1234567890ABCD',
                'secret' => 'legacyplaintextsecret1234567890ABCD',
            ]);

        $account->refresh();

        $this->assertSame('legacyplaintextapikey1234567890ABCD', $account->key);
        $this->assertSame('legacyplaintextsecret1234567890ABCD', $account->secret);
        $this->assertSame('lega...ABCD', $account->masked_api_key);
    }

    public function test_exchange_account_create_and_edit_forms_use_processing_submit_state(): void
    {
        $indexTemplate = file_get_contents(resource_path('views/user/exchange-accounts/index.blade.php'));
        $createTemplate = file_get_contents(resource_path('views/user/exchange-accounts/create.blade.php'));
        $template = $indexTemplate . $createTemplate;
        $mainBundle = file_get_contents(resource_path('js/main.js'));
        $script = file_get_contents(base_path('../assets/extra/js/exchange-accounts.js'));
        $ajaxSubmitScript = file_get_contents(base_path('../assets/extra/js/ajax-submit.js'));

        $this->assertStringContainsString('data-exchange-account-fields="true"', $template);
        $this->assertStringContainsString('data-processing-submit', $template);
        $this->assertStringContainsString('data-processing-text="Processing..."', $template);
        $this->assertStringContainsString('name="allowed_symbols[]"', $template);
        $this->assertStringContainsString('multiple', $template);
        $this->assertStringContainsString('data-symbol-multiselect="true"', $template);
        $this->assertStringContainsString('data-symbol-rich-multiselect="true"', $template);
        $this->assertStringContainsString('data-logo-url="{{ $symbolOption[\'logo_url\'] ?? \'\' }}"', $template);
        $this->assertStringContainsString('data-exchange-id="{{ $symbolOption[\'exchange_id\'] ?? \'\' }}"', $template);
        $this->assertStringContainsString('data-symbol-chip-target', $template);
        $this->assertStringContainsString('Leave empty to allow any symbol enabled by admin bot settings.', $template);
        $this->assertStringContainsString("import '../../../assets/extra/js/exchange-accounts.js';", $mainBundle);
        $this->assertStringContainsString("import '../../../assets/extra/js/processing-submit.js';", $mainBundle);
        $this->assertStringContainsString('initExchangeAccountSymbolPreview', $script);
        $this->assertStringContainsString('initExchangeAccountSymbolRichMultiselects', $script);
        $this->assertStringContainsString('initExchangeAccountSymbolExchangeFilters', $script);
        $this->assertStringContainsString('const preserveSelected = isInitialFilter && option.selected;', $script);
        $this->assertStringContainsString('exchange-symbol-logo', $script);
        $this->assertStringContainsString('initExchangeAccountDeleteSubmitState', $script);
        $this->assertStringContainsString("form.dataset.isSubmitting = 'false';", $ajaxSubmitScript);
        $this->assertStringContainsString('data-exchange-mode-options', $template);
        $this->assertStringContainsString('data-exchange-select="true"', $template);
        $this->assertStringContainsString('data-mode-select="true"', $template);
        $this->assertStringContainsString('data-mode-readonly', $template);
        $this->assertStringContainsString('Any admin-enabled symbol', $script);
        $this->assertStringContainsString('initExchangeAccountModeOptions', $script);
        $this->assertStringContainsString("symbol + (index < selectedOptions.length - 1 ? ', ' : '')", $script);
        $this->assertStringNotContainsString('createAccountModal', $indexTemplate);
        $this->assertStringNotContainsString('editAccountModal', $indexTemplate);
        $this->assertStringNotContainsString('data-ajax-submit', $createTemplate);
        $this->assertStringNotContainsString('<x-modal', $createTemplate);
        $this->assertStringContainsString("route('user.exchange-accounts.update', \$account)", $createTemplate);
        $this->assertStringContainsString("@method('PUT')", $createTemplate);
    }

    public function test_user_can_open_the_dedicated_exchange_account_create_page(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();

        $this->actingAs($user)
            ->get(route('user.exchange-accounts.create'))
            ->assertOk()
            ->assertViewIs('user.exchange-accounts.create')
            ->assertSee('Add Exchange API Key')
            ->assertSee('Save and Test Connection');
    }

    public function test_user_can_open_the_dedicated_exchange_account_edit_page(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'name' => 'Primary Futures Account',
            'allowed_symbols' => 'BTCUSDT',
        ]);

        $response = $this->actingAs($user)
            ->get(route('user.exchange-accounts.edit', $account));

        $response
            ->assertOk()
            ->assertViewIs('user.exchange-accounts.create')
            ->assertSee('Edit Exchange API Key')
            ->assertSee('Primary Futures Account')
            ->assertSee('Update Account');
        $this->assertMatchesRegularExpression(
            '/<option value="BTCUSDT"[^>]*selected[^>]*>/s',
            $response->getContent()
        );
    }

    public function test_user_cannot_open_another_users_exchange_account_edit_page(): void
    {
        $exchange = $this->createExchange();
        $owner = $this->createSubscribedUser();
        $otherUser = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($owner, $exchange);

        $this->actingAs($otherUser)
            ->get(route('user.exchange-accounts.edit', $account))
            ->assertNotFound();
    }

    public function test_exchange_account_delete_uses_a_static_confirmation_modal(): void
    {
        $template = file_get_contents(resource_path('views/user/exchange-accounts/index.blade.php'));
        $script = file_get_contents(base_path('../assets/extra/js/exchange-accounts.js'));

        $this->assertStringContainsString('id="deleteAccountModal{{ $account->id }}"', $template);
        $this->assertStringContainsString('backdrop="static"', $template);
        $this->assertStringContainsString(':keyboard="false"', $template);
        $this->assertStringContainsString('id="deleteExchangeAccountForm{{ $account->id }}"', $template);
        $this->assertStringContainsString('data-exchange-account-delete-form="true"', $template);
        $this->assertStringContainsString('data-exchange-account-delete-submit="true"', $template);
        $this->assertStringContainsString('form="deleteExchangeAccountForm{{ $account->id }}"', $template);
        $this->assertStringContainsString('data-processing-text="Processing..."', $template);
        $this->assertStringNotContainsString("onsubmit=\"return confirm('Delete this exchange account?');\"", $template);
        $this->assertStringContainsString('querySelectorAll(\'[data-exchange-account-delete-form="true"]\')', $script);
    }

    public function test_user_can_store_allowed_symbols_for_an_exchange_api_key(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();

        $response = $this->actingAs($user)->post(route('user.exchange-accounts.store'), [
            'name' => 'Restricted Spot Account',
            'description' => 'Only selected symbols',
            'exchange_id' => $exchange->id,
            'mode' => 'testnet',
            'api_key' => 'restricted-key',
            'api_secret' => 'restricted-secret',
            'allowed_symbols' => ['ETHUSDT', 'BTCUSDT', 'ETHUSDT'],
        ]);

        $response->assertRedirect(route('user.exchange-accounts.index'));

        $this->assertSame(
            'ETHUSDT,BTCUSDT',
            (string) DB::table('exchange_api_keys')->where('user_id', $user->id)->value('allowed_symbols')
        );
    }

    public function test_duplicate_exchange_account_error_does_not_create_another_account(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
        ]);
        $user = $this->createSubscribedUser();
        $this->createExchangeApiKey($user, $exchange, [
            'account_scope_hash' => hash('sha256', implode('|', [
                $exchange->id,
                'testnet',
                'exchange_account',
                'uid:unit-test',
            ])),
            'account_scope_source' => 'exchange_account',
            'account_scope_label' => 'Exchange account unit-test',
        ]);

        $response = $this->actingAs($user)
            ->from(route('user.exchange-accounts.create'))
            ->post(route('user.exchange-accounts.store'), [
                'name' => 'Duplicate Account',
                'exchange_id' => $exchange->id,
                'mode' => 'testnet',
                'api_key' => 'another-api-key',
                'api_secret' => 'another-api-secret',
            ]);

        $response->assertRedirect(route('user.exchange-accounts.create'));
        $response->assertSessionHasErrors('api_key');
        $this->assertSame(1, DB::table('exchange_api_keys')->where('user_id', $user->id)->count());
    }

    public function test_user_cannot_store_symbols_from_a_different_exchange(): void
    {
        $binance = $this->createExchange([
            'name' => 'Binance Futures',
            'driver' => 'binance_futures',
            'vendor' => 'binance',
            'market_type' => 'futures',
        ]);
        $bybit = $this->createExchange([
            'name' => 'Bybit Futures',
            'driver' => 'bybit_futures',
            'vendor' => 'bybit',
            'market_type' => 'futures',
        ]);
        $this->createSymbol($binance, 'BTCUSDT');
        $this->createSymbol($bybit, 'ETHUSDT');
        $user = $this->createSubscribedUser();

        $response = $this->actingAs($user)
            ->post(route('user.exchange-accounts.store'), [
                'name' => 'Bybit Restricted',
                'description' => 'Should reject Binance-only symbol',
                'exchange_id' => $bybit->id,
                'mode' => 'testnet',
                'api_key' => 'bybit-key',
                'api_secret' => 'bybit-secret',
                'allowed_symbols' => ['BTCUSDT'],
            ]);

        $response->assertSessionHasErrors('allowed_symbols');
        $this->assertDatabaseMissing('exchange_api_keys', [
            'user_id' => $user->id,
            'name' => 'Bybit Restricted',
        ]);
    }

    public function test_user_exchange_account_page_shows_saved_disabled_mode_as_admin_disabled(): void
    {
        $template = file_get_contents(resource_path('views/user/exchange-accounts/create.blade.php'));

        $this->assertStringContainsString('(Disabled by admin)', $template);
        $this->assertStringContainsString('data-mode-readonly="true"', $template);
    }

    public function test_user_exchange_account_create_form_shows_admin_managed_api_whitelist_ips(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();

        app(BotSettingsService::class)->update([
            'exchange_api_key_whitelist_ips' => '3.121.67.74, 18.156.88.234',
        ]);

        $response = $this->actingAs($user)->get(route('user.exchange-accounts.create'));

        $template = file_get_contents(resource_path('views/user/exchange-accounts/create.blade.php'));
        $script = file_get_contents(base_path('../assets/extra/js/exchange-accounts.js'));

        $response->assertOk()->assertViewIs('user.exchange-accounts.create');
        $this->assertSame('3.121.67.74, 18.156.88.234', $response->viewData('exchangeApiKeyWhitelistText'));
        $this->assertStringContainsString('IP Address to Whitelist', $template);
        $this->assertStringContainsString('Copy IP Address to Whitelist', $template);
        $this->assertStringContainsString('data-exchange-api-whitelist-copy', $template);
        $this->assertStringContainsString('initExchangeApiWhitelistCopyButtons', $script);

        $this->assertGreaterThan(
            strpos($template, 'Allowed Symbols'),
            strpos($template, 'IP Address to Whitelist')
        );
    }

    public function test_exchange_account_allowed_symbol_summary_counts_restricted_symbols_and_uses_all_for_unrestricted_accounts(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
        ]);
        $user = $this->createSubscribedUser();
        $restrictedAccount = $this->createExchangeApiKey($user, $exchange, [
            'allowed_symbols' => 'BTCUSDT,ETHUSDT',
        ]);
        $unrestrictedAccount = $this->createExchangeApiKey($user, $exchange, [
            'allowed_symbols' => null,
        ]);
        $template = file_get_contents(resource_path('views/user/exchange-accounts/index.blade.php'));

        $this->assertSame(2, $restrictedAccount->allowedSymbolsCount());
        $this->assertSame('BTCUSDT, ETHUSDT', $restrictedAccount->allowedSymbolsDisplayText());
        $this->assertSame('All', $unrestrictedAccount->allowedSymbolsDisplayText());
        $this->assertNull($unrestrictedAccount->allowedSymbolsCount());
        $this->assertStringContainsString('$account->allowedSymbolsCount()', $template);
        $this->assertStringContainsString('$account->allowedSymbolsDisplayText()', $template);
        $this->assertStringNotContainsString("\$accountAllowedSymbols ? implode(', ', \$accountAllowedSymbols) : 'Any admin-enabled symbol'", $template);
    }

    public function test_user_cannot_store_exchange_account_on_a_disabled_mode_even_if_request_is_tampered(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $user = $this->createSubscribedUser();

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

        $response = $this->actingAs($user)
            ->from(route('user.exchange-accounts.create'))
            ->post(route('user.exchange-accounts.store'), [
                'name' => 'Blocked Testnet Account',
                'description' => 'Should fail',
                'exchange_id' => $exchange->id,
                'mode' => 'testnet',
                'api_key' => 'blocked-key',
                'api_secret' => 'blocked-secret',
            ]);

        $response->assertRedirect(route('user.exchange-accounts.create'));
        $response->assertSessionHasErrors('mode');
        $this->assertDatabaseMissing('exchange_api_keys', [
            'user_id' => $user->id,
            'name' => 'Blocked Testnet Account',
        ]);
    }

    public function test_user_cannot_remove_a_symbol_from_an_api_key_while_a_bot_position_is_active_for_that_symbol(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance Perpetual Futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'name' => 'Restricted Futures Account',
            'allowed_symbols' => 'BTCUSDT,ETHUSDT',
            'account_scope_hash' => 'scope-hash-' . $user->id,
            'account_scope_source' => 'test',
            'account_scope_label' => 'Test Scope',
        ]);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
        ]);

        \App\Models\BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $response = $this->actingAs($user)
            ->from(route('user.exchange-accounts.edit', $account))
            ->put(route('user.exchange-accounts.update', $account), [
                'name' => 'Restricted Futures Account',
                'description' => 'Still restricted',
                'exchange_id' => $exchange->id,
                'mode' => 'testnet',
                'allowed_symbols' => ['ETHUSDT'],
            ]);

        $response->assertRedirect(route('user.exchange-accounts.edit', $account));
        $response->assertSessionHasErrors('allowed_symbols');
        $this->assertSame(
            'BTCUSDT,ETHUSDT',
            (string) DB::table('exchange_api_keys')->where('id', $account->id)->value('allowed_symbols')
        );
    }

    public function test_selectable_exchanges_hide_legacy_binance_when_specific_variants_exist(): void
    {
        $this->createExchange([
            'name' => 'Binance',
            'description' => 'Legacy Binance',
        ]);
        $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance Perpetual Futures',
        ]);
        $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);

        $exchangeNames = \App\Models\Exchange::query()
            ->selectable()
            ->pluck('name')
            ->all();

        $this->assertNotContains('Binance', $exchangeNames);
        $this->assertContains('Binance Futures', $exchangeNames);
        $this->assertContains('Binance Spot', $exchangeNames);
    }

    public function test_user_can_delete_an_unused_exchange_api_key(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $response = $this->actingAs($user)
            ->from(route('user.exchange-accounts.destroy', $account))
            ->delete(route('user.exchange-accounts.destroy', $account));

        $response->assertRedirect(route('user.exchange-accounts.index'));
        $this->assertDatabaseMissing('exchange_api_keys', [
            'id' => $account->id,
        ]);

        $this->actingAs($user)
            ->delete(route('user.exchange-accounts.destroy', $account))
            ->assertRedirect(route('user.exchange-accounts.index'));
    }

    public function test_user_can_delete_an_exchange_api_key_even_when_development_stage_excludes_them(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        app(ExchangeSettingsService::class)->update($exchange, [
            'development_stage_enabled' => true,
            'development_stage_user_ids' => [],
        ]);

        $response = $this->actingAs($user)
            ->from(route('user.exchange-accounts.destroy', $account))
            ->delete(route('user.exchange-accounts.destroy', $account));

        $response->assertRedirect(route('user.exchange-accounts.index'));
        $this->assertDatabaseMissing('exchange_api_keys', [
            'id' => $account->id,
        ]);
    }

    public function test_user_cannot_delete_another_users_exchange_api_key(): void
    {
        $exchange = $this->createExchange();
        $owner = $this->createSubscribedUser();
        $otherUser = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($owner, $exchange);

        $this->actingAs($otherUser)
            ->delete(route('user.exchange-accounts.destroy', $account))
            ->assertNotFound();

        $this->assertDatabaseHas('exchange_api_keys', [
            'id' => $account->id,
        ]);
    }

    public function test_user_cannot_delete_an_exchange_api_key_that_is_used_by_a_bot(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $this->createBot($user, $account);

        $response = $this->actingAs($user)
            ->from(route('user.exchange-accounts.destroy', $account))
            ->delete(route('user.exchange-accounts.destroy', $account));

        $response->assertRedirect(route('user.exchange-accounts.index'));
        $this->assertDatabaseHas('exchange_api_keys', [
            'id' => $account->id,
        ]);
    }
}
