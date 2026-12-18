<?php

namespace Tests\Unit\TradingBots;

use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\ExchangeCapabilityService;
use PHPUnit\Framework\TestCase;

class ExchangeCapabilityServiceTest extends TestCase
{
    public function test_binance_spot_capabilities_block_leverage_shorts_and_reversal_rules(): void
    {
        $account = $this->accountFor([
            'name' => 'Display Name',
            'driver' => 'binance_spot',
            'vendor' => 'binance',
            'market_type' => 'spot',
        ]);
        $service = new ExchangeCapabilityService();
        $capabilities = $service->forAccount($account);

        $this->assertSame('spot', $capabilities->marketType());
        $this->assertFalse($capabilities->supportsLeverage());
        $this->assertFalse($capabilities->supportsShortPositions());
        $this->assertFalse($capabilities->supportsReverseSignals());
        $this->assertSame(1, $service->normalizeLeverage($account, 20));
        $this->assertSame(
            'Spot bots must use the Oneway behavior. Short/reversal execution is a futures-only flow.',
            $service->botTypeValidationMessage($account, 'reversal')
        );
        $this->assertSame(
            'Spot bots must use 1x sizing because spot exchanges do not support futures leverage.',
            $service->leverageValidationMessage($account, 2)
        );
    }

    public function test_bybit_spot_uses_shared_spot_capabilities_without_binance_specific_wording(): void
    {
        $account = $this->accountFor([
            'name' => 'Bybit Spot',
            'driver' => Exchange::DRIVER_BYBIT_SPOT,
            'vendor' => Exchange::VENDOR_BYBIT,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]);
        $service = new ExchangeCapabilityService();
        $capabilities = $service->forAccount($account);

        $this->assertSame('spot', $capabilities->marketType());
        $this->assertFalse($capabilities->supportsLeverage());
        $this->assertSame(1, $service->normalizeLeverage($account, 20));
        $this->assertSame(
            'Spot bots must use 1x sizing because spot exchanges do not support futures leverage.',
            $service->leverageValidationMessage($account, 2)
        );
    }

    public function test_binance_futures_capabilities_allow_leverage_shorts_and_reversal_rules(): void
    {
        $account = $this->accountFor([
            'name' => 'Display Name',
            'driver' => 'binance_futures',
            'vendor' => 'binance',
            'market_type' => 'futures',
        ]);
        $service = new ExchangeCapabilityService();
        $capabilities = $service->forAccount($account);

        $this->assertSame('futures', $capabilities->marketType());
        $this->assertTrue($capabilities->supportsLeverage());
        $this->assertTrue($capabilities->supportsShortPositions());
        $this->assertTrue($capabilities->supportsReverseSignals());
        $this->assertSame(20, $service->normalizeLeverage($account, 20));
        $this->assertNull($service->botTypeValidationMessage($account, 'reversal'));
        $this->assertNull($service->leverageValidationMessage($account, 20));
    }

    protected function accountFor(array $exchangeAttributes): ExchangeApiKey
    {
        $account = new ExchangeApiKey();
        $account->setRelation('exchange', new Exchange($exchangeAttributes));

        return $account;
    }
}
