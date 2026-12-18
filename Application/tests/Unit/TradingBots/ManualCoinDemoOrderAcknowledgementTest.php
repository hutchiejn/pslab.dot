<?php

namespace Tests\Unit\TradingBots;

use App\Services\Exchanges\Support\ManualCoinDemoOrderAcknowledgement;
use PHPUnit\Framework\TestCase;

final class ManualCoinDemoOrderAcknowledgementTest extends TestCase
{
    private const ID = 'mc_A12-1';

    public function test_all_five_valid_native_acceptances_are_unreconciled_and_non_retryable(): void
    {
        $payloads = [
            'binance_futures' => ['orderId' => 111, 'clientOrderId' => self::ID, 'status' => 'FILLED'],
            'bybit_futures' => ['retCode' => 0, 'result' => ['orderId' => '221', 'orderLinkId' => self::ID]],
            'bitget_futures' => ['code' => '00000', 'data' => ['orderId' => '331', 'clientOid' => self::ID]],
            'okx_futures' => ['code' => '0', 'data' => [['ordId' => '441', 'clOrdId' => self::ID, 'sCode' => '0']]],
            'kucoin_futures' => ['code' => '200000', 'data' => ['orderId' => '551', 'clientOid' => self::ID]],
        ];
        foreach ($payloads as $driver => $payload) {
            $report = $this->assess($driver, $payload);
            self::assertSame('acknowledged_but_unreconciled', $report['outcome'], $driver);
            self::assertTrue($report['acknowledged'], $driver);
            self::assertTrue($report['order_identity_consistent'], $driver);
            self::assertFalse($report['retry_allowed']);
            self::assertFalse($report['position_accounted']);
            self::assertCount(5, $report, 'No order ID, raw payload or secrets should be returned.');
        }
    }

    public function test_kucoin_response_without_echoed_client_id_is_ambiguous(): void
    {
        $report = $this->assess('kucoin_futures', ['code' => '200000', 'data' => ['orderId' => '551']]);
        self::assertFalse($report['acknowledged']);
        self::assertFalse($report['retry_allowed']);
    }

    public function test_wrong_client_id_even_with_exchange_order_id_is_rejected(): void
    {
        self::assertFalse($this->assess('binance_futures', ['orderId' => 1, 'clientOrderId' => 'other'])['acknowledged']);
    }

    public function test_empty_order_id_is_not_authoritative(): void
    {
        self::assertFalse($this->assess('binance_futures', ['orderId' => '', 'clientOrderId' => self::ID])['acknowledged']);
    }

    public function test_bybit_rejected_response_must_not_count_as_acceptance(): void
    {
        self::assertFalse($this->assess('bybit_futures', ['retCode' => 10001, 'result' => ['orderId' => '1', 'orderLinkId' => self::ID]])['acknowledged']);
    }

    public function test_bitget_error_code_fails_closed(): void
    {
        self::assertFalse($this->assess('bitget_futures', ['code' => '41000', 'data' => ['orderId' => '1', 'clientOid' => self::ID]])['acknowledged']);
    }

    public function test_okx_individual_order_error_fails_closed(): void
    {
        self::assertFalse($this->assess('okx_futures', ['code' => '0', 'data' => [['ordId' => '1', 'clOrdId' => self::ID, 'sCode' => '51000']]])['acknowledged']);
    }

    public function test_okx_multiple_order_rows_fails_closed(): void
    {
        self::assertFalse($this->assess('okx_futures', ['code' => '0', 'data' => [['ordId' => '1', 'clOrdId' => self::ID, 'sCode' => '0'], ['ordId' => '2']]])['acknowledged']);
    }

    public function test_http_error_is_uncertain_not_permission_to_retry(): void
    {
        $r = $this->assess('binance_futures', ['orderId' => 1, 'clientOrderId' => self::ID], 503);
        self::assertSame('delivery_uncertain', $r['outcome']);
        self::assertFalse($r['retry_allowed']);
    }

    public function test_malformed_json_is_uncertain(): void
    {
        $r = (new ManualCoinDemoOrderAcknowledgement())->assess('binance_futures', self::ID, 200, '{invalid');
        self::assertFalse($r['acknowledged']);
    }

    public function test_oversize_body_is_uncertain(): void
    {
        $r = (new ManualCoinDemoOrderAcknowledgement())->assess('binance_futures', self::ID, 200, str_repeat('a', 16385));
        self::assertFalse($r['acknowledged']);
    }

    public function test_unknown_exchange_fails_closed(): void
    {
        self::assertFalse($this->assess('other', ['orderId' => 1, 'clientOrderId' => self::ID])['acknowledged']);
    }

    public function test_http_redirect_is_not_accepted(): void
    {
        self::assertFalse($this->assess('binance_futures', ['orderId' => 1, 'clientOrderId' => self::ID], 302)['acknowledged']);
    }

    private function assess(string $driver, array $payload, int $status = 200): array
    {
        return (new ManualCoinDemoOrderAcknowledgement())->assess($driver, self::ID, $status, json_encode($payload, JSON_THROW_ON_ERROR));
    }
}
