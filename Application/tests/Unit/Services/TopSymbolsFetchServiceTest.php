<?php

namespace Tests\Unit\Services;

use App\Services\Exchanges\TopSymbolsFetchService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TopSymbolsFetchServiceTest extends TestCase
{
    public function test_fetches_top_bitget_spot_symbols_by_usdt_volume(): void
    {
        Http::fake([
            'https://api.bitget.com/api/v2/spot/market/tickers*' => Http::response([
                'code' => '00000',
                'data' => [
                    ['symbol' => 'ETHUSDT', 'usdtVolume' => '200'],
                    ['symbol' => 'BTCUSDT', 'quoteVolume' => '300'],
                    ['symbol' => 'BTCUSDC', 'usdtVolume' => '900'],
                ],
            ]),
        ]);

        $symbols = (new TopSymbolsFetchService())->topBitgetSpotSymbols(2);

        $this->assertSame(['BTCUSDT', 'ETHUSDT'], $symbols);
    }

    public function test_fetches_top_bitget_futures_symbols_with_usdt_product_type(): void
    {
        Http::fake([
            'https://api.bitget.com/api/v2/mix/market/tickers*' => Http::response([
                'code' => '00000',
                'data' => [
                    ['symbol' => 'SOLUSDT', 'usdtVolume' => '500'],
                    ['symbol' => 'BTCUSDT', 'usdtVolume' => '1000'],
                ],
            ]),
        ]);

        $symbols = (new TopSymbolsFetchService())->topBitgetFuturesSymbols(2);

        $this->assertSame(['BTCUSDT', 'SOLUSDT'], $symbols);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.bitget.com/api/v2/mix/market/tickers?productType=USDT-FUTURES');
    }

    public function test_fetches_top_kucoin_spot_symbols_by_quote_volume(): void
    {
        Http::fake([
            'https://api.kucoin.com/api/v1/market/allTickers*' => Http::response([
                'code' => '200000',
                'data' => [
                    'ticker' => [
                        ['symbol' => 'ETH-USDT', 'volValue' => '300'],
                        ['symbolName' => 'BTC-USDT', 'volValue' => '900'],
                        ['symbol' => 'BTC-USDC', 'volValue' => '1200'],
                    ],
                ],
            ]),
        ]);

        $symbols = (new TopSymbolsFetchService())->topKucoinSpotSymbols(2);

        $this->assertSame(['BTCUSDT', 'ETHUSDT'], $symbols);
    }

    public function test_fetches_top_kucoin_futures_symbols_from_active_contracts(): void
    {
        Http::fake([
            'https://api-futures.kucoin.com/api/v1/contracts/active*' => Http::response([
                'code' => '200000',
                'data' => [
                    [
                        'symbol' => 'ETHUSDTM',
                        'baseCurrency' => 'ETH',
                        'quoteCurrency' => 'USDT',
                        'status' => 'Open',
                        'turnoverOf24h' => 1000,
                    ],
                    [
                        'symbol' => 'XBTUSDTM',
                        'baseCurrency' => 'XBT',
                        'quoteCurrency' => 'USDT',
                        'status' => 'Open',
                        'turnoverOf24h' => 2000,
                    ],
                    [
                        'symbol' => 'SOLUSDTM',
                        'baseCurrency' => 'SOL',
                        'quoteCurrency' => 'USDT',
                        'status' => 'Closed',
                        'turnoverOf24h' => 3000,
                    ],
                ],
            ]),
        ]);

        $symbols = (new TopSymbolsFetchService())->topKucoinFuturesSymbols(3);

        $this->assertSame(['BTCUSDT', 'ETHUSDT'], $symbols);
    }

    public function test_fetches_top_okx_spot_symbols_by_quote_volume(): void
    {
        Http::fake([
            'https://www.okx.com/api/v5/market/tickers*' => Http::response([
                'code' => '0',
                'data' => [
                    ['instId' => 'ETH-USDT', 'volCcy24h' => '300'],
                    ['instId' => 'BTC-USDT', 'volCcy24h' => '900'],
                    ['instId' => 'BTC-USDC', 'volCcy24h' => '2000'],
                ],
            ]),
        ]);

        $symbols = (new TopSymbolsFetchService())->topOkxSpotSymbols(2);

        $this->assertSame(['BTCUSDT', 'ETHUSDT'], $symbols);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'instType=SPOT'));
    }

    public function test_fetches_top_okx_swap_symbols_by_turnover_score(): void
    {
        Http::fake([
            'https://www.okx.com/api/v5/market/tickers*' => Http::response([
                'code' => '0',
                'data' => [
                    ['instId' => 'ETH-USDT-SWAP', 'volCcy24h' => '20', 'last' => '2000'],
                    ['instId' => 'BTC-USDT-SWAP', 'volCcy24h' => '5', 'last' => '10000'],
                    ['instId' => 'SOL-USDC-SWAP', 'volCcy24h' => '100', 'last' => '200'],
                ],
            ]),
        ]);

        $symbols = (new TopSymbolsFetchService())->topOkxFuturesSymbols(2);

        $this->assertSame(['BTCUSDT', 'ETHUSDT'], $symbols);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'instType=SWAP'));
    }
}
