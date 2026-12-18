<?php

namespace Tests\Unit\TradingBots;

use App\Models\Symbol;
use App\Services\TradingBots\BotSettingsService;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotSettingsServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_allowed_symbols_prefers_symbol_column_when_symbols_table_is_available(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Bitget Futures',
        ]);

        Symbol::query()->create([
            'exchange_id' => $exchange->id,
            'name' => 'Bitcoin Perpetual',
            'symbol' => 'BTCUSDT',
            'quantity_decimal' => 3,
            'quantity_min' => 0.001,
            'price_decimal' => 2,
            'is_enabled' => true,
        ]);

        $allowedSymbols = app(BotSettingsService::class)->allowedSymbols();

        $this->assertContains('BTCUSDT', $allowedSymbols);
        $this->assertNotContains('BITCOIN PERPETUAL', $allowedSymbols);
    }

    public function test_allowed_symbols_falls_back_to_name_when_symbol_column_is_empty(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Bitget Futures',
        ]);

        Symbol::query()->create([
            'exchange_id' => $exchange->id,
            'name' => 'ETHUSDT',
            'symbol' => null,
            'quantity_decimal' => 3,
            'quantity_min' => 0.001,
            'price_decimal' => 2,
            'is_enabled' => true,
        ]);

        $allowedSymbols = app(BotSettingsService::class)->allowedSymbols();

        $this->assertContains('ETHUSDT', $allowedSymbols);
    }

    public function test_parent_and_copier_minimum_margins_are_independent_and_persisted(): void
    {
        $service = app(BotSettingsService::class);
        $this->assertSame(1.0, $service->float('min_parent_margin'));
        $this->assertSame(1.0, $service->float('min_copier_margin'));

        $this->assertTrue($service->update(['min_parent_margin' => 12.5, 'min_copier_margin' => 4.75]));
        $this->assertSame(12.5, app(BotSettingsService::class)->float('min_parent_margin'));
        $this->assertSame(4.75, app(BotSettingsService::class)->float('min_copier_margin'));
    }

    public function test_parent_and_copier_target_minimums_are_applied_separately(): void
    {
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $this->createExchange());
        app(BotSettingsService::class)->update(['min_parent_margin' => 20, 'min_copier_margin' => 5]);
        $targetService = app(\App\Services\TradingBots\BotExecutionTargetService::class);
        $data = ['investment_type' => 'Fixed', 'investment_value' => 10, 'leverage' => 10];

        try {
            $targetService->resolveInvestmentConfigurations(collect([$account]), $data);
            $this->fail('Parent investment below the admin minimum must be rejected.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('execution_target_configs.' . $account->id . '.investment_value', $e->errors());
        }

        $configuration = $targetService->resolveInvestmentConfigurations(collect([$account]), $data, 10);
        $this->assertEquals(10.0, $configuration[$account->id]['investment_value']);
    }

    public function test_exchange_api_key_whitelist_ips_are_normalized_from_commas_and_new_lines(): void
    {
        $settingsService = app(BotSettingsService::class);

        $this->assertTrue($settingsService->update([
            'exchange_api_key_whitelist_ips' => "3.121.67.74, 18.156.88.234\n3.68.22.15",
        ]));

        $this->assertSame(
            ['3.121.67.74', '18.156.88.234', '3.68.22.15'],
            $settingsService->exchangeApiKeyWhitelistIps()
        );
    }
}
