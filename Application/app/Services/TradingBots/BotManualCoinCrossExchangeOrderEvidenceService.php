<?php

namespace App\Services\TradingBots;

/**
 * Pass 2 read-only native order identity assessor for the five Futures venues.
 * Query results are observations, not authenticated trade/funding fills.
 * A successful lookup is NEVER authority to submit, retry, book P&L or release reversal.
 * Deliberately refuses to infer order identity from the request or from normalized floats.
 */
final class BotManualCoinCrossExchangeOrderEvidenceService
{
    private const DRIVERS = [
        'binance_futures' => 'binance', 'bybit_futures' => 'bybit',
        'bitget_futures' => 'bitget', 'okx_futures' => 'okx',
        'kucoin_futures' => 'kucoin',
    ];

    /**
     * @param array<string,mixed> $response A previously obtained signed GET response, never caller-created proof.
     * @return array<string,mixed> Sanitized facts only; no raw payload/credential exposure.
     */
    public function inspect(
        string $driver,
        string $symbol,
        string $clientOrderId,
        string $side,
        bool $reduceOnly,
        array $response
    ): array {
        $venue = self::DRIVERS[$driver] ?? null;
        $errors = [];
        if ($venue === null) { $errors[] = 'Unsupported Futures driver.'; }
        if (!preg_match('/^[A-Z0-9]{2,20}USDT$/D', $symbol)) { $errors[] = 'Invalid canonical symbol.'; }
        if (!preg_match('/^[a-zA-Z0-9_-]{1,32}$/D', $clientOrderId)) { $errors[] = 'Invalid deterministic order ID.'; }
        if (!in_array($side, ['buy', 'sell'], true)) { $errors[] = 'Invalid order side.'; }
        if (($response['ok'] ?? null) !== true || !is_array($response['data'] ?? null)) {
            $errors[] = 'Signed order lookup failed or returned no order.';
        }
        $raw = is_array($response['data'] ?? null) ? $response['data'] : [];
        $fields = match ($venue) {
            'binance' => [
                'symbol' => $raw['symbol'] ?? null, 'client' => $raw['clientOrderId'] ?? null,
                'order' => $raw['orderId'] ?? null, 'status' => $raw['status'] ?? null,
                'side' => $raw['side'] ?? null, 'type' => $raw['type'] ?? null,
                'position' => $raw['positionSide'] ?? null, 'reduce' => $raw['reduceOnly'] ?? null,
            ],
            'bybit' => [
                'symbol' => $raw['symbol'] ?? null, 'client' => $raw['orderLinkId'] ?? null,
                'order' => $raw['orderId'] ?? null, 'status' => $raw['orderStatus'] ?? null,
                'side' => $raw['side'] ?? null, 'type' => $raw['orderType'] ?? null,
                'position' => $raw['positionIdx'] ?? null, 'reduce' => $raw['reduceOnly'] ?? null,
            ],
            'bitget' => [
                'symbol' => $raw['symbol'] ?? null, 'client' => $raw['clientOid'] ?? null,
                'order' => $raw['orderId'] ?? null, 'status' => $raw['state'] ?? null,
                'side' => $raw['side'] ?? null, 'type' => $raw['orderType'] ?? null,
                'position' => $raw['posMode'] ?? null, 'reduce' => $raw['reduceOnly'] ?? null,
            ],
            'okx' => [
                'symbol' => $raw['instId'] ?? null, 'client' => $raw['clOrdId'] ?? null,
                'order' => $raw['ordId'] ?? null, 'status' => $raw['state'] ?? null,
                'side' => $raw['side'] ?? null, 'type' => $raw['ordType'] ?? null,
                'position' => $raw['posSide'] ?? null, 'reduce' => $raw['reduceOnly'] ?? null,
            ],
            'kucoin' => [
                'symbol' => $raw['symbol'] ?? null, 'client' => $raw['clientOid'] ?? null,
                'order' => $raw['id'] ?? null, 'status' => $raw['status'] ?? null,
                'side' => $raw['side'] ?? null, 'type' => $raw['type'] ?? null,
                'position' => $raw['positionMode'] ?? null, 'reduce' => $raw['reduceOnly'] ?? null,
            ],
            default => [],
        };

        $symbolExpected = $venue === 'okx'
            ? substr($symbol, 0, -4) . '-USDT-SWAP'
            : $symbol;
        // KuCoin's XBTUSDTM requires an independently bound market-contract snapshot.
        // Never infer its symbol from BTCUSDT or the queried request.
        if ($venue === 'kucoin') {
            $errors[] = 'KuCoin native contract identity needs independent immutable symbol mapping.';
        }
        if (!isset($fields['symbol']) || (string) $fields['symbol'] !== $symbolExpected) {
            $errors[] = 'Exchange-native order symbol/instrument mismatch.';
        }
        if (!isset($fields['client']) || !is_string($fields['client'])
            || !hash_equals($clientOrderId, $fields['client'])) {
            $errors[] = 'Exchange-native client order ID mismatch.';
        }
        if (!isset($fields['order']) || !is_scalar($fields['order'])
            || !preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', (string) $fields['order'])) {
            $errors[] = 'Exchange-native order ID is absent or invalid.';
        }
        if (($fields['side'] ?? null) === null || strtolower((string) $fields['side']) !== $side) {
            $errors[] = 'Exchange-native order side does not match.';
        }
        if (($fields['type'] ?? null) === null || strtolower((string) $fields['type']) !== 'market') {
            $errors[] = 'Exchange-native market order type not proven.';
        }
        $oneWay = match ($venue) {
            'binance' => ($fields['position'] ?? null) === 'BOTH',
            'bybit' => ($fields['position'] ?? null) === 0 || ($fields['position'] ?? null) === '0',
            'bitget' => ($fields['position'] ?? null) === 'one_way_mode',
            'okx' => ($fields['position'] ?? null) === 'net',
            // There is no dependable order-only proof of account-wide KuCoin mode.
            default => false,
        };
        if (!$oneWay) { $errors[] = 'Native order data cannot prove supported one-way position mode.'; }
        $reduce = $fields['reduce'] ?? null;
        if (!in_array($reduce, [true, false, 'true', 'false'], true)
            || filter_var($reduce, FILTER_VALIDATE_BOOLEAN) !== $reduceOnly) {
            $errors[] = 'Explicit matching reduce-only evidence is missing.';
        }
        $nativeStatus = strtolower(trim((string) ($fields['status'] ?? '')));
        $filledStatuses = match ($venue) {
            'binance' => ['filled'], 'bybit' => ['filled'],
            'bitget' => ['filled'], 'okx' => ['filled'], 'kucoin' => ['done', 'filled'],
            default => [],
        };
        $terminal = ($response['ok'] ?? null) === true && in_array($nativeStatus, $filledStatuses, true);
        if (!$terminal) { $errors[] = 'Order is not conclusively filled or status is unknown.'; }

        return [
            'venue' => $venue,
            'native_order_id_present' => isset($fields['order']) && $fields['order'] !== '',
            'native_order_id_fingerprint' => isset($fields['order']) && is_scalar($fields['order'])
                && preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', (string) $fields['order'])
                    ? hash('sha256', (string) $fields['order']) : null,
            'native_terminal_status_observed' => $terminal,
            'native_order_identity_consistent' => $errors === [],
            'blockers' => array_values(array_unique($errors)),
            'reconciliation_required' => true,
            'fee_and_funding_verified' => false,
            'position_reconciled' => false,
            'position_accounted' => false,
            'reversal_open_released' => false,
            'copy_or_sltp_authorized' => false,
            'order_submission_enabled' => false,
            'notice' => 'Native order metadata is insufficient for authenticated fill accounting or dispatch. Independent executions, fills, fees, funding, and position evidence remain mandatory.',
        ];
    }
}
