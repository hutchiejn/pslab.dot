<?php

namespace Tests\Feature\Admin;

use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ExchangeManagementControllerTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_admin_can_disable_exchange_from_index_management(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'is_visible' => true,
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->post(route('admin.exchanges.disable', $exchange));

        $response->assertRedirect(route('admin.exchanges.index'));
        $this->assertFalse((bool) $exchange->fresh()->is_visible);
    }

    public function test_admin_can_enable_exchange_from_index_management(): void
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange([
            'name' => 'Bybit',
            'is_visible' => false,
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->post(route('admin.exchanges.enable', $exchange));

        $response->assertRedirect(route('admin.exchanges.index'));
        $this->assertTrue((bool) $exchange->fresh()->is_visible);
    }

    public function test_exchange_index_hides_legacy_binance_row_when_specific_binance_variants_exist(): void
    {
        $admin = $this->createAdmin();
        $legacyBinance = $this->createExchange([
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

        $response = $this->actingAs($admin, 'admin')
            ->get(route('admin.exchanges.index'));

        $response->assertOk();
        $response->assertDontSeeText($legacyBinance->description);
        $response->assertSeeText('Binance Futures');
        $response->assertSeeText('Binance Spot');
    }

    public function test_exchange_index_keeps_legacy_binance_row_when_no_specific_variant_exists(): void
    {
        $admin = $this->createAdmin();
        $legacyBinance = $this->createExchange([
            'name' => 'Binance',
            'description' => 'Legacy Binance',
            'driver' => null,
            'vendor' => null,
            'market_type' => null,
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->get(route('admin.exchanges.index'));

        $response->assertOk();
        $response->assertSeeText($legacyBinance->name);
    }

    public function test_exchange_index_template_uses_manage_label_for_exchange_action_button(): void
    {
        $template = file_get_contents(resource_path('views/admin/exchanges/index.blade.php'));

        $this->assertStringContainsString("{{ admin_lang('Manage') }}", $template);
        $this->assertStringNotContainsString("{{ admin_lang('Settings') }}", $template);
    }

    public function test_admin_sidebar_uses_manage_exchange_label_for_exchange_navigation(): void
    {
        $template = file_get_contents(resource_path('views/admin/includes/sidebar.blade.php'));

        $this->assertStringContainsString("{{ admin_lang('Manage Exchange') }}", $template);
        $this->assertStringNotContainsString("<span><i class=\"fas fa-exchange-alt\"></i>{{ admin_lang('Exchanges') }}</span>", $template);
        $this->assertStringContainsString("route('admin.exchanges.index')", $template);
        $this->assertLessThan(
            strpos($template, "{{ admin_lang('Manage Symbols') }}"),
            strpos($template, "{{ admin_lang('Manage Exchange') }}")
        );
        $this->assertGreaterThan(
            strpos($template, "{{ admin_lang('Bots') }}"),
            strpos($template, "{{ admin_lang('Manage Exchange') }}")
        );
    }
}
