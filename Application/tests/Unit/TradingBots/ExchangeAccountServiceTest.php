<?php

namespace Tests\Unit\TradingBots;

use App\Models\Exchange;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeLabelService;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\ExchangeAccountIdentityService;
use App\Services\TradingBots\ExchangeAccountService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ExchangeAccountServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_update_for_user_preserves_existing_credentials_when_new_values_are_blank(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'name' => 'Primary Account',
            'description' => 'Original description',
            'key' => 'existing-key',
            'secret' => 'existing-secret',
            'is_live' => false,
        ]);

        $service = $this->makeService();

        $updated = $service->updateForUser($user, $account, [
            'exchange_id' => $exchange->id,
            'name' => 'Renamed Account',
            'description' => 'Updated description',
            'mode' => 'testnet',
            'api_key' => '',
            'api_secret' => '',
        ]);

        $this->assertSame('Renamed Account', $updated->name);
        $this->assertSame('Updated description', $updated->description);
        $this->assertFalse((bool) $updated->is_live);
        $this->assertSame('existing-key', $updated->key);
        $this->assertSame('existing-secret', $updated->secret);
        $this->assertArrayNotHasKey('key', $updated->toArray());
        $this->assertArrayNotHasKey('secret', $updated->toArray());
        $this->assertNotSame('existing-key', (string) DB::table('exchange_api_keys')->where('id', $updated->id)->value('key'));
        $this->assertNotSame('existing-secret', (string) DB::table('exchange_api_keys')->where('id', $updated->id)->value('secret'));
    }

    public function test_update_for_user_replaces_credentials_when_new_values_are_provided(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'key' => 'old-key',
            'secret' => 'old-secret',
            'is_live' => true,
        ]);

        $service = $this->makeService();

        $updated = $service->updateForUser($user, $account, [
            'exchange_id' => $exchange->id,
            'name' => 'Primary Binance',
            'description' => 'Rotated credentials',
            'mode' => 'testnet',
            'api_key' => 'new-key',
            'api_secret' => 'new-secret',
        ]);

        $this->assertFalse((bool) $updated->is_live);
        $this->assertSame('new-key', $updated->key);
        $this->assertSame('new-secret', $updated->secret);
        $this->assertArrayNotHasKey('key', $updated->toArray());
        $this->assertArrayNotHasKey('secret', $updated->toArray());
        $this->assertNotSame('new-key', (string) DB::table('exchange_api_keys')->where('id', $updated->id)->value('key'));
        $this->assertNotSame('new-secret', (string) DB::table('exchange_api_keys')->where('id', $updated->id)->value('secret'));
    }

    public function test_create_for_user_trims_exchange_credentials_before_testing_and_saving(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
        ]);
        $user = $this->createSubscribedUser();
        $service = $this->makeService();

        $account = $service->createForUser($user, [
            'exchange_id' => $exchange->id,
            'name' => 'Trimmed Account',
            'description' => 'Whitespace should be removed',
            'mode' => 'testnet',
            'api_key' => "  trimmed-key  \n",
            'api_secret' => "  trimmed-secret  \r\n",
        ]);

        $this->assertSame('trimmed-key', $account->key);
        $this->assertSame('trimmed-secret', $account->secret);
    }

    public function test_update_for_user_trims_replaced_credentials_before_saving(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
        ]);
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'key' => 'old-key',
            'secret' => 'old-secret',
            'is_live' => false,
        ]);
        $service = $this->makeService();

        $updated = $service->updateForUser($user, $account, [
            'exchange_id' => $exchange->id,
            'name' => 'Trimmed Update',
            'description' => 'Trimmed credentials',
            'mode' => 'testnet',
            'api_key' => "  next-key \n",
            'api_secret' => "  next-secret \r\n",
        ]);

        $this->assertSame('next-key', $updated->key);
        $this->assertSame('next-secret', $updated->secret);
    }

    public function test_create_for_user_normalizes_allowed_symbols(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
        ]);
        $user = $this->createSubscribedUser();
        $service = $this->makeService();

        $account = $service->createForUser($user, [
            'exchange_id' => $exchange->id,
            'name' => 'Symbol Limited Account',
            'description' => 'Only selected pairs should be saved',
            'mode' => 'testnet',
            'api_key' => 'account-key',
            'api_secret' => 'account-secret',
            'allowed_symbols' => [' btcusdt ', 'ETHUSDT', 'btcusdt', ''],
        ]);

        $this->assertSame('BTCUSDT,ETHUSDT', $account->allowed_symbols);
    }

    public function test_create_for_user_rejects_exchange_connection_failure(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Bybit Futures',
            'driver' => Exchange::DRIVER_BYBIT_FUTURES,
            'vendor' => Exchange::VENDOR_BYBIT,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $user = $this->createSubscribedUser();
        $service = $this->makeService([
            'ok' => false,
            'status' => 'failed',
            'message' => 'HTTP 401: Bybit request failed.',
        ]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->expectExceptionMessage('HTTP 401: Bybit request failed.');

        $service->createForUser($user, [
            'exchange_id' => $exchange->id,
            'name' => 'Invalid Bybit Account',
            'description' => 'Should not save failed credentials',
            'mode' => 'testnet',
            'api_key' => 'invalid-key',
            'api_secret' => 'invalid-secret',
        ]);
    }

    public function test_create_for_user_without_exchange_id_prefers_futures_driver_metadata(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Primary Futures Venue',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $user = $this->createSubscribedUser();
        $service = $this->makeService();

        $account = $service->createForUser($user, [
            'name' => 'Default Futures Account',
            'description' => 'No exchange id supplied',
            'mode' => 'testnet',
            'api_key' => 'account-key',
            'api_secret' => 'account-secret',
        ]);

        $this->assertSame($exchange->id, $account->exchange_id);
    }

    public function test_create_for_user_duplicate_account_message_uses_exchange_account_descriptor(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $user = $this->createSubscribedUser();
        $this->createExchangeApiKey($user, $exchange, [
            'is_live' => false,
            'account_scope_hash' => hash('sha256', implode('|', [
                $exchange->id,
                'testnet',
                'exchange_account',
                'accountAlias:shared-binance-account',
            ])),
            'account_scope_source' => 'exchange_account',
            'account_scope_label' => 'Binance Futures account 1',
        ]);

        $service = $this->makeService([
            'ok' => true,
            'data' => [
                ['accountAlias' => 'shared-binance-account'],
            ],
        ]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->expectExceptionMessage('This Binance account/sub-account is already connected. Use the existing connection. Another API key for the same exchange is allowed only when it belongs to a different account or sub-account.');

        $service->createForUser($user, [
            'exchange_id' => $exchange->id,
            'name' => 'Duplicate Futures Account',
            'description' => 'Same exchange identity',
            'mode' => 'testnet',
            'api_key' => 'duplicate-key',
            'api_secret' => 'duplicate-secret',
        ]);
    }

    public function test_create_for_user_allows_different_account_on_same_exchange(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $user = $this->createSubscribedUser();
        $this->createExchangeApiKey($user, $exchange, [
            'is_live' => false,
            'account_scope_hash' => hash('sha256', implode('|', [
                $exchange->id,
                'testnet',
                'exchange_account',
                'accountAlias:first-binance-account',
            ])),
        ]);

        $service = $this->makeService([
            'ok' => true,
            'data' => [
                ['accountAlias' => 'second-binance-account'],
            ],
        ]);

        $account = $service->createForUser($user, [
            'exchange_id' => $exchange->id,
            'name' => 'Second Futures Account',
            'description' => 'Different account on the same exchange',
            'mode' => 'testnet',
            'api_key' => 'second-account-key',
            'api_secret' => 'second-account-secret',
        ]);

        $this->assertSame((int) $exchange->id, (int) $account->exchange_id);
        $this->assertSame('Second Futures Account', $account->name);
    }

    public function test_update_for_user_clears_allowed_symbols_when_none_are_selected(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
        ]);
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'allowed_symbols' => 'BTCUSDT,ETHUSDT',
        ]);
        $service = $this->makeService();

        $updated = $service->updateForUser($user, $account, [
            'exchange_id' => $exchange->id,
            'name' => 'Any Symbol Account',
            'description' => 'No symbol restriction',
            'mode' => 'testnet',
            'api_key' => '',
            'api_secret' => '',
            'allowed_symbols' => [],
        ]);

        $this->assertNull($updated->allowed_symbols);
    }

    public function test_test_uses_exchange_specific_mode_settings(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'is_live' => false,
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

        $service = $this->makeService();
        $response = $service->test($account);

        $this->assertFalse($response['ok']);
        $this->assertSame('failed', $response['status']);
        $this->assertSame('Testnet / demo trading is disabled by admin settings.', $response['message']);
    }

    public function test_create_for_user_rejects_disabled_exchange_mode(): void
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

        $service = $this->makeService();

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->expectExceptionMessage('Testnet / demo trading is disabled by admin settings.');

        $service->createForUser($user, [
            'exchange_id' => $exchange->id,
            'name' => 'Blocked Testnet Account',
            'description' => 'Should fail',
            'mode' => 'testnet',
            'api_key' => 'blocked-key',
            'api_secret' => 'blocked-secret',
        ]);
    }

    public function test_create_for_user_rejects_creation_blocked_exchange_state(): void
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
                'testnet_enabled' => true,
                'live_enabled' => true,
                'retirement_state' => 'creation_blocked',
                'retirement_deadline_at' => now()->addDays(7)->toDateTimeString(),
                'retirement_notice_days' => '7,3,1,0',
                'retirement_email_enabled' => true,
                'demo_base_url' => 'https://demo-api.binance.com',
                'legacy_testnet_base_url' => '',
                'live_base_url' => 'https://api.binance.com',
                'ca_bundle_path' => '',
                'ssl_verify' => true,
            ])]
        );

        $service = $this->makeService();

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->expectExceptionMessage('retirement mode');

        $service->createForUser($user, [
            'exchange_id' => $exchange->id,
            'name' => 'Blocked by Retirement State',
            'description' => 'Should fail',
            'mode' => 'testnet',
            'api_key' => 'blocked-key',
            'api_secret' => 'blocked-secret',
        ]);
    }

    public function test_create_for_user_requires_passphrase_for_bitget_accounts(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Bitget Futures',
            'driver' => Exchange::DRIVER_BITGET_FUTURES,
            'vendor' => Exchange::VENDOR_BITGET,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $user = $this->createSubscribedUser();
        $service = $this->makeService();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Bitget Futures API keys require an API passphrase.');

        $service->createForUser($user, [
            'exchange_id' => $exchange->id,
            'name' => 'Missing Passphrase',
            'description' => 'Should fail',
            'mode' => 'testnet',
            'api_key' => 'bitget-key',
            'api_secret' => 'bitget-secret',
        ]);
    }

    public function test_create_for_user_requires_passphrase_for_okx_accounts(): void
    {
        $exchange = $this->createExchange([
            'name' => 'OKX Futures',
            'driver' => Exchange::DRIVER_OKX_FUTURES,
            'vendor' => Exchange::VENDOR_OKX,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $user = $this->createSubscribedUser();
        $service = $this->makeService();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('OKX Futures API keys require an API passphrase.');

        $service->createForUser($user, [
            'exchange_id' => $exchange->id,
            'name' => 'Missing OKX Passphrase',
            'description' => 'Should fail',
            'mode' => 'testnet',
            'api_key' => 'okx-key',
            'api_secret' => 'okx-secret',
        ]);
    }

    protected function makeService(?array $connectionResponse = null): ExchangeAccountService
    {
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->allows('testConnection')->andReturn($connectionResponse ?? [
            'ok' => true,
            'data' => [
                ['accountAlias' => 'test-account'],
            ],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);

        return new ExchangeAccountService(
            $manager,
            app(BotSettingsService::class),
            app(ExchangeSettingsService::class),
            app(ExchangeAccountIdentityService::class),
            app(ExchangeLabelService::class)
        );
    }
}
