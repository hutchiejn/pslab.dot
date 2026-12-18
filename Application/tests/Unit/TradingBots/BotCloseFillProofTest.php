<?php

namespace Tests\Unit\TradingBots;

use App\Models\BotOrderExecution;
use App\Services\TradingBots\BotCloseFillProof;
use PHPUnit\Framework\TestCase;

class BotCloseFillProofTest extends TestCase
{
    private function execution(): BotOrderExecution
    {
        return new BotOrderExecution([
            'requested_quantity' => '0.030000000000',
            'client_order_id' => 'pslcl91b8ac3a540d1d2b7056caee23b',
            'exchange_order_id' => '1496681706642931713',
        ]);
    }

    private function response(): array
    {
        return ['ok' => true, 'status' => 'success', 'data' => [
            'order_status' => 'FILLED', 'executed_qty' => 0.03,
            'client_order_id' => 'pslcl91b8ac3a540d1d2b7056caee23b',
            'exchange_order_id' => '1496681706642931713',
            'price_exit' => 2440.99, 'net_pnl' => -0.31687436,
        ]];
    }

    public function test_it_accepts_the_verified_bitget_close_and_signed_net_pnl(): void
    {
        $proof = BotCloseFillProof::verify($this->execution(), $this->response());
        self::assertSame(-0.31687436, $proof['net_pnl']);
        self::assertSame(2440.99, $proof['price_exit']);
    }

    public function test_it_rejects_wrong_client_or_exchange_id(): void
    {
        foreach (['client_order_id', 'exchange_order_id'] as $field) {
            $response = $this->response();
            $response['data'][$field] = 'some-other-close';
            self::assertNull(BotCloseFillProof::verify($this->execution(), $response));
        }
    }

    public function test_it_rejects_partial_fill_and_fabricated_or_missing_accounting(): void
    {
        foreach ([
            ['executed_qty', 0.02], ['order_status', 'PARTIALLY_FILLED'],
            ['price_exit', null], ['net_pnl', null], ['net_pnl', 'NaN'],
        ] as [$field, $value]) {
            $response = $this->response();
            $response['data'][$field] = $value;
            self::assertNull(BotCloseFillProof::verify($this->execution(), $response));
        }
    }
}
