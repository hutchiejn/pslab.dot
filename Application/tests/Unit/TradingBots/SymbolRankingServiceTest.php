<?php

namespace Tests\Unit\TradingBots;

use App\Models\Symbol;
use App\Services\TradingBots\SymbolRankingService;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class SymbolRankingServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_default_rank_uses_next_exchange_rank_when_missing(): void
    {
        $exchange = $this->createExchange();

        Symbol::query()->create([
            'exchange_id' => $exchange->id,
            'name' => 'BTCUSDT',
            'symbol' => 'BTCUSDT',
            'ranking' => 1,
            'is_enabled' => true,
        ]);

        $ranking = app(SymbolRankingService::class)->defaultRankForPayload([
            'exchange_id' => $exchange->id,
            'ranking' => null,
        ]);

        $this->assertSame(2, $ranking);
    }
}
