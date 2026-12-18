<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use Illuminate\Support\Collection;

/**
 * Read-only, per-position unrealized P&L for the Bot Details positions table.
 * Never applies a primary account's quote or P&L to another execution target.
 * Never writes a position, submits an order, or starts a reconciliation job.
 */
class BotDetailPositionPnlService
{
    public function __construct(private ExchangeManager $exchangeManager)
    {
    }

    /** @param Collection<int, BotPosition> $positions
     *  @return array<int, array{status:string,pnl:?float,calculated_at:?string,message:string}>
     */
    public function forPositions(Bot $bot, Collection $positions): array
    {
        $bot->loadMissing('exchangeApiKey', 'executionTargets');
        if ($positions instanceof \Illuminate\Database\Eloquent\Collection) {
            $positions->loadMissing('executionTarget.exchangeApiKey', 'executionExchangeApiKey');
        }

        $open = $positions->filter(static fn (BotPosition $position) =>
            $position->price_exit === null && $position->close_source === null && $position->close_status === null
        );
        $contexts = $open->mapWithKeys(fn (BotPosition $position) => [$position->id => $position->marketContext($bot)]);
        // A single venue aggregate cannot be assigned to multiple local positions.
        $identity = static fn (Bot $context) => $context->exchangeApiKey->id . '|' . $context->symbol;
        $counts = $contexts->filter()->countBy($identity);
        $results = [];
        foreach ($open as $position) {
            if ($position->isManualCoinPosition()) {
                // Manual DEMO and legacy TESTNET can use different endpoints for the same venue.
                $results[$position->id] = $this->unavailable('Current P&L is unavailable for this DEMO position.');
                continue;
            }
            $context = $contexts[$position->id];
            if (!$context || !$context->exchangeApiKey->exchange) {
                $results[$position->id] = $this->unavailable('Exchange account or symbol unavailable for this position.');
                continue;
            }
            if ($counts[$identity($context)] > 1) {
                $results[$position->id] = $this->unavailable('Multiple open records for this account and symbol; reconcile positions first.');
                continue;
            }

            try {
                $account = $context->exchangeApiKey;
                $adapter = $this->exchangeManager->forAccount($account);
                $response = $adapter->position($account, $context->symbol);
                if (!is_array($response) || ($response['ok'] ?? false) !== true) {
                    $results[$position->id] = $this->unavailable('Unable to verify exchange position.');
                    continue;
                }
                $isSpot = BotMarketTypeResolver::isSpotBot($context);
                $spotPrice = $isSpot ? (float) $adapter->latestPrice(
                    $context->symbol,
                    $account->is_live ? ExchangeSettingsService::MODE_LIVE : ExchangeSettingsService::MODE_TESTNET
                ) : null;
                $results[$position->id] = $this->projectResponse($position, $response, $isSpot, $spotPrice);
            } catch (\Throwable $e) {
                // Do not reveal exchange API exceptions or credentials in the UI.
                $results[$position->id] = $this->unavailable('Exchange P&L temporarily unavailable.');
            }
        }

        return $results;
    }

    /** Pure projection, separated from exchange access for deterministic tests. */
    public function projectResponse(BotPosition $position, array $response, bool $isSpot = false, ?float $spotPrice = null): array
    {
        if (($response['ok'] ?? false) !== true) {
            return $this->unavailable('Unable to verify exchange position.');
        }
        $metrics = NormalizedExchangeData::positionFromResponse($response);
        $quantity = $metrics['quantity'] ?? null;
        if (!is_numeric($quantity) || !is_finite((float) $quantity)) {
            return $this->unavailable('Exchange quantity unavailable.');
        }
        $signedQuantity = (float) $quantity;
        $side = strtolower((string) $position->side);
        $isShort = $side === 'sell';
        if (!in_array($side, ['buy', 'sell'], true)
            || abs($signedQuantity) < 0.00000001 || ($isShort ? $signedQuantity >= 0 : $signedQuantity <= 0)) {
            return $this->unavailable('Exchange position missing or direction differs.');
        }

        $recordedQuantity = abs((float) $position->contracts);
        if ($recordedQuantity <= 0 || ($isSpot
            ? $signedQuantity + 0.00000001 < $recordedQuantity
            : abs(abs($signedQuantity) - $recordedQuantity) > max(0.00000001, $recordedQuantity * 0.01))) {
            return $this->unavailable('Exchange quantity differs from recorded position.');
        }

        $entry = (float) $position->price_entry;
        $exchangeEntry = $metrics['average_entry_price'] ?? null;
        if ($entry <= 0 || (!$isSpot && is_numeric($exchangeEntry) && (float) $exchangeEntry > 0
            && abs((float) $exchangeEntry - $entry) > max(0.00000001, $entry * 0.01))) {
            return $this->unavailable('Exchange entry differs from recorded position.');
        }
        $mark = $metrics['current_price'] ?? $spotPrice;
        $mark = is_numeric($mark) && is_finite((float) $mark) && (float) $mark > 0 ? (float) $mark : null;
        $margin = $isSpot ? $entry * $recordedQuantity : ($metrics['position_initial_margin'] ?? null);
        if (!$isSpot && is_numeric($metrics['unrealized_pnl'] ?? null) && is_finite((float) $metrics['unrealized_pnl'])) {
            return $this->result('live', (float) $metrics['unrealized_pnl'], 'Exchange-reported unrealized P&L', $margin, $mark);
        }

        if ($mark !== null) {
            $estimated = ($isShort ? $entry - $mark : $mark - $entry) * $recordedQuantity;
            return $this->result('estimated', $estimated, 'Estimated using exchange price (excludes exit fees)', $margin, $mark, $isSpot);
        }

        return $this->unavailable('Exchange P&L and mark price unavailable.');
    }

    private function unavailable(string $message): array
    {
        return ['status' => 'unavailable', 'pnl' => null, 'calculated_at' => null, 'message' => $message];
    }

    private function result(string $status, float $pnl, string $message, mixed $margin, ?float $mark, bool $isSpot = false): array
    {
        return [
            'status' => $status,
            'pnl' => round($pnl, 8),
            'margin' => is_numeric($margin) && is_finite((float) $margin) && (float) $margin > 0 ? (float) $margin : null,
            'current_price' => $mark,
            'is_spot' => $isSpot,
            'calculated_at' => now()->toIso8601String(),
            'message' => $message,
        ];
    }
}
