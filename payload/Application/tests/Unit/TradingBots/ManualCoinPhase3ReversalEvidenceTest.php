<?php

namespace Tests\Unit\TradingBots;

use App\Services\TradingBots\ManualCoinPhase3ExactPricePolicy;
use App\Services\TradingBots\ManualCoinPhase3ReversalEvidenceGate;
use LogicException;
use PHPUnit\Framework\TestCase;

final class ManualCoinPhase3ReversalEvidenceTest extends TestCase
{
    private ManualCoinPhase3ReversalEvidenceGate $gate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gate = new ManualCoinPhase3ReversalEvidenceGate(new ManualCoinPhase3ExactPricePolicy());
    }

    private function sample(): array
    {
        $expected = ['driver'=>'binance_futures','account_id'=>'23','symbol'=>'BTCUSDT',
            'position_id'=>'12','client_order_id'=>'mc-a-c-123','side'=>'sell',
            'reduce_only'=>true,'quantity_base'=>'2.00000000'];
        $close = ['driver'=>'binance_futures','account_id'=>'23','symbol'=>'BTCUSDT',
            'position_id'=>'12','client_order_id'=>'mc-a-c-123','side'=>'sell',
            'reduce_only'=>true,'order_type'=>'market','status'=>'FILLED',
            'native_order_id'=>'native-123','filled_quantity_base'=>'2','observed_at_ms'=>100];
        $flat = ['driver'=>'binance_futures','account_id'=>'23','symbol'=>'BTCUSDT',
            'position_id'=>'12','position_quantity_base'=>'0','position_mode'=>'one_way',
            'margin_mode'=>'isolated','observed_at_ms'=>101];
        return [$expected, $close, $flat];
    }

    public function test_matching_claims_are_not_authenticated_and_cannot_release_open(): void
    {
        [$e,$c,$f] = $this->sample();
        $r = $this->gate->inspect($e,$c,$f);
        self::assertTrue($r['structure_consistent']);
        self::assertFalse($r['opening_leg_authorized']);
        self::assertTrue($r['requires_authenticated_close_trades_and_fees']);
        self::assertTrue($r['requires_independent_authenticated_flat_lookup']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('mutations')]
    public function test_mutated_evidence_never_releases_open(string $part, string $field, mixed $value): void
    {
        [$e,$c,$f] = $this->sample();
        if ($part === 'expected') $e[$field]=$value;
        if ($part === 'close') $c[$field]=$value;
        if ($part === 'flat') $f[$field]=$value;
        $r = $this->gate->inspect($e,$c,$f);
        self::assertFalse($r['structure_consistent']);
        self::assertFalse($r['opening_leg_authorized']);
        self::assertNotEmpty($r['blockers']);
    }

    public static function mutations(): iterable
    {
        yield 'different exchange' => ['close','driver','bybit_futures'];
        yield 'different account' => ['flat','account_id','24'];
        yield 'different symbol' => ['flat','symbol','ETHUSDT'];
        yield 'different client id' => ['close','client_order_id','other'];
        yield 'unknown native id' => ['close','native_order_id',null];
        yield 'partial fill' => ['close','status','PARTIALLY_FILLED'];
        yield 'underfilled close' => ['close','filled_quantity_base','1.99999999'];
        yield 'wrong close side' => ['close','side','buy'];
        yield 'reduce only missing' => ['close','reduce_only',false];
        yield 'not flat' => ['flat','position_quantity_base','0.00000001'];
        yield 'hedge mode' => ['flat','position_mode','hedge'];
        yield 'cross margin' => ['flat','margin_mode','cross'];
        yield 'stale flat' => ['flat','observed_at_ms',100];
        yield 'float quantity' => ['flat','position_quantity_base',0.0];
    }

    public function test_caller_claiming_authenticated_and_booked_still_cannot_release_open(): void
    {
        [$e,$c,$f] = $this->sample();
        $c['authenticated'] = true;
        $c['fills_booked'] = true;
        $f['authenticated'] = true;
        $f['exchange_flat_verified'] = true;
        $result = $this->gate->inspect($e,$c,$f);
        self::assertTrue($result['structure_consistent']);
        self::assertFalse($result['opening_leg_authorized']);
        self::assertTrue($result['operator_evidence_is_not_authentication']);
    }

    public function test_open_release_is_hard_blocked(): void
    {
        $this->expectException(LogicException::class);
        $this->gate->releaseOpeningLeg();
    }
}
