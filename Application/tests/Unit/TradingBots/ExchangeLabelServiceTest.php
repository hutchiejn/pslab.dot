<?php

namespace Tests\Unit\TradingBots;

use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\ExchangeLabelService;
use PHPUnit\Framework\TestCase;

class ExchangeLabelServiceTest extends TestCase
{
    public function test_account_descriptor_preserves_binance_sub_account_wording(): void
    {
        $account = new ExchangeApiKey();
        $account->setRelation('exchange', new Exchange([
            'name' => 'Binance Futures',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]));

        $this->assertSame(
            'Binance account/sub-account',
            (new ExchangeLabelService())->accountDescriptor($account)
        );
    }

    public function test_account_descriptor_uses_exchange_label_for_generic_exchange_metadata(): void
    {
        $account = new ExchangeApiKey();
        $account->setRelation('exchange', new Exchange([
            'name' => 'Demo Futures Venue',
            'driver' => 'demo_futures',
            'vendor' => 'demo',
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]));

        $this->assertSame(
            'Demo Futures Venue account',
            (new ExchangeLabelService())->accountDescriptor($account)
        );
    }

    public function test_exchange_label_falls_back_to_generic_copy_without_exchange_metadata(): void
    {
        $this->assertSame('exchange', (new ExchangeLabelService())->exchangeLabel(null));
        $this->assertSame('exchange account', (new ExchangeLabelService())->accountDescriptor(null));
    }
}
