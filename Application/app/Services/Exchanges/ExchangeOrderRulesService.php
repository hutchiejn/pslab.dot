<?php

namespace App\Services\Exchanges;

use App\Models\Bot;
use App\Models\ExchangeApiKey;

class ExchangeOrderRulesService
{
    public function __construct(
        private ExchangeCapabilityService $capabilities,
        private ?ExchangeLabelService $labels = null
    ) {
        $this->labels = $this->labels ?? new ExchangeLabelService();
    }

    public function calculateOpenQuantity(Bot $bot, string $price, array $symbolInfo): string
    {
        if ((float) $price <= 0) {
            return '0';
        }

        $notional = (float) $bot->order_size;

        // A missing/invalid configuration must never silently become a real order.
        if (!is_finite($notional) || $notional <= 0) {
            return '0';
        }

        return $this->formatQuantity($notional / (float) $price, $symbolInfo);
    }

    public function quantityValidationMessage(Bot $bot, string $price, array $symbolInfo, float $quantity): ?string
    {
        if ((float) $price <= 0) {
            return 'Unable to fetch ' . $this->labels->exchangeLabel($bot) . ' price for ' . $bot->symbol . '.';
        }

        if (empty($symbolInfo['filters'] ?? [])) {
            return 'Unable to load ' . $this->labels->exchangeLabel($bot) . ' symbol rules for ' . $bot->symbol . '.';
        }

        $filter = $this->quantityFilter($symbolInfo);

        if (empty($filter) || (float) ($filter['stepSize'] ?? 0) <= 0) {
            return 'Unable to load ' . $this->labels->exchangeLabel($bot) . ' symbol rules for ' . $bot->symbol . '.';
        }

        $minQty = (float) ($filter['minQty'] ?? 0);
        $maxQty = (float) ($filter['maxQty'] ?? 0);
        $minNotional = $this->minNotional($symbolInfo);
        $notional = (float) $bot->order_size;

        if ($quantity <= 0 || $quantity < $minQty) {
            return 'Calculated quantity is below ' . $this->labels->exchangeLabel($bot) . ' minimum size.';
        }

        if (!is_finite($notional) || $notional <= 0) {
            return 'The bot has no valid configured order exposure. No order was submitted.';
        }

        if ($minNotional > 0 && $notional < $minNotional) {
            return $this->executionMinimumNotionalMessage($bot, $notional, $minNotional);
        }

        // MARKET_LOT_SIZE rounding can reduce the actual order below the
        // exchange's minimum even when the unrounded budget passes it.
        $executableNotional = $quantity * (float) $price;
        if (!is_finite($executableNotional) || $executableNotional <= 0) {
            return 'Calculated executable order exposure is invalid. No order was submitted.';
        }

        if ($minNotional > 0 && $executableNotional + 0.00000001 < $minNotional) {
            return $this->executionMinimumNotionalMessage($bot, $executableNotional, $minNotional);
        }

        if ($maxQty > 0 && $quantity > $maxQty) {
            return 'Calculated quantity exceeds ' . $this->labels->exchangeLabel($bot) . ' max size.';
        }

        return null;
    }

    /** Binance USD-M exposure-increasing MARKET orders only. Never enlarge the budget. */
    public function binanceMarketSizing(Bot $bot, array $market): array
    {
        $fail = static fn (string $reason): array => [
            'quantity' => '0', 'error' => 'Binance Futures sizing: ' . $reason,
        ];
        $info = $market['symbol_info'] ?? [];
        $last = (float) ($market['last_price'] ?? 0);
        $mark = (float) ($market['mark_price'] ?? 0);
        $budget = (float) $bot->order_size;
        if (!is_finite($last) || !is_finite($mark) || $last <= 0 || $mark <= 0) {
            return $fail('Unable to verify last and mark prices on the order endpoint. No order submitted.');
        }
        if (!is_finite($budget) || $budget <= 0) {
            return $fail('Invalid configured order exposure. No order submitted.');
        }

        $filter = collect($info['filters'] ?? [])->firstWhere('filterType', 'MARKET_LOT_SIZE') ?: [];
        foreach (['stepSize', 'minQty', 'maxQty'] as $key) {
            if (!is_numeric($filter[$key] ?? null)) {
                return $fail('Unable to verify market quantity rules. No order submitted.');
            }
        }
        $step = (float) ($filter['stepSize'] ?? 0);
        $minQty = (float) ($filter['minQty'] ?? 0);
        $maxQty = (float) ($filter['maxQty'] ?? 0);
        $minimum = $this->minNotional($info);
        if (!is_finite($step) || !is_finite($minQty) || !is_finite($maxQty) || !is_finite($minimum)
            || $step <= 0 || $minQty <= 0 || $maxQty < $minQty || $minimum <= 0) {
            return $fail('Unable to verify complete market quantity and notional rules. No order submitted.');
        }

        // Only compensate for floating-point representation at an exact lot boundary.
        // The old step/1000 tolerance could round a genuinely smaller request upward.
        $lots = ($budget / $last - $minQty) / $step;
        $requiredLots = (max($minQty, $minimum / $mark) - $minQty) / $step;
        if (!is_finite($lots) || !is_finite($requiredLots) || $lots > 1e12 || $requiredLots > 1e12) {
            return $fail('Order sizing is outside the supported numeric range. No order submitted.');
        }
        $epsilon = 4 * PHP_FLOAT_EPSILON * max(1, abs($lots), $minQty / $step);
        $quantity = $lots >= -$epsilon
            ? $minQty + floor(max(0, $lots) + $epsilon) * $step
            : 0.0;
        if ($quantity * $last > $budget + 4 * PHP_FLOAT_EPSILON * $budget) {
            $quantity = $quantity - $step >= $minQty ? $quantity - $step : 0.0;
        }
        $requiredQuantity = $minQty + ceil($requiredLots - 4 * PHP_FLOAT_EPSILON * max(1, $requiredLots)) * $step;
        if ($requiredQuantity < $minQty || $requiredQuantity * $mark < $minimum - 4 * PHP_FLOAT_EPSILON * $minimum) {
            $requiredQuantity += $step;
        }
        $precision = max($this->decimalPlaces((string) $filter['stepSize']), $this->decimalPlaces((string) $filter['minQty']));
        $formatted = number_format($quantity, $precision, '.', '');
        $formatted = $precision > 0 ? rtrim(rtrim($formatted, '0'), '.') : $formatted;
        $quantity = (float) $formatted;
        $executable = $quantity * $mark;
        $requiredBudget = max($minimum, $requiredQuantity * $last);
        $d = fn (float $value): string => $this->displayQuantity($value);
        $context = ' [' . $bot->symbol . '; requested ' . $d($budget) . ' USDT; qty ' . $formatted
            . '; last ' . $d($last) . '; mark ' . $d($mark) . '; mark exposure ' . $d($executable)
            . '; min notional ' . $d($minimum) . '; min qty ' . $d($minQty) . '; step ' . $d($step)
            . '; max qty ' . $d($maxQty) . '; leverage ' . max(1, (int) $bot->leverage)
            . 'x; endpoint ' . ($market['host'] ?? 'unknown') . '].';
        $guidance = $requiredQuantity > $maxQty
            ? ' No feasible market quantity under current filters.'
            : ' Estimated minimum request: ' . $d(ceil($requiredBudget * 1e8) / 1e8) . ' USDT ('
                . $d($requiredQuantity) . ' qty; estimated margin ' . $d(ceil($requiredBudget / max(1, (int) $bot->leverage) * 1e8) / 1e8)
                . ' USDT at configured leverage). Review requested exposure.';

        if ($quantity <= 0 || $quantity < $minQty) {
            return $fail('Calculated quantity is below minimum size.' . $guidance . $context);
        }
        if ($quantity > $maxQty) {
            return $fail('Calculated quantity exceeds max size.' . $context);
        }
        // Preserve the existing configured-budget floor as a separate application policy.
        if ($budget < $minimum) {
            return $fail('Requested exposure is below the minimum notional.' . $guidance . $context);
        }
        if ($executable < $minimum - 4 * PHP_FLOAT_EPSILON * $minimum) {
            return $fail('Rounded order is below minimum notional at mark price.' . $guidance . $context);
        }
        if ($quantity * $last > $budget + 4 * PHP_FLOAT_EPSILON * $budget) {
            return $fail('Rounded quantity would exceed the requested exposure.' . $context);
        }

        return ['quantity' => $formatted, 'error' => null];
    }

    public function creationMinimumNotionalMessage(array $data, ExchangeApiKey $account, float $minNotional): string
    {
        $orderSize = (float) ($data['order_size'] ?? 0);
        $formattedOrderSize = $this->displayQuantity($orderSize);
        $formattedMinNotional = $this->displayQuantity($minNotional);
        $symbol = strtoupper((string) ($data['symbol'] ?? ''));

        if ($this->capabilities->isSpotAccount($account)) {
            return 'Quote spend of '
                . $formattedOrderSize
                . ' USDT is below '
                . $this->labels->exchangeLabel($account)
                . ' minimum notional for '
                . $symbol
                . ' ('
                . $formattedMinNotional
                . ' USDT). Increase the bot investment before saving.';
        }

        $requiredMargin = $minNotional / max(1, (int) ($data['leverage'] ?? 1));

        return 'Order size of '
            . $formattedOrderSize
            . ' USDT is below '
            . $this->labels->exchangeLabel($account)
            . ' minimum notional for '
            . $symbol
            . ' ('
            . $formattedMinNotional
            . ' USDT). Increase Initial Margin to at least '
            . $this->displayQuantity($requiredMargin)
            . ' USDT or raise leverage before saving.';
    }

    public function executionMinimumNotionalMessage(Bot $bot, float $notional, float $minNotional): string
    {
        $formattedNotional = $this->displayQuantity($notional);
        $formattedMinNotional = $this->displayQuantity($minNotional);

        if ($this->capabilities->isSpotBot($bot)) {
            return 'Quote spend of '
                . $formattedNotional
                . ' USDT is below '
                . $this->labels->exchangeLabel($bot)
                . ' min notional of '
                . $formattedMinNotional
                . ' USDT for '
                . $bot->symbol
                . '. Increase the bot investment before retrying.';
        }

        $requiredMargin = $minNotional / max(1, (int) $bot->leverage);

        return 'Order exposure of '
            . $formattedNotional
            . ' USDT is below '
            . $this->labels->exchangeLabel($bot)
            . ' min notional of '
            . $formattedMinNotional
            . ' USDT for '
            . $bot->symbol
            . '. Increase Initial Margin to at least '
            . $this->displayQuantity($requiredMargin)
            . ' USDT or raise leverage before retrying.';
    }

    public function formatQuantity(float $quantity, array $symbolInfo): string
    {
        $filter = $this->quantityFilter($symbolInfo);
        $stepSize = (float) ($filter['stepSize'] ?? 0.001);
        $minQty = (float) ($filter['minQty'] ?? 0);
        $precision = $this->decimalPlaces((string) ($filter['stepSize'] ?? '0.001'));

        if ($stepSize > 0) {
            $quantity = floor(($quantity + ($stepSize / 1000)) / $stepSize) * $stepSize;
        }

        if ($minQty > 0 && $quantity < $minQty) {
            return '0';
        }

        $formatted = number_format($quantity, $precision, '.', '');

        return $precision > 0 ? rtrim(rtrim($formatted, '0'), '.') : $formatted;
    }

    public function formatPrice(float $price, array $symbolInfo): string
    {
        $filter = $this->priceFilter($symbolInfo);
        $tickSize = (float) ($filter['tickSize'] ?? 0);
        $minPrice = (float) ($filter['minPrice'] ?? 0);

        if ($price <= 0 || $tickSize <= 0) {
            return '0';
        }

        $precision = $this->decimalPlaces((string) $filter['tickSize']);
        $price = $minPrice + round(($price - $minPrice) / $tickSize) * $tickSize;

        if ($price < $minPrice) {
            return '0';
        }

        return rtrim(rtrim(number_format($price, $precision, '.', ''), '0'), '.') ?: '0';
    }

    public function quantityFilter(array $symbolInfo): array
    {
        $filters = collect($symbolInfo['filters'] ?? []);

        $marketLot = $filters->firstWhere('filterType', 'MARKET_LOT_SIZE');

        if ($marketLot && (float) ($marketLot['stepSize'] ?? 0) > 0) {
            return $marketLot;
        }

        return $filters->firstWhere('filterType', 'LOT_SIZE') ?: [];
    }

    public function priceFilter(array $symbolInfo): array
    {
        return collect($symbolInfo['filters'] ?? [])
            ->firstWhere('filterType', 'PRICE_FILTER') ?: [];
    }

    public function minNotional(array $symbolInfo): float
    {
        $filters = collect($symbolInfo['filters'] ?? []);
        $filter = $filters->firstWhere('filterType', 'NOTIONAL')
            ?: $filters->firstWhere('filterType', 'MIN_NOTIONAL')
            ?: [];

        return (float) ($filter['notional'] ?? $filter['minNotional'] ?? 0);
    }

    public function isBelowMinimumNotional(float $quantity, float $price, array $symbolInfo): bool
    {
        $minNotional = $this->minNotional($symbolInfo);

        if ($quantity <= 0 || $price <= 0 || $minNotional <= 0) {
            return false;
        }

        return (($quantity * $price) + 0.00000001) < $minNotional;
    }

    public function decimalPlaces(string $stepSize): int
    {
        if (!str_contains($stepSize, '.')) {
            return 0;
        }

        return strlen(rtrim(substr($stepSize, strpos($stepSize, '.') + 1), '0'));
    }

    public function displayQuantity(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 8, '.', ''), '0'), '.') ?: '0';
    }
}
