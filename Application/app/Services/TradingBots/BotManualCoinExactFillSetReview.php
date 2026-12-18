<?php

namespace App\Services\TradingBots;

use DomainException;

/**
 * Phase 2: exact-decimal, untrusted multi-trade accounting REVIEW.
 * A caller-supplied bundle (including a claimed FILLED status) is not authenticated
 * exchange trade/fee/funding evidence. No exchange adapter, DB or position writes.
 * Linear USDT BASE-quantity instruments only; contract conversion must precede review.
 */
final class BotManualCoinExactFillSetReview
{
    private const UNIT = 100000000;
    private const MAX_TRADES = 128;

    public function __construct(private BotManualCoinLinearAccountingMath $math) {}

    /**
     * @param array<string,mixed> $scope Server-owned immutable execution identity.
     * @param array<string,mixed> $bundle Explicitly UNTRUSTED operator/source-provided evidence.
     * @return array<string,mixed> Sanitized non-booking projection.
     */
    public function calculate(array $scope, array $bundle): array
    {
        foreach (['driver', 'symbol', 'client_order_id', 'side', 'action', 'direction'] as $key) {
            if (!is_string($scope[$key] ?? null) || ($scope[$key] ?? '') === '') {
                throw new DomainException('Missing required server-owned execution identity.');
            }
        }
        if (!in_array($scope['driver'], [
            'binance_futures', 'bybit_futures', 'bitget_futures', 'okx_futures', 'kucoin_futures',
        ], true)) {
            throw new DomainException('Unsupported Futures driver.');
        }
        $action = $scope['action'];
        $direction = $scope['direction'];
        if (!in_array($action, ['open_long', 'open_short', 'scale_in', 'close'], true)
            || !in_array($direction, ['long', 'short'], true)
            || ($action === 'open_long' && $direction !== 'long')
            || ($action === 'open_short' && $direction !== 'short')) {
            throw new DomainException('Unsupported accounting action: reversals require two independent legs.');
        }
        $expectedSide = match ($action) {
            'open_long' => 'buy', 'open_short' => 'sell',
            'scale_in' => $direction === 'long' ? 'buy' : 'sell',
            default => $direction === 'long' ? 'sell' : 'buy',
        };
        if ($scope['side'] !== $expectedSide || ($scope['reduce_only'] ?? null) !== ($action === 'close')) {
            throw new DomainException('Execution direction or reduce-only scope mismatch.');
        }
        foreach (['driver', 'symbol', 'client_order_id', 'side'] as $key) {
            if (!is_string($bundle[$key] ?? null) || !hash_equals($scope[$key], $bundle[$key])) {
                throw new DomainException('Fill evidence does not match the immutable execution scope.');
            }
        }
        if (($bundle['order_status'] ?? null) !== 'FILLED') {
            throw new DomainException('Partial, cancelled or unknown exchange order is not a full settlement.');
        }
        $exchangeOrderId = $bundle['exchange_order_id'] ?? null;
        if (!is_string($exchangeOrderId) || !preg_match('/^[A-Za-z0-9_-]{1,96}$/D', $exchangeOrderId)) {
            throw new DomainException('Unique exchange order identity required.');
        }
        if (($bundle['instrument_unit'] ?? null) !== 'BASE'
            || ($bundle['settlement_currency'] ?? null) !== 'USDT'
            || ($bundle['market_type'] ?? null) !== 'LINEAR_FUTURES') {
            throw new DomainException('Only proven BASE quantity / USDT-linear units are modeled.');
        }
        $trades = $bundle['trades'] ?? null;
        if (!is_array($trades) || !array_is_list($trades) || count($trades) < 1 || count($trades) > self::MAX_TRADES) {
            throw new DomainException('A bounded, complete ordered list of fills is required.');
        }
        $expectedQuantity = $this->decimal($bundle['order_filled_quantity_base'] ?? null);
        $oldQty = $this->decimal($bundle['prior_position_quantity_base'] ?? null, true);
        $oldEntry = $this->decimal($bundle['prior_entry_price_usdt'] ?? null, true);
        $entryFee = $this->decimal($bundle['allocated_entry_fee_usdt'] ?? null, true);
        $funding = $this->decimal($bundle['funding_usdt'] ?? null, true, true);
        $ids = [];
        $sumQty = 0;
        $sumNotional = 0;
        $sumFees = 0;
        $safeTrades = [];
        foreach ($trades as $trade) {
            if (!is_array($trade)) {
                throw new DomainException('Fill evidence must consist of trade records.');
            }
            $tradeId = $trade['trade_id'] ?? null;
            if (!is_string($tradeId) || !preg_match('/^[A-Za-z0-9_-]{1,96}$/D', $tradeId)
                || isset($ids[$tradeId])) {
                throw new DomainException('Missing, repeated or invalid native trade ID.');
            }
            $ids[$tradeId] = true;
            foreach (['exchange_order_id' => $exchangeOrderId, 'symbol' => $scope['symbol'], 'side' => $scope['side']] as $field => $expected) {
                if (!is_string($trade[$field] ?? null) || !hash_equals($expected, $trade[$field])) {
                    throw new DomainException('Trade identity, instrument or side does not match order.');
                }
            }
            if (($trade['fee_currency'] ?? null) !== 'USDT') {
                throw new DomainException('Missing or non-USDT fee evidence; conversion is not assumed.');
            }
            $quantity = $this->decimal($trade['quantity_base'] ?? null);
            $price = $this->decimal($trade['price_usdt'] ?? null);
            $fee = $this->decimal($trade['fee_usdt'] ?? null, true);
            $sumQty = $this->addPositive($sumQty, $quantity);
            $sumNotional = $this->addPositive($sumNotional, $this->multiplyScaled($quantity, $price));
            $sumFees = $this->addPositive($sumFees, $fee);
            $safeTrades[] = [$tradeId, $this->fmt($quantity), $this->fmt($price), $this->fmt($fee)];
        }
        if ($sumQty !== $expectedQuantity) {
            throw new DomainException('Trades do not exactly reconcile to the terminal filled order quantity.');
        }
        $averagePrice = $this->divideScaled($sumNotional, $sumQty);
        $quote = $this->math->project(
            $action, $direction, $this->fmt($oldQty), $this->fmt($oldEntry),
            $this->fmt($sumQty), $this->fmt($averagePrice),
            $action === 'close' ? $this->fmt($sumFees) : '0',
            $action === 'close' ? $this->fmt($entryFee) : '0',
            $action === 'close' ? $this->fmt($funding) : '0'
        );
        if ($action !== 'close' && ($entryFee !== 0 || $funding !== 0)) {
            throw new DomainException('OPEN/Scale-In cannot claim closing fee allocations or funding settlement.');
        }
        if ($action === 'close' && ($oldQty === 0 || $oldEntry === 0)) {
            throw new DomainException('CLOSE requires exact attributed position cost basis.');
        }
        $canonical = [
            $scope['driver'], $scope['symbol'], $scope['client_order_id'], $scope['side'],
            $action, $direction, $exchangeOrderId, $safeTrades, $this->fmt($sumQty),
            $this->fmt($averagePrice), $this->fmt($sumFees), $this->fmt($entryFee),
            $this->fmt($funding), $this->fmt($oldQty), $this->fmt($oldEntry),
        ];
        return [
            'identity_digest' => hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR)),
            'trade_count' => count($trades),
            'quantity_base' => $this->fmt($sumQty),
            'average_price_usdt' => $this->fmt($averagePrice),
            'trade_fees_usdt' => $this->fmt($sumFees),
            'allocated_entry_fee_usdt' => $this->fmt($entryFee),
            'funding_usdt' => $this->fmt($funding),
            'projected_position_quantity_base' => $quote['position_quantity_base'],
            'projected_entry_usdt' => $quote['average_entry_usdt'],
            'projected_gross_pnl_usdt' => $quote['gross_realized_pnl_usdt'],
            'projected_net_pnl_usdt' => $quote['net_realized_pnl_usdt'],
            'evidence_authenticated' => false,
            'position_recorded' => false,
            'pnl_booked' => false,
            'can_submit_or_retry' => false,
            'review_status' => 'UNVERIFIED_INPUT_REQUIRES_SIGNED_FILL_FEE_FUNDING_AND_POSITION_RECONCILIATION',
        ];
    }

    private function decimal(mixed $text, bool $allowZero = false, bool $signed = false): int
    {
        if (!is_string($text) || !preg_match($signed
            ? '/^-?(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,8})?$/D'
            : '/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,8})?$/D', $text)) {
            throw new DomainException('Invalid decimal input (8-place fixed-point strings only).');
        }
        $negative = str_starts_with($text, '-');
        $text = ltrim($text, '-');
        [$whole, $fraction] = array_pad(explode('.', $text, 2), 2, '');
        $result = (int) $whole * self::UNIT + (int) str_pad($fraction, 8, '0');
        if (!$allowZero && $result === 0) {
            throw new DomainException('Positive decimal required.');
        }
        return $negative ? -$result : $result;
    }

    private function addPositive(int $a, int $b): int
    {
        if ($a < 0 || $b < 0 || $a > PHP_INT_MAX - $b) {
            throw new DomainException('Fixed-point accounting overflow.');
        }
        return $a + $b;
    }

    private function multiplyScaled(int $a, int $b): int
    {
        $aw = intdiv($a, self::UNIT);
        $af = $a % self::UNIT;
        $bw = intdiv($b, self::UNIT);
        $bf = $b % self::UNIT;
        if ($aw > 0 && $bw > intdiv(PHP_INT_MAX, $aw)
            || ($aw * $bw) > intdiv(PHP_INT_MAX, self::UNIT)) {
            throw new DomainException('Notional overflow.');
        }
        $result = $aw * $bw * self::UNIT;
        return $this->addPositive($this->addPositive($this->addPositive($result, $aw * $bf), $bw * $af), intdiv($af * $bf, self::UNIT));
    }

    private function divideScaled(int $notional, int $quantity): int
    {
        if ($quantity <= 0) { throw new DomainException('Quantity must be positive.'); }
        $whole = intdiv($notional, $quantity);
        if ($whole > intdiv(PHP_INT_MAX, self::UNIT)) {
            throw new DomainException('VWAP overflow.');
        }
        $result = $whole * self::UNIT;
        $remainder = $notional % $quantity;
        for ($place = 10000000; $place >= 1; $place = intdiv($place, 10)) {
            if ($remainder > intdiv(PHP_INT_MAX, 10)) {
                throw new DomainException('VWAP division overflow.');
            }
            $remainder *= 10;
            $result = $this->addPositive($result, intdiv($remainder, $quantity) * $place);
            $remainder %= $quantity;
        }
        return $result;
    }

    private function fmt(int $value): string
    {
        $negative = $value < 0;
        $value = abs($value);
        $out = rtrim(rtrim(intdiv($value, self::UNIT) . '.' . str_pad((string) ($value % self::UNIT), 8, '0', STR_PAD_LEFT), '0'), '.');
        return $negative && $value !== 0 ? '-' . $out : $out;
    }
}
