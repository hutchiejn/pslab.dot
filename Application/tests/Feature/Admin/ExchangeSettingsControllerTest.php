<?php

namespace Tests\Feature\Admin;

use App\Models\Exchange;
use App\Models\Settings;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ExchangeSettingsControllerTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_binance_futures_settings_persist_under_exchange_id_key_without_changing_trading_bot_settings(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);

        $before = (string) DB::table('settings')->where('key', 'trading_bots')->value('value');

        $response = $this->actingAs($admin, 'admin')->post(route('admin.exchanges.settings.update', $exchange), [
            'enabled' => 1,
            'testnet_enabled' => 1,
            'live_enabled' => 0,
            'retirement_state' => 'active',
            'retirement_email_enabled' => 1,
            'retirement_notice_days' => '30,14,7,3,1,0',
            'testnet_base_url' => 'https://testnet.binancefuture.com',
            'demo_base_url' => 'https://demo-fapi.binance.com',
            'live_base_url' => 'https://fapi.binance.com',
        ]);

        $response->assertRedirect(route('admin.exchanges.settings', $exchange));

        Settings::flushCache();

        $this->assertSame($before, (string) DB::table('settings')->where('key', 'trading_bots')->value('value'));

        $saved = json_decode((string) DB::table('settings')->where('key', 'exchange_' . $exchange->id)->value('value'), true);

        $this->assertSame('https://testnet.binancefuture.com', $saved['testnet_base_url'] ?? null);
        $this->assertSame('https://demo-fapi.binance.com', $saved['demo_base_url'] ?? null);
        $this->assertSame('https://fapi.binance.com', $saved['live_base_url'] ?? null);
        $this->assertSame('active', $saved['retirement_state'] ?? null);
    }

    public function test_binance_spot_settings_persist_under_exchange_id_key(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot',
        ]);

        $response = $this->actingAs($admin, 'admin')->post(route('admin.exchanges.settings.update', $exchange), [
            'enabled' => 1,
            'testnet_enabled' => 1,
            'live_enabled' => 0,
            'retirement_state' => 'active',
            'retirement_email_enabled' => 1,
            'retirement_notice_days' => '30,14,7,3,1,0',
            'demo_base_url' => 'https://demo-api.binance.com',
            'legacy_testnet_base_url' => 'https://testnet.binance.vision',
            'live_base_url' => 'https://api.binance.com',
        ]);

        $response->assertRedirect(route('admin.exchanges.settings', $exchange));

        Settings::flushCache();

        $saved = json_decode((string) DB::table('settings')->where('key', 'exchange_' . $exchange->id)->value('value'), true);

        $this->assertSame('https://demo-api.binance.com', $saved['demo_base_url'] ?? null);
        $this->assertSame('https://testnet.binance.vision', $saved['legacy_testnet_base_url'] ?? null);
        $this->assertSame('https://api.binance.com', $saved['live_base_url'] ?? null);
        $this->assertSame('active', $saved['retirement_state'] ?? null);
    }

    public function test_settings_validation_uses_driver_metadata_instead_of_display_name(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange([
            'name' => 'Primary Spot Venue',
            'driver' => Exchange::DRIVER_BINANCE_SPOT,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]);

        $response = $this->actingAs($admin, 'admin')->post(route('admin.exchanges.settings.update', $exchange), [
            'enabled' => 1,
            'testnet_enabled' => 1,
            'live_enabled' => 0,
            'retirement_state' => 'active',
            'retirement_email_enabled' => 1,
            'retirement_notice_days' => '30,14,7,3,1,0',
            'demo_base_url' => 'https://demo-api.binance.com',
            'legacy_testnet_base_url' => 'https://testnet.binance.vision',
            'live_base_url' => 'https://api.binance.com',
        ]);

        $response->assertRedirect(route('admin.exchanges.settings', $exchange));
        $response->assertSessionHasNoErrors();

        Settings::flushCache();

        $saved = json_decode((string) DB::table('settings')->where('key', 'exchange_' . $exchange->id)->value('value'), true);

        $this->assertSame('https://demo-api.binance.com', $saved['demo_base_url'] ?? null);
        $this->assertArrayNotHasKey('testnet_base_url', $saved);
        $this->assertSame('https://api.binance.com', $saved['live_base_url'] ?? null);
    }

    public function test_exchange_settings_toggles_can_all_be_disabled_when_check_boxes_are_absent(): void
    {
        $admin = $this->createAdmin();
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
                'retirement_email_enabled' => true,
                'retirement_state' => 'active',
                'retirement_notice_days' => '30,14,7,3,1,0',
                'testnet_base_url' => 'https://testnet.binancefuture.com',
                'demo_base_url' => 'https://demo-fapi.binance.com',
                'live_base_url' => 'https://fapi.binance.com',
            ])]
        );

        $response = $this->actingAs($admin, 'admin')->post(route('admin.exchanges.settings.update', $exchange), [
            'retirement_state' => 'active',
            'retirement_notice_days' => '30,14,7,3,1,0',
            'testnet_base_url' => 'https://testnet.binancefuture.com',
            'demo_base_url' => 'https://demo-fapi.binance.com',
            'live_base_url' => 'https://fapi.binance.com',
        ]);

        $response->assertRedirect(route('admin.exchanges.settings', $exchange));

        Settings::flushCache();

        $saved = json_decode((string) DB::table('settings')->where('key', 'exchange_' . $exchange->id)->value('value'), true);

        $this->assertFalse((bool) ($saved['enabled'] ?? true));
        $this->assertFalse((bool) ($saved['testnet_enabled'] ?? true));
        $this->assertFalse((bool) ($saved['live_enabled'] ?? true));
        $this->assertFalse((bool) ($saved['retirement_email_enabled'] ?? true));
    }

    public function test_exchange_settings_template_uses_allow_mode_copy(): void
    {
        $template = file_get_contents(resource_path('views/admin/exchanges/settings.blade.php'));

        $this->assertStringContainsString("admin_lang('Allow testnet / demo')", $template);
        $this->assertStringContainsString("admin_lang('Allow live trading')", $template);
        $this->assertStringContainsString('connection testing', $template);
        $this->assertStringContainsString('bot activation/resume', $template);
        $this->assertStringContainsString('webhook trade execution', $template);
        $this->assertStringNotContainsString("admin_lang('Testnet / demo enabled')", $template);
        $this->assertStringNotContainsString("admin_lang('Live trading enabled')", $template);
    }

    public function test_creation_blocked_state_keeps_legacy_mode_toggles_aligned_for_existing_accounts(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);
        $user = $this->createSubscribedUser();
        $this->createExchangeApiKey($user, $exchange, [
            'is_live' => true,
        ]);

        $response = $this->actingAs($admin, 'admin')->post(route('admin.exchanges.settings.update', $exchange), [
            'retirement_state' => 'creation_blocked',
            'retirement_email_enabled' => 1,
            'retirement_notice_days' => '7,3,1,0',
            'retirement_deadline_at' => now()->addDays(7)->toDateTimeString(),
            // Legacy toggles intentionally omitted.
            'testnet_base_url' => 'https://testnet.binancefuture.com',
            'demo_base_url' => 'https://demo-fapi.binance.com',
            'live_base_url' => 'https://fapi.binance.com',
        ]);

        $response->assertRedirect(route('admin.exchanges.settings', $exchange));

        Settings::flushCache();
        $saved = json_decode((string) DB::table('settings')->where('key', 'exchange_' . $exchange->id)->value('value'), true);

        $this->assertTrue((bool) ($saved['enabled'] ?? false));
        $this->assertTrue((bool) ($saved['live_enabled'] ?? false));
        $this->assertSame('creation_blocked', $saved['retirement_state'] ?? null);
    }
}
