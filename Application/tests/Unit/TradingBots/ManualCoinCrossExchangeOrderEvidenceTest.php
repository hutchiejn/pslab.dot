<?php

namespace Tests\Unit\TradingBots;

use App\Services\TradingBots\BotManualCoinCrossExchangeOrderEvidenceService;
use PHPUnit\Framework\TestCase;

final class ManualCoinCrossExchangeOrderEvidenceTest extends TestCase
{
    private function probe(string $driver, array $response, string $side = 'buy', bool $reduce = false): array
    {
        return (new BotManualCoinCrossExchangeOrderEvidenceService())->inspect(
            $driver, 'BTCUSDT', 'mc-123', $side, $reduce, $response
        );
    }

    private function response(string $venue): array
    {
        $data = match ($venue) {
            'binance' => [
                'symbol' => 'BTCUSDT', 'clientOrderId' => 'mc-123', 'orderId' => 912,
                'status' => 'FILLED', 'side' => 'BUY', 'type' => 'MARKET',
                'positionSide' => 'BOTH', 'reduceOnly' => false,
            ],
            'bybit' => [
                'symbol' => 'BTCUSDT', 'orderLinkId' => 'mc-123', 'orderId' => 'ab-9',
                'orderStatus' => 'Filled', 'side' => 'Buy', 'orderType' => 'Market',
                'positionIdx' => 0, 'reduceOnly' => false,
            ],
            'bitget' => [
                'symbol' => 'BTCUSDT', 'clientOid' => 'mc-123', 'orderId' => 'ab-10',
                'state' => 'filled', 'side' => 'buy', 'orderType' => 'market',
                'posMode' => 'one_way_mode', 'reduceOnly' => false,
            ],
            'okx' => [
                'instId' => 'BTC-USDT-SWAP', 'clOrdId' => 'mc-123', 'ordId' => 'abc123',
                'state' => 'filled', 'side' => 'buy', 'ordType' => 'market',
                'posSide' => 'net', 'reduceOnly' => false,
            ],
            'kucoin' => [
                'symbol' => 'XBTUSDTM', 'clientOid' => 'mc-123', 'id' => 'abc124',
                'status' => 'done', 'side' => 'buy', 'type' => 'market',
                'reduceOnly' => false,
            ],
        };
        return ['ok' => true, 'data' => $data];
    }

    public function test_native_identifiers_for_four_venues_can_be_consistent_without_authorizing_any_action(): void
    {
        foreach (['binance', 'bybit', 'bitget', 'okx'] as $venue) {
            $result = $this->probe($venue . '_futures', $this->response($venue));
            self::assertTrue($result['native_order_identity_consistent'], $venue . ': ' . implode('; ', $result['blockers']));
            self::assertFalse($result['position_accounted']);
            self::assertFalse($result['order_submission_enabled']);
            self::assertTrue($result['reconciliation_required']);
            self::assertFalse($result['copy_or_sltp_authorized']);
        }
    }

    public function test_kucoin_requires_separate_immutable_contract_binding(): void
    {
        $result = $this->probe('kucoin_futures', $this->response('kucoin'));
        self::assertFalse($result['native_order_identity_consistent']);
        self::assertFalse($result['reversal_open_released']);
    }

    public function test_unsupported_driver_does_not_trust_responses(): void
    {
        $result = $this->probe('binance_spot', $this->response('binance'));
        self::assertFalse($result['native_order_identity_consistent']);
    }

    public function test_failed_lookup_never_establishes_absence_or_retry_permission(): void
    {
        $result = $this->probe('binance_futures', ['ok' => false, 'data' => []]);
        self::assertFalse($result['native_order_identity_consistent']);
        self::assertTrue($result['reconciliation_required']);
        self::assertFalse($result['order_submission_enabled']);
    }

    public function test_mismatched_client_id_refused(): void
    {
        $response = $this->response('binance');
        $response['data']['clientOrderId'] = 'mc-other';
        self::assertFalse($this->probe('binance_futures', $response)['native_order_identity_consistent']);
    }

    public function test_missing_order_id_refused(): void
    {
        $response = $this->response('binance');
        unset($response['data']['orderId']);
        self::assertFalse($this->probe('binance_futures', $response)['native_order_identity_consistent']);
    }

    public function test_hedge_mode_refused(): void
    {
        $response = $this->response('bybit');
        $response['data']['positionIdx'] = 1;
        self::assertFalse($this->probe('bybit_futures', $response)['native_order_identity_consistent']);
    }

    public function test_missing_mode_refused_even_for_filled_order(): void
    {
        $response = $this->response('bitget');
        unset($response['data']['posMode']);
        self::assertFalse($this->probe('bitget_futures', $response)['native_order_identity_consistent']);
    }

    public function test_wrong_reduce_only_refused(): void
    {
        self::assertFalse($this->probe('binance_futures', $this->response('binance'), 'buy', true)['native_order_identity_consistent']);
    }

    public function test_missing_reduce_only_refused(): void
    {
        $response = $this->response('okx');
        unset($response['data']['reduceOnly']);
        self::assertFalse($this->probe('okx_futures', $response)['native_order_identity_consistent']);
    }

    public function test_partial_fills_do_not_complete(): void
    {
        $response = $this->response('bybit');
        $response['data']['orderStatus'] = 'PartiallyFilled';
        self::assertFalse($this->probe('bybit_futures', $response)['native_order_identity_consistent']);
    }

    public function test_wrong_native_instrument_refused(): void
    {
        $response = $this->response('okx');
        $response['data']['instId'] = 'ETH-USDT-SWAP';
        self::assertFalse($this->probe('okx_futures', $response)['native_order_identity_consistent']);
    }

    public function test_wrong_side_refused(): void
    {
        $response = $this->response('binance');
        self::assertFalse($this->probe('binance_futures', $response, 'sell')['native_order_identity_consistent']);
    }

    public function test_non_market_refused(): void
    {
        $response = $this->response('binance');
        $response['data']['type'] = 'LIMIT';
        self::assertFalse($this->probe('binance_futures', $response)['native_order_identity_consistent']);
    }

    public function test_normalized_fill_claim_is_never_authoritative(): void
    {
        $response = $this->response('binance');
        $response['data']['normalized_order'] = [
            'filled_quantity' => 12.0, 'average_fill_price' => 999999.0,
            'status' => 'FILLED', 'client_order_id' => 'mc-123',
        ];
        $result = $this->probe('binance_futures', $response);
        self::assertTrue($result['native_order_identity_consistent']);
        self::assertFalse($result['position_accounted']);
        self::assertFalse($result['fee_and_funding_verified']);
    }
}
