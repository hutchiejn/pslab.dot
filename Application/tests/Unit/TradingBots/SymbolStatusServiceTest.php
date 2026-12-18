<?php

namespace Tests\Unit\TradingBots;

use App\Models\Symbol;
use App\Services\TradingBots\SymbolStatusService;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class SymbolStatusServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
        (require database_path('migrations/2026_11_11_000001_create_symbol_status_audits_table.php'))->up();
    }

    public function test_symbol_status_service_enables_and_disables_symbols(): void
    {
        $exchange = $this->createExchange();
        $symbol = Symbol::query()->create([
            'exchange_id' => $exchange->id,
            'name' => 'BTCUSDT',
            'symbol' => 'BTCUSDT',
            'is_enabled' => true,
        ]);

        $service = app(SymbolStatusService::class);

        $scope = ['scope' => 'single', 'exchange_scope' => 'exchange', 'ids' => [$symbol->id]];
        $admin = $this->createAdmin();
        $service->change($scope + ['enabled' => false], $admin->id);
        $this->assertFalse($symbol->refresh()->is_enabled);

        $service->change($scope + ['enabled' => true], $admin->id);
        $this->assertTrue($symbol->refresh()->is_enabled);
    }
}
