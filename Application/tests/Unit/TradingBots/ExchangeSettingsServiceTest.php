<?php

namespace Tests\Unit\TradingBots;

use App\Models\Exchange;
use App\Models\Settings;
use App\Services\Exchanges\ExchangeSettingsService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ExchangeSettingsServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_id_based_settings_override_legacy_name_key_settings(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);

        DB::table('settings')->insert([
            ['key' => 'exchange_binance_futures', 'value' => json_encode([
                'enabled' => true,
                'testnet_enabled' => false,
                'live_enabled' => false,
                'testnet_base_url' => 'https://legacy.example.test',
                'demo_base_url' => 'https://legacy-demo.example.test',
                'live_base_url' => 'https://legacy-live.example.test',
                'ca_bundle_path' => '',
                'ssl_verify' => true,
            ])],
            ['key' => 'exchange_' . $exchange->id, 'value' => json_encode([
                'enabled' => true,
                'testnet_enabled' => true,
                'live_enabled' => true,
                'testnet_base_url' => 'https://id.example.test',
                'demo_base_url' => 'https://id-demo.example.test',
                'live_base_url' => 'https://id-live.example.test',
                'ca_bundle_path' => '',
                'ssl_verify' => true,
            ])],
        ]);
        Settings::flushCache();

        $settings = app(ExchangeSettingsService::class)->forExchange($exchange);

        $this->assertSame('https://id.example.test', $settings['testnet_base_url']);
        $this->assertSame('https://id-demo.example.test', $settings['demo_base_url']);
        $this->assertSame('https://id-live.example.test', $settings['live_base_url']);
    }

    public function test_legacy_name_key_is_used_when_id_key_is_missing(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);

        DB::table('settings')->insert([
            'key' => 'exchange_binance_futures',
            'value' => json_encode([
                'enabled' => true,
                'testnet_enabled' => false,
                'live_enabled' => false,
                'testnet_base_url' => 'https://legacy.example.test',
                'demo_base_url' => 'https://legacy-demo.example.test',
                'live_base_url' => 'https://legacy-live.example.test',
                'ca_bundle_path' => '',
                'ssl_verify' => true,
            ]),
        ]);
        Settings::flushCache();

        $settings = app(ExchangeSettingsService::class)->forExchange($exchange);

        $this->assertSame('https://legacy.example.test', $settings['testnet_base_url']);
        $this->assertSame('https://legacy-demo.example.test', $settings['demo_base_url']);
        $this->assertSame('https://legacy-live.example.test', $settings['live_base_url']);
    }

    public function test_binance_spot_testnet_defaults_to_demo_base_url_without_legacy_override(): void
    {
        $baseUrl = app(ExchangeSettingsService::class)->baseUrlForExchangeName('Binance Spot', 'testnet');

        $this->assertSame('https://demo-api.binance.com', $baseUrl);
    }

    public function test_exchange_defaults_prefer_explicit_driver_metadata_over_display_name(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Primary Demo Account',
            'driver' => 'binance_spot',
            'vendor' => 'binance',
            'market_type' => 'spot',
        ]);

        $settings = app(ExchangeSettingsService::class)->forExchange($exchange);

        $this->assertSame('https://demo-api.binance.com', $settings['demo_base_url']);
        $this->assertSame('https://api.binance.com', $settings['live_base_url']);
        $this->assertArrayHasKey('legacy_testnet_base_url', $settings);
        $this->assertArrayNotHasKey('testnet_base_url', $settings);
    }

    public function test_bybit_futures_defaults_use_v5_testnet_and_live_base_urls(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Bybit Futures',
            'driver' => Exchange::DRIVER_BYBIT_FUTURES,
            'vendor' => Exchange::VENDOR_BYBIT,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);

        $settings = app(ExchangeSettingsService::class)->forExchange($exchange);

        $this->assertSame('https://api-testnet.bybit.com', $settings['testnet_base_url']);
        $this->assertSame('https://api.bybit.com', $settings['live_base_url']);
        $this->assertTrue($settings['testnet_enabled']);
        $this->assertFalse($settings['live_enabled']);
    }

    public function test_bybit_spot_defaults_use_v5_demo_and_live_base_urls(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Bybit Spot',
            'driver' => Exchange::DRIVER_BYBIT_SPOT,
            'vendor' => Exchange::VENDOR_BYBIT,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]);

        $settings = app(ExchangeSettingsService::class)->forExchange($exchange);

        $this->assertSame('https://api-demo.bybit.com', $settings['testnet_base_url']);
        $this->assertSame('https://api.bybit.com', $settings['live_base_url']);
        $this->assertTrue($settings['testnet_enabled']);
        $this->assertFalse($settings['live_enabled']);
    }

    public function test_kucoin_spot_testnet_execution_remains_disabled_by_default(): void
    {
        $exchange = $this->createExchange([
            'name' => 'KuCoin Spot',
            'driver' => Exchange::DRIVER_KUCOIN_SPOT,
            'vendor' => Exchange::VENDOR_KUCOIN,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]);

        $service = app(ExchangeSettingsService::class);
        $settings = $service->forExchange($exchange);

        $this->assertFalse($settings['testnet_enabled']);
        $this->assertSame('', $settings['testnet_base_url']);
        $this->assertFalse($service->canExecuteInMode($exchange, ExchangeSettingsService::MODE_TESTNET));
    }

    public function test_okx_futures_defaults_use_okx_base_urls(): void
    {
        $exchange = $this->createExchange([
            'name' => 'OKX Futures',
            'driver' => Exchange::DRIVER_OKX_FUTURES,
            'vendor' => Exchange::VENDOR_OKX,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);

        $settings = app(ExchangeSettingsService::class)->forExchange($exchange);

        $this->assertSame('https://www.okx.com', $settings['testnet_base_url']);
        $this->assertSame('https://www.okx.com', $settings['live_base_url']);
        $this->assertTrue($settings['testnet_enabled']);
        $this->assertFalse($settings['live_enabled']);
    }

    public function test_update_writes_exchange_settings_to_id_based_key(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);

        $updated = app(ExchangeSettingsService::class)->update($exchange, [
            'enabled' => true,
            'testnet_enabled' => true,
            'live_enabled' => false,
            'testnet_base_url' => 'https://persisted.example.test',
            'demo_base_url' => 'https://persisted-demo.example.test',
            'live_base_url' => 'https://persisted-live.example.test',
            'ca_bundle_path' => '',
            'ssl_verify' => true,
        ]);

        $this->assertTrue($updated);
        $this->assertNotNull(DB::table('settings')->where('key', 'exchange_' . $exchange->id)->value('value'));
        $this->assertNull(DB::table('settings')->where('key', 'exchange_binance_futures')->value('value'));
    }

    public function test_available_modes_only_include_enabled_exchange_modes(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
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
        Settings::flushCache();

        $availableModes = app(ExchangeSettingsService::class)->availableModesForExchange($exchange);

        $this->assertSame(['live'], $availableModes);
    }

    public function test_mode_disabled_messages_are_consistent_for_live_and_testnet(): void
    {
        $service = app(ExchangeSettingsService::class);

        $this->assertSame(
            'Live trading is disabled by admin settings.',
            $service->modeDisabledMessage('live')
        );
        $this->assertSame(
            'Testnet / demo trading is disabled by admin settings.',
            $service->modeDisabledMessage('testnet')
        );
    }

    public function test_creation_blocked_state_blocks_new_setup_but_allows_execution(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);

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
                'testnet_base_url' => 'https://testnet.binancefuture.com',
                'demo_base_url' => 'https://demo-fapi.binance.com',
                'live_base_url' => 'https://fapi.binance.com',
                'ca_bundle_path' => '',
                'ssl_verify' => true,
            ])]
        );
        Settings::flushCache();

        $service = app(ExchangeSettingsService::class);

        $this->assertFalse($service->canCreateInMode($exchange, ExchangeSettingsService::MODE_TESTNET));
        $this->assertTrue($service->canExecuteInMode($exchange, ExchangeSettingsService::MODE_TESTNET));
        $this->assertSame('creation_blocked', $service->retirementState($exchange));
    }

    public function test_retired_state_blocks_execution(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);

        DB::table('settings')->updateOrInsert(
            ['key' => 'exchange_' . $exchange->id],
            ['value' => json_encode([
                'enabled' => true,
                'testnet_enabled' => true,
                'live_enabled' => true,
                'retirement_state' => 'retired',
                'retirement_deadline_at' => now()->subDay()->toDateTimeString(),
                'retirement_notice_days' => '7,3,1,0',
                'retirement_email_enabled' => true,
                'testnet_base_url' => 'https://testnet.binancefuture.com',
                'demo_base_url' => 'https://demo-fapi.binance.com',
                'live_base_url' => 'https://fapi.binance.com',
                'ca_bundle_path' => '',
                'ssl_verify' => true,
            ])]
        );
        Settings::flushCache();

        $service = app(ExchangeSettingsService::class);

        $this->assertFalse($service->canCreateInMode($exchange, ExchangeSettingsService::MODE_TESTNET));
        $this->assertFalse($service->canExecuteInMode($exchange, ExchangeSettingsService::MODE_TESTNET));
        $this->assertSame('retired', $service->retirementState($exchange));
    }

    public function test_creation_blocked_auto_promotes_to_retired_when_deadline_has_passed(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);

        DB::table('settings')->updateOrInsert(
            ['key' => 'exchange_' . $exchange->id],
            ['value' => json_encode([
                'enabled' => true,
                'testnet_enabled' => true,
                'live_enabled' => true,
                'retirement_state' => 'creation_blocked',
                'retirement_deadline_at' => now()->subMinute()->toDateTimeString(),
                'retirement_notice_days' => '7,3,1,0',
                'retirement_email_enabled' => true,
                'testnet_base_url' => 'https://testnet.binancefuture.com',
                'demo_base_url' => 'https://demo-fapi.binance.com',
                'live_base_url' => 'https://fapi.binance.com',
                'ca_bundle_path' => '',
                'ssl_verify' => true,
            ])]
        );
        Settings::flushCache();

        $service = app(ExchangeSettingsService::class);

        $this->assertSame('retired', $service->retirementState($exchange));
        $this->assertFalse($service->canExecuteInMode($exchange, ExchangeSettingsService::MODE_TESTNET));
    }
}
