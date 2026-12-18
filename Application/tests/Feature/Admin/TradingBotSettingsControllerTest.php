<?php

namespace Tests\Feature\Admin;

use App\Models\Settings;
use App\Models\Symbol;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class TradingBotSettingsControllerTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
        (require database_path('migrations/2026_11_11_000001_create_symbol_status_audits_table.php'))->up();
    }

    public function test_admin_settings_persist_webhook_whitelist_max_daily_orders_and_symbols(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange();
        $btc = $this->createSymbol($exchange, 'BTCUSDT');
        $eth = $this->createSymbol($exchange, 'ETHUSDT');

        $response = $this->actingAs($admin, 'admin')->post(route('admin.trading-bots.settings.update'), [
            'enabled' => 1,
            'global_kill_switch' => 0,
            'manual_test_payloads_enabled' => 0,
            'webhook_ip_whitelist_enabled' => 0,
            'exchange_api_key_whitelist_ips' => "3.121.67.74\n18.156.88.234",
            'tradingview_allowed_cidrs' => "52.89.214.238/32\n34.212.75.30/32",
            'max_leverage' => 25,
            'max_fixed_investment' => 2500,
            'max_daily_orders' => 7,
            'auto_pause_after_failures' => 4,
            'new_symbols' => 'SOLUSDT',
            'symbols' => [
                $btc->id => ['is_enabled' => 1],
                $eth->id => ['is_enabled' => 0],
            ],
            'bot_types' => [
                'oneway' => ['is_enabled' => 1],
                'reversal' => ['is_enabled' => 0],
            ],
        ]);

        $response->assertRedirect();

        Settings::flushCache();
        $settings = json_decode((string) DB::table('settings')->where('key', 'trading_bots')->value('value'), true);

        $this->assertSame(7, $settings['max_daily_orders']);
        $this->assertFalse((bool) $settings['webhook_ip_whitelist_enabled']);
        $this->assertFalse((bool) ($settings['manual_test_payloads_enabled'] ?? true));
        $this->assertSame("3.121.67.74\n18.156.88.234", $settings['exchange_api_key_whitelist_ips']);
        $this->assertSame("52.89.214.238/32\n34.212.75.30/32", $settings['tradingview_allowed_cidrs']);
        $this->assertSame('BTCUSDT,SOLUSDT', $settings['allowed_symbols']);
        $this->assertSame('oneway', $settings['enabled_bot_types']);
        $this->assertTrue((bool) Symbol::query()->where('name', 'BTCUSDT')->value('is_enabled'));
        $this->assertFalse((bool) Symbol::query()->where('name', 'ETHUSDT')->value('is_enabled'));
        $this->assertTrue((bool) Symbol::query()->where('name', 'SOLUSDT')->value('is_enabled'));
        $this->assertDatabaseHas('symbol_status_audits', [
            'admin_id' => $admin->id, 'scope' => 'selected', 'action' => 'disable', 'affected_count' => 1,
        ]);
    }

    public function test_admin_cannot_disable_last_enabled_symbol(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange();
        $btc = $this->createSymbol($exchange, 'BTCUSDT');

        $response = $this->from(route('admin.trading-bots.settings'))
            ->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.settings.update'), [
                'enabled' => 1,
                'global_kill_switch' => 0,
                'webhook_ip_whitelist_enabled' => 1,
                'max_leverage' => 20,
                'max_fixed_investment' => 1000,
                'max_daily_orders' => 5,
                'auto_pause_after_failures' => 3,
                'symbols' => [
                    $btc->id => ['is_enabled' => 0],
                ],
                'bot_types' => [
                    'oneway' => ['is_enabled' => 1],
                    'reversal' => ['is_enabled' => 1],
                ],
            ]);

        $response->assertRedirect(route('admin.trading-bots.settings'));
        $response->assertSessionHasErrors('symbols');
        $this->assertTrue((bool) $btc->fresh()->is_enabled);
    }

    public function test_admin_cannot_disable_last_enabled_bot_type(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');

        $response = $this->from(route('admin.trading-bots.settings'))
            ->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.settings.update'), [
                'enabled' => 1,
                'global_kill_switch' => 0,
                'webhook_ip_whitelist_enabled' => 1,
                'max_leverage' => 20,
                'max_fixed_investment' => 1000,
                'max_daily_orders' => 5,
                'auto_pause_after_failures' => 3,
                'bot_types' => [
                    'oneway' => ['is_enabled' => 0],
                    'reversal' => ['is_enabled' => 0],
                ],
            ]);

        $response->assertRedirect(route('admin.trading-bots.settings'));
        $response->assertSessionHasErrors('bot_types');
    }

    public function test_admin_settings_save_without_symbols_payload_preserves_existing_allowed_symbols(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance Perpetual Futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT', false);

        $response = $this->from(route('admin.trading-bots.settings'))
            ->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.settings.update'), [
                'enabled' => 1,
                'global_kill_switch' => 0,
                'manual_test_payloads_enabled' => 0,
                'webhook_ip_whitelist_enabled' => 1,
                'tradingview_allowed_cidrs' => "52.89.214.238/32",
                'max_leverage' => 20,
                'max_fixed_investment' => 1000,
                'max_daily_orders' => 5,
                'auto_pause_after_failures' => 3,
                'webhook_timestamp_max_skew_seconds' => 15,
                'bot_types' => [
                    'oneway' => ['is_enabled' => 1],
                    'reversal' => ['is_enabled' => 1],
                ],
            ]);

        $response->assertRedirect(route('admin.trading-bots.settings'));
        $response->assertSessionDoesntHaveErrors();

        Settings::flushCache();
        $settings = json_decode((string) DB::table('settings')->where('key', 'trading_bots')->value('value'), true);

        $this->assertSame('BTCUSDT', $settings['allowed_symbols']);
        $this->assertFalse((bool) ($settings['manual_test_payloads_enabled'] ?? true));
        $this->assertSame(15, $settings['webhook_timestamp_max_skew_seconds']);
    }

    public function test_trading_bot_settings_template_does_not_show_selectable_symbols_section(): void
    {
        $template = file_get_contents(resource_path('views/admin/bots/settings.blade.php'));

        $this->assertStringNotContainsString('Selectable Symbols', $template);
        $this->assertStringNotContainsString('Add New Symbols', $template);
        $this->assertStringContainsString('Manual Test Payloads', $template);
    }
}
