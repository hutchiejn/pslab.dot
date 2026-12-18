<?php

namespace Tests\Unit\Services;

use App\Services\Exchanges\CoinGeckoTopSymbolsFetchService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CoinGeckoTopSymbolsFetchServiceTest extends TestCase
{
    public function test_market_cap_ranks_for_base_symbols_prefers_lower_rank_for_duplicate_tickers(): void
    {
        config(['services.coingecko.demo_api_key' => 'demo-key']);

        Http::fake([
            'https://api.coingecko.com/api/v3/coins/markets*' => Http::response([
                [
                    'symbol' => 'btc',
                    'image' => 'https://example.com/btc-a.png',
                    'market_cap_rank' => 3,
                    'total_volume' => 1000,
                ],
                [
                    'symbol' => 'btc',
                    'image' => 'https://example.com/btc-b.png',
                    'market_cap_rank' => 1,
                    'total_volume' => 500,
                ],
                [
                    'symbol' => 'eth',
                    'image' => 'https://example.com/eth.png',
                    'market_cap_rank' => 2,
                    'total_volume' => 900,
                ],
            ]),
        ]);

        $ranks = (new CoinGeckoTopSymbolsFetchService())
            ->marketCapRanksForBaseSymbols(['BTC', 'ETH', 'UNKNOWN']);

        $this->assertSame([
            'BTC' => 1,
            'ETH' => 2,
        ], $ranks);
    }
}
