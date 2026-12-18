<?php

namespace Tests\Unit\TradingBots;

use App\Services\Exchanges\Support\NormalizedExchangeData;
use PHPUnit\Framework\TestCase;

class NormalizedExchangeDataTest extends TestCase
{
    public function test_unknown_quantity_is_not_flat(): void
    {
        foreach ([[], ['data' => null], ['data' => []], ['data' => ['positionAmt' => 'unknown']],
            ['data' => ['positionAmt' => INF]]] as $response) {
            $this->assertNull(NormalizedExchangeData::positionFromResponse($response)['quantity']);
        }
        $this->assertNull(NormalizedExchangeData::position(INF)['quantity']);
    }

    public function test_explicit_zero_and_signed_quantities_are_preserved(): void
    {
        foreach ([0, 0.04, -0.04] as $quantity) {
            $this->assertSame((float) $quantity, NormalizedExchangeData::positionFromResponse([
                'data' => ['positionAmt' => (string) $quantity],
            ])['quantity']);
        }
        $this->assertSame(0.0, NormalizedExchangeData::positionFromResponse([
            'data' => ['baseAmount' => '0'],
        ])['quantity']);
    }
}
