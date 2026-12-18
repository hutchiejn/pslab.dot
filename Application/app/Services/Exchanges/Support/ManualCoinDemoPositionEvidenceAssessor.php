<?php

namespace App\Services\Exchanges\Support;

/**
 * Classifies signed, read-only Futures position responses. Never an order permission.
 * Inspect the *full* returned row set, not only adapter->position()['data'],
 * since some legacy adapters choose the first row or synthesize a zero row.
 */
final class ManualCoinDemoPositionEvidenceAssessor
{
    public const SUBMISSION_ENABLED = false;

    /** @return array<string, mixed> */
    public function inspect(string $venue, string $symbol, array $response): array
    {
        $venue = strtolower(trim($venue));
        $symbol = strtoupper(trim($symbol));
        $report = [
            'position_response_succeeded' => ($response['ok'] ?? false) === true,
            'unique_instrument_row_verified' => false,
            'position_mode' => 'UNKNOWN',
            'position_mode_verified' => false,
            'margin_mode' => 'UNKNOWN',
            'margin_mode_verified' => false,
            'leverage_reported' => false,
            'leverage_verified' => false,
            'exposure' => 'UNKNOWN',
            'exchange_position_verified' => false,
            'account_permissions_verified' => false,
            'account_level_position_mode_verified' => false,
            'trade_authorized' => self::SUBMISSION_ENABLED,
            'orders_submitted' => 0,
            'evidence_failures' => [],
        ];
        if (!$report['position_response_succeeded'] || !preg_match('/^[A-Z0-9]{2,20}USDT$/D', $symbol)) {
            $report['evidence_failures'][] = 'Signed position response or canonical symbol was invalid.';
            return $report;
        }

        $raw = $response['raw']['data'] ?? null;
        $rows = match ($venue) {
            'binance' => is_array($raw) && array_is_list($raw) ? $raw : null,
            'bybit' => $raw['result']['list'] ?? null,
            'bitget', 'okx' => $raw['data'] ?? null,
            'kucoin' => is_array($raw) && is_array($raw['data'] ?? null) ? [$raw['data']] : null,
            default => null,
        };
        if (!is_array($rows) || !array_is_list($rows) || count($rows) > 200) {
            $report['evidence_failures'][] = 'Full exchange position row set was unavailable.';
            return $report;
        }
        if ($venue === 'bybit' && (!is_array($raw['result'] ?? null)
            || !array_key_exists('nextPageCursor', $raw['result'])
            || trim((string) $raw['result']['nextPageCursor']) !== '')) {
            $report['evidence_failures'][] = 'Position response pagination completeness was not established.';
            return $report;
        }

        $matches = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                $report['evidence_failures'][] = 'Malformed position row prevents complete assessment.';
                return $report;
            }
            $id = strtoupper(trim((string) ($row[$venue === 'okx' ? 'instId' : 'symbol'] ?? '')));
            $expected = match ($venue) {
                'okx' => substr($symbol, 0, -4) . '-USDT-SWAP',
                'kucoin' => substr($symbol, 0, -4) . 'USDTM',
                default => $symbol,
            };
            $validIdentity = $id === $expected || ($venue === 'kucoin' && $symbol === 'BTCUSDT' && $id === 'XBTUSDTM');
            if ($validIdentity) {
                $matches[] = $row;
            } elseif ($venue !== 'bitget' || $id === '') {
                $report['evidence_failures'][] = 'Exchange position row identity does not match the requested instrument.';
                return $report;
            }
        }
        if (count($matches) !== 1) {
            $report['evidence_failures'][] = 'Exactly one authoritative matching symbol position row is required; absent, duplicate or hedge rows are not flat proof.';
            return $report;
        }
        $row = $matches[0];
        $report['unique_instrument_row_verified'] = true;

        $positionMode = match ($venue) {
            'binance' => match (strtoupper((string) ($row['positionSide'] ?? ''))) {
                'BOTH' => 'ONE_WAY', 'LONG', 'SHORT' => 'HEDGE', default => 'UNKNOWN',
            },
            'bybit' => match ((string) ($row['positionIdx'] ?? '')) {
                '0' => 'ONE_WAY', '1', '2' => 'HEDGE', default => 'UNKNOWN',
            },
            'okx' => match (strtolower((string) ($row['posSide'] ?? ''))) {
                'net' => 'ONE_WAY', 'long', 'short' => 'HEDGE', default => 'UNKNOWN',
            },
            'kucoin' => match (strtoupper((string) ($row['positionSide'] ?? ''))) {
                'BOTH' => 'ONE_WAY', 'LONG', 'SHORT' => 'HEDGE', default => 'UNKNOWN',
            },
            // Bitget holdSide says position *direction*, not account position mode.
            'bitget' => 'UNKNOWN',
            default => 'UNKNOWN',
        };
        $report['position_mode'] = $positionMode;
        $report['position_mode_verified'] = $positionMode === 'ONE_WAY';
        if ($positionMode !== 'ONE_WAY') {
            $report['evidence_failures'][] = $positionMode === 'HEDGE'
                ? 'Hedge-mode position row is not supported for Manual Multi-Coin execution.'
                : 'One-way position mode is not established by this position response.';
        }

        $marginRaw = match ($venue) {
            'binance' => $row['marginType'] ?? null,
            'bitget' => $row['marginMode'] ?? null,
            'okx' => $row['mgnMode'] ?? null,
            'kucoin' => $row['marginMode'] ?? null,
            // Bybit unified margin uses account-level configuration; tradeMode
            // is not authoritative for every account category.
            default => null,
        };
        $margin = match (strtolower(trim((string) $marginRaw))) {
            'isolated' => 'ISOLATED', 'cross', 'crossed' => 'CROSS', default => 'UNKNOWN',
        };
        $report['margin_mode'] = $margin;
        $report['margin_mode_verified'] = $margin !== 'UNKNOWN';
        if ($margin === 'UNKNOWN') {
            $report['evidence_failures'][] = 'Margin mode is not independently established by this position row.';
        }

        $leverage = match ($venue) {
            'okx' => $row['lever'] ?? null,
            default => $row['leverage'] ?? null,
        };
        $report['leverage_reported'] = $this->positiveDecimal($leverage);
        // A position's leverage is observed only; account-wide leverage,
        // order capability and permission remain unverified.
        $report['leverage_verified'] = false;
        if (!$report['leverage_reported']) {
            $report['evidence_failures'][] = 'No valid positive position leverage reported.';
        }

        $rawAmount = match ($venue) {
            'binance' => $row['positionAmt'] ?? null,
            'bybit' => $row['size'] ?? null,
            'bitget' => $row['total'] ?? null,
            'okx' => $row['pos'] ?? null,
            'kucoin' => $row['currentQty'] ?? null,
            default => null,
        };
        $sign = $this->decimalSign($rawAmount);
        if ($sign === null) {
            $report['evidence_failures'][] = 'Exchange position quantity is absent, malformed or out of supported precision.';
        } else {
            $direction = match ($venue) {
                'bybit' => strtolower(trim((string) ($row['side'] ?? ''))),
                'bitget' => strtolower(trim((string) ($row['holdSide'] ?? ''))),
                default => '',
            };
            if ($venue === 'bybit' || $venue === 'bitget') {
                if ($sign < 0 || ($sign > 0 && !in_array($direction, $venue === 'bybit' ? ['buy', 'sell'] : ['long', 'short'], true))) {
                    $sign = null;
                } elseif ($sign > 0 && in_array($direction, ['sell', 'short'], true)) {
                    $sign = -1;
                }
            } elseif ($venue === 'okx' && $positionMode === 'HEDGE') {
                $sign = null;
            }
            if ($sign === null) {
                $report['evidence_failures'][] = 'Position direction cannot be verified from the exchange row.';
            } else {
                $report['exposure'] = match ($sign) { 1 => 'LONG', -1 => 'SHORT', 0 => 'FLAT' };
                $report['exchange_position_verified'] = $positionMode === 'ONE_WAY';
            }
        }

        // No position response establishes API trade permission, the account-wide
        // mode, or independent freshness. A successful read is never a submit gate.
        return $report;
    }

    private function positiveDecimal(mixed $number): bool
    {
        $sign = $this->decimalSign($number);
        return $sign === 1;
    }

    private function decimalSign(mixed $number): ?int
    {
        if (!is_string($number) && !is_int($number) && !is_float($number)) {
            return null;
        }
        $value = trim((string) $number);
        if (!preg_match('/^-?(?:0|[1-9][0-9]{0,17})(?:\.[0-9]{1,12})?$/D', $value)) {
            return null;
        }
        $nonZero = preg_replace('/[.0-]/', '', $value) !== '';
        return !$nonZero ? 0 : (str_starts_with($value, '-') ? -1 : 1);
    }
}
