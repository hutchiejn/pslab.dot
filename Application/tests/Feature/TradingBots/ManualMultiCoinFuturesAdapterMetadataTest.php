<?php

namespace Tests\Feature\TradingBots;

use App\Services\Exchanges\Bitget\Adapters\BitgetFuturesAdapter;
use App\Services\Exchanges\Kucoin\Adapters\KucoinFuturesAdapter;
use App\Services\Exchanges\Okx\Adapters\OkxFuturesAdapter;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/** Tests actual adapter metadata mapping without instantiating HTTP clients. */
class ManualMultiCoinFuturesAdapterMetadataTest extends TestCase
{
    private function normalize(string $class, string $method, array $data): array
    {
        $reflection = new ReflectionClass($class);
        $adapter = $reflection->newInstanceWithoutConstructor();
        return $reflection->getMethod($method)->invoke($adapter, $data, 'BTCUSDT');
    }

    public function test_bitget_retains_status_perpetual_and_margin_currency(): void
    {
        $result = $this->normalize(BitgetFuturesAdapter::class, 'normalizeSymbolInfo', [
            'symbol' => 'BTCUSDT', 'baseCoin' => 'BTC', 'quoteCoin' => 'USDT',
            'symbolStatus' => 'normal', 'symbolType' => 'perpetual', 'supportMarginCoins' => ['USDT'],
            'minTradeNum' => '0.001', 'maxMarketOrderQty' => '100', 'sizeMultiplier' => '0.001', 'minTradeUSDT' => '5',
        ]);
        $this->assertSame('normal', $result['bitget_symbol_status']);
        $this->assertSame('perpetual', $result['bitget_symbol_type']);
        $this->assertSame('USDT-FUTURES', $result['bitget_product_type']);
        $this->assertSame(['USDT'], $result['bitget_support_margin_coins']);
    }

    public function test_okx_retains_raw_instrument_trading_and_settlement_fields(): void
    {
        $result = $this->normalize(OkxFuturesAdapter::class, 'normalizeSymbolInfo', [
            'instId' => 'BTC-USDT-SWAP', 'instType' => 'SWAP', 'state' => 'live',
            'baseCcy' => 'BTC', 'quoteCcy' => 'USDT', 'settleCcy' => 'USDT',
            'ctType' => 'linear', 'ctVal' => '0.01', 'ctValCcy' => 'BTC',
            'minSz' => '0.1', 'lotSz' => '0.1', 'maxMktSz' => '1000',
        ]);
        $this->assertSame('live', $result['okx_state']);
        $this->assertSame('SWAP', $result['okx_inst_type']);
        $this->assertSame('linear', $result['okx_ct_type']);
        $this->assertSame('USDT', $result['okx_settle_ccy']);
    }

    public function test_kucoin_retains_status_inverse_and_expiry_identity(): void
    {
        $result = $this->normalize(KucoinFuturesAdapter::class, 'normalizeContractInfo', [
            'symbol' => 'XBTUSDTM', 'quoteCurrency' => 'USDT', 'settleCurrency' => 'USDT',
            'baseCurrency' => 'XBT', 'status' => 'Open', 'isInverse' => false,
            'expireDate' => null, 'multiplier' => '0.001', 'lotSize' => '1', 'marketMaxOrderQty' => '10000',
        ]);
        $this->assertSame('Open', $result['kucoin_status']);
        $this->assertFalse($result['kucoin_is_inverse']);
        $this->assertNull($result['kucoin_expire_date']);
        $this->assertSame('USDT', $result['kucoin_settle_currency']);
    }
}
