<?php

namespace Tests\Unit\TradingBots;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Binance\Adapters\BinanceFuturesAdapter;
use App\Services\Exchanges\Bitget\Adapters\BitgetFuturesAdapter;
use App\Services\Exchanges\Bitget\Adapters\BitgetSpotAdapter;
use App\Services\Exchanges\Bybit\Adapters\BybitFuturesAdapter;
use App\Services\Exchanges\Bybit\Adapters\BybitSpotAdapter;
use App\Services\Exchanges\Kucoin\Adapters\KucoinFuturesAdapter;
use App\Services\Exchanges\Kucoin\Adapters\KucoinSpotAdapter;
use App\Services\Exchanges\Okx\Adapters\OkxFuturesAdapter;
use App\Services\Exchanges\Okx\Adapters\OkxSpotAdapter;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use App\Services\TradingBots\BotOrderExecutionService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

class ExchangeExecutionEvidenceTest extends TestCase
{
    #[DataProvider('positionResponses')]
    public function test_position_read_preserves_the_open_leg_and_rejects_ambiguous_positions(
        string $class,
        string $rowsPath,
        array $long,
        array $short,
        string $quantityField
    ): void {
        $flatLong = array_replace($long, [$quantityField => '0']);
        $adapter = $this->getMockBuilder($class)->disableOriginalConstructor()
            ->onlyMethods(['signedRequest', 'symbolInfo'])->getMock();
        $adapter->method('symbolInfo')->willReturn(['okx_ct_val' => '0.01']);
        $adapter->expects($this->exactly(2))->method('signedRequest')->willReturn(
            $this->positionResponse($rowsPath, [$flatLong, $short]),
            $this->positionResponse($rowsPath, [$long, $short]),
        );

        $position = $adapter->position(new ExchangeApiKey, 'BTCUSDT');
        $this->assertTrue($position['ok']);
        $this->assertEqualsWithDelta(-0.02, NormalizedExchangeData::positionFromResponse($position)['quantity'], 0.00000001);

        $ambiguous = $adapter->position(new ExchangeApiKey, 'BTCUSDT');
        $this->assertFalse($ambiguous['ok']);
        $this->assertStringContainsString('multiple open positions', $ambiguous['message']);
    }

    public static function positionResponses(): array
    {
        return [
            'Binance Futures' => [BinanceFuturesAdapter::class, 'data',
                ['symbol' => 'BTCUSDT', 'positionSide' => 'LONG', 'positionAmt' => '0.01'],
                ['symbol' => 'BTCUSDT', 'positionSide' => 'SHORT', 'positionAmt' => '-0.02'], 'positionAmt'],
            'Bybit Futures' => [BybitFuturesAdapter::class, 'data.result.list',
                ['symbol' => 'BTCUSDT', 'positionIdx' => 1, 'side' => 'Buy', 'size' => '0.01'],
                ['symbol' => 'BTCUSDT', 'positionIdx' => 2, 'side' => 'Sell', 'size' => '0.02'], 'size'],
            'Bitget Futures' => [BitgetFuturesAdapter::class, 'data.data',
                ['symbol' => 'BTCUSDT', 'holdSide' => 'long', 'total' => '0.01'],
                ['symbol' => 'BTCUSDT', 'holdSide' => 'short', 'total' => '0.02'], 'total'],
            'OKX Futures' => [OkxFuturesAdapter::class, 'data.data',
                ['instId' => 'BTC-USDT-SWAP', 'posSide' => 'long', 'pos' => '1'],
                ['instId' => 'BTC-USDT-SWAP', 'posSide' => 'short', 'pos' => '2'], 'pos'],
        ];
    }

    public function test_kucoin_requires_quantity_before_reporting_flat(): void
    {
        $adapter = $this->getMockBuilder(KucoinFuturesAdapter::class)->disableOriginalConstructor()
            ->onlyMethods(['signedRequest', 'contractForCanonicalSymbol'])->getMock();
        $adapter->method('contractForCanonicalSymbol')->willReturn(['symbol' => 'XBTUSDTM', 'multiplier' => 0.001]);
        $adapter->expects($this->exactly(2))->method('signedRequest')->willReturn(
            ['ok' => true, 'data' => ['data' => ['symbol' => 'XBTUSDTM']]],
            ['ok' => true, 'data' => ['data' => ['symbol' => 'XBTUSDTM', 'currentQty' => 0]]],
        );

        $this->assertFalse($adapter->position(new ExchangeApiKey, 'BTCUSDT')['ok']);
        $position = $adapter->position(new ExchangeApiKey, 'BTCUSDT');
        $this->assertTrue($position['ok']);
        $this->assertSame(0.0, NormalizedExchangeData::positionFromResponse($position)['quantity']);
    }

    #[DataProvider('rejectedOrders')]
    public function test_order_rejection_and_uncertain_submission_stay_distinct(
        string $class,
        array $rejection,
        array $uncertain,
        array $stubs = []
    ): void {
        $adapter = $this->getMockBuilder($class)->disableOriginalConstructor()
            ->onlyMethods(['signedRequest', ...array_keys($stubs)])->getMock();
        foreach ($stubs as $method => $value) {
            $adapter->method($method)->willReturn($value);
        }
        $format = new ReflectionMethod($class, 'formatResponse');
        $adapter->expects($this->exactly(4))->method('signedRequest')->willReturn(
            $format->invoke($adapter, 200, json_encode($rejection)),
            $format->invoke($adapter, 200, json_encode($uncertain)),
            $format->invoke($adapter, 408, json_encode($rejection)),
            $format->invoke($adapter, 409, json_encode($uncertain)),
        );

        $execution = (new ReflectionClass(BotOrderExecutionService::class))->newInstanceWithoutConstructor();
        $classifier = new ReflectionMethod(BotOrderExecutionService::class, 'orderSubmissionWasRejected');
        $account = new ExchangeApiKey;
        $order = [
            'symbol' => 'BTCUSDT', 'side' => 'SELL', 'quantity' => '0.02', 'margin_mode' => 'isolated',
            'configure_position' => false, 'client_order_id' => 'test-scale-in',
        ];

        $rejected = $adapter->placeMarketOrder($account, $order);
        $this->assertSame('rejected', $rejected['status']);
        $this->assertFalse($rejected['ok']);
        $this->assertTrue($classifier->invoke($execution, $rejected));
        $this->assertFalse($classifier->invoke($execution, $adapter->placeMarketOrder($account, $order)));
        $this->assertFalse($classifier->invoke($execution, $adapter->placeMarketOrder($account, $order)));
        $this->assertFalse($classifier->invoke($execution, $adapter->placeMarketOrder($account, $order)));
    }

    public static function rejectedOrders(): array
    {
        $okxRejection = ['code' => '1', 'msg' => '', 'data' => [['sCode' => '51008', 'sMsg' => 'Insufficient margin']]];
        $okxUnknown = ['code' => '0', 'msg' => '', 'data' => [['sCode' => '50004', 'sMsg' => 'Timeout']]];
        $bitgetRejection = ['code' => '40754', 'msg' => 'Insufficient balance'];
        $bitgetUnknown = ['code' => '40010', 'msg' => 'Timeout'];

        return [
            'Bybit Futures' => [BybitFuturesAdapter::class,
                ['retCode' => 110007, 'retMsg' => 'Insufficient balance'], ['retCode' => 10014, 'retMsg' => 'Duplicate']],
            'Bybit Spot' => [BybitSpotAdapter::class,
                ['retCode' => 170131, 'retMsg' => 'Insufficient balance'], ['retCode' => 170146, 'retMsg' => 'Timeout']],
            'Bitget Futures' => [BitgetFuturesAdapter::class, $bitgetRejection, $bitgetUnknown, ['positionMode' => 'one_way_mode']],
            'Bitget Spot' => [BitgetSpotAdapter::class, $bitgetRejection, $bitgetUnknown],
            'OKX Futures' => [OkxFuturesAdapter::class, $okxRejection, $okxUnknown, [
                'positionMode' => 'net_mode', 'symbolInfo' => ['okx_ct_val' => '0.01', 'okx_lot_sz' => '1', 'okx_min_sz' => '1'],
            ]],
            'OKX Spot' => [OkxSpotAdapter::class, $okxRejection, $okxUnknown],
            'KuCoin Futures' => [KucoinFuturesAdapter::class,
                ['code' => '300003', 'msg' => 'Insufficient balance'], ['code' => '500000', 'msg' => 'Internal error'],
                ['contractForCanonicalSymbol' => ['symbol' => 'XBTUSDTM', 'multiplier' => 0.001]]],
            'KuCoin Spot' => [KucoinSpotAdapter::class,
                ['code' => '200004', 'msg' => 'Insufficient balance'], ['code' => '500000', 'msg' => 'Internal error']],
        ];
    }

    private function positionResponse(string $path, array $rows): array
    {
        $response = ['ok' => true, 'json_list' => true];
        data_set($response, $path, $rows);

        return $response;
    }
}
