<?php

namespace Tests\Unit\TradingBots;

use App\Services\TradingBots\ManualCoinPhase3ExactPricePolicy;
use DomainException;
use PHPUnit\Framework\TestCase;

final class ManualCoinPhase3PricePolicyTest extends TestCase
{
    private ManualCoinPhase3ExactPricePolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new ManualCoinPhase3ExactPricePolicy();
    }

    public function test_long_protection_is_exact_reduce_only_and_offline(): void
    {
        $result = $this->policy->compile('long', '50000', '0.003', '48000', '55000', '51000');
        self::assertSame('0.00300000', $result['base_quantity']);
        self::assertSame('48000.00000000', $result['stop_loss_price_usdt']);
        self::assertSame('55000.00000000', $result['take_profit_price_usdt']);
        self::assertSame('sell', $result['exit_side']);
        self::assertTrue($result['reduce_only']);
        self::assertFalse($result['exchange_orders_enabled']);
    }

    public function test_short_protection_inverts_trigger_directions(): void
    {
        $result = $this->policy->compile('short', '50000', '1', '52000', '45000', '49000');
        self::assertSame('buy', $result['exit_side']);
        self::assertSame('52000.00000000', $result['stop_loss_price_usdt']);
    }

    public function test_single_stop_only_is_allowed(): void
    {
        self::assertNull($this->policy->compile('long', '10', '2', '9', null, '10')['take_profit_price_usdt']);
    }

    public function test_single_take_profit_only_is_allowed(): void
    {
        self::assertNull($this->policy->compile('short', '10', '2', null, '8', '9')['stop_loss_price_usdt']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidProtection')]
    public function test_invalid_price_geometry_and_precision_fails_closed(array $arguments): void
    {
        $this->expectException(DomainException::class);
        $this->policy->compile(...$arguments);
    }

    public static function invalidProtection(): iterable
    {
        yield 'long stop above entry' => [['long','10','1','11','12','11.5']];
        yield 'long take below entry' => [['long','10','1','9','8','9.5']];
        yield 'short stop below entry' => [['short','10','1','9','8','9.5']];
        yield 'short take above entry' => [['short','10','1','11','12','10.5']];
        yield 'stop triggered' => [['long','10','1','9','12','9']];
        yield 'profit triggered' => [['short','10','1','12','9','9']];
        yield 'fractional over eight' => [['long','10','1','9.000000001',null,'10']];
        yield 'scientific notation' => [['long','10','1e-3','9',null,'10']];
        yield 'floating point rejected' => [['long','10',1.0,'9',null,'10']];
        yield 'zero size rejected' => [['long','10','0','9',null,'10']];
        yield 'zero entry rejected' => [['long','0','1','9',null,'10']];
        yield 'negative price' => [['long','10','1','-9',null,'10']];
        yield 'no thresholds' => [['long','10','1',null,null,'10']];
        yield 'bad direction' => [['spot','10','1','9',null,'10']];
        yield 'missing reference' => [['long','10','1','9',null,null]];
    }
}
