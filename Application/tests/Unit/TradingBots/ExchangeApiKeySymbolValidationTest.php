<?php

namespace Tests\Unit\TradingBots;

use App\Models\ExchangeApiKey;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ExchangeApiKeySymbolValidationTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_explicit_allowlist_allows_contained_symbol(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $account = $this->createExchangeApiKey(
            $this->createSubscribedUser(),
            $exchange,
            ['allowed_symbols' => 'BTCUSDT,ETHUSDT']
        );

        $this->assertTrue($account->allowsSymbol('ETHUSDT'));
        $this->assertTrue($account->allowsSymbol('ethusdt'));
    }

    public function test_explicit_allowlist_rejects_unlisted_symbol(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'ETHUSDT');
        $account = $this->createExchangeApiKey(
            $this->createSubscribedUser(),
            $exchange,
            ['allowed_symbols' => 'ETHUSDT']
        );

        $this->assertFalse($account->allowsSymbol('BNBUSDT'));
    }

    public function test_empty_allowlist_allows_platform_enabled_symbol_only(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'BNBUSDT', false);
        $account = $this->createExchangeApiKey($this->createSubscribedUser(), $exchange);

        $this->assertNull($account->allowed_symbols);
        $this->assertTrue($account->allowsSymbol('BTCUSDT'));
        $this->assertFalse($account->allowsSymbol('BNBUSDT'));
    }

    public function test_empty_allowlist_rejects_blank_symbol(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $account = $this->createExchangeApiKey($this->createSubscribedUser(), $exchange);

        $this->assertFalse($account->allowsSymbol(''));
        $this->assertFalse($account->allowsSymbol('   '));
    }

    public function test_allowlist_rejects_symbol_when_nothing_platform_enabled(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT', false);
        $account = $this->createExchangeApiKey($this->createSubscribedUser(), $exchange);

        $this->assertFalse($account->allowsSymbol('BTCUSDT'));
    }
}
