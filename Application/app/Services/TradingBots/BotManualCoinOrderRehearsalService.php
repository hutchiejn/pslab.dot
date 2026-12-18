<?php

namespace App\Services\TradingBots;

use App\Models\BotManualCoinTradeIntent;
use App\Services\Exchanges\ExchangeOrderRulesService;

/**
 * Pure, non-submitting order preview for an already staged manual coin intent.
 * Never convert this preview to placeMarketOrder: markets differ in contract
 * units, position modes, fees, reduce-only semantics, and margin requirements.
 */
final class BotManualCoinOrderRehearsalService
{
    public function __construct(
        private BotManualCoinExecutionEnvelopeService $envelopes,
        private ExchangeOrderRulesService $rules,
        private BotManualCoinFillEvidenceService $evidence,
        private BotManualCoinReversalRehearsalService $reversals
    ) {}

    /**
     * @param array<string, mixed> $market Explicit reference market data, never a submission quote.
     * @param array<string, mixed>|null $exchangeEvidence Optional mock/read-only order evidence.
     * @return array<string, mixed>
     */
    public function rehearse(BotManualCoinTradeIntent $intent, array $market = [], ?array $exchangeEvidence = null): array
    {
        if ($intent->action === 'reverse') {
            return $this->reversals->rehearse($intent, $market);
        }
        $scope = $this->envelopes->inspect($intent);
        $action = $scope['action'];
        $side = match ($action) {
            'open_long' => 'buy', 'open_short' => 'sell',
            'scale_in' => $scope['position_type'] === 'long' ? 'buy' : 'sell',
            'close' => $scope['position_type'] === 'long' ? 'sell' : 'buy',
            default => null,
        };
        $exchange = $intent->allocation?->exchangeApiKey?->exchange;
        $isSpot = $exchange ? $exchange->isSpotMarket() : false;
        $blockers = $scope['blockers'];
        if (!$exchange) {
            $blockers[] = 'The exchange account market type could not be verified.';
        }
        if ($side === null) {
            $blockers[] = 'Unsupported order action.';
        }
        if ($isSpot && $scope['position_type'] === 'short') {
            $blockers[] = 'Spot short positions are not supported.';
        }

        $price = $market['price'] ?? null;
        $symbolInfo = $market['symbol_info'] ?? null;
        $quantity = null;
        $notional = null;
        $referencePrice = is_numeric($price) && is_finite((float) $price) && (float) $price > 0
            ? (float) $price : null;
        if ($referencePrice === null) {
            $blockers[] = 'An explicit positive reference price is required for sizing preview.';
        }
        if (!is_array($symbolInfo) || ($symbolInfo['symbol'] ?? null) !== $scope['symbol']) {
            $blockers[] = 'Explicit symbol-matched market filters are required for sizing preview.';
        } elseif ($this->rules->quantityFilter($symbolInfo) === []) {
            $blockers[] = 'Exchange market lot-size filters are absent.';
        }

        // CLOSE is always based on the exact scoped position; never on the
        // configured margin snapshot (which could over-close an exposure).
        if ($action === 'close') {
            $position = $intent->position;
            if (!$position || (int) $position->id !== (int) $scope['position_id']
                || !is_numeric($position->contracts) || (float) $position->contracts <= 0) {
                $blockers[] = 'Exact open position quantity is missing or invalid.';
            } else {
                $quantity = (string) $position->contracts;
            }
        } elseif ($referencePrice !== null && is_array($symbolInfo)
            && ($symbolInfo['symbol'] ?? null) === $scope['symbol']
            && $this->rules->quantityFilter($symbolInfo) !== []) {
            $leverage = $isSpot ? 1 : (int) $scope['leverage'];
            $notional = (float) $scope['margin_amount'] * $leverage;
            $rawQuantity = $notional / $referencePrice;
            // ExchangeOrderRulesService handles traditional base-unit step sizes.
            // This quantity is NEVER authorized for contract-denominated adapters.
            $quantity = $this->rules->formatQuantity($rawQuantity, $symbolInfo);
        }

        if ($quantity !== null) {
            $q = (float) $quantity;
            $filter = is_array($symbolInfo) ? $this->rules->quantityFilter($symbolInfo) : [];
            $min = (float) ($filter['minQty'] ?? 0);
            $max = (float) ($filter['maxQty'] ?? 0);
            if (!is_finite($q) || $q <= 0 || ($min > 0 && $q < $min) || ($max > 0 && $q > $max)) {
                $blockers[] = 'Estimated quantity violates exchange market quantity limits.';
            }
            if ($referencePrice !== null && is_array($symbolInfo)
                && $this->rules->isBelowMinimumNotional($q, $referencePrice, $symbolInfo)) {
                $blockers[] = 'Estimated quantity violates exchange minimum notional.';
            }
        }

        $fill = $exchangeEvidence === null ? null : $this->evidence->assess(
            $exchangeEvidence, $scope['client_order_id'], $scope['symbol']
        );
        return [
            'intent_id' => $scope['intent_id'],
            'bot_id' => $scope['bot_id'],
            'allocation_id' => $scope['manual_coin_target_id'],
            'exchange_account_id' => $scope['exchange_api_key_id'],
            'symbol' => $scope['symbol'],
            'action' => $action,
            'direction' => $scope['position_type'],
            'side' => $side,
            'client_order_id' => $scope['client_order_id'],
            'reduce_only' => $action === 'close',
            'position_id' => $scope['position_id'],
            'estimated_base_quantity' => $quantity,
            'estimated_notional' => $notional,
            'reference_price' => $referencePrice,
            'exchange_fill_evidence' => $fill,
            'database_readiness_passed' => $scope['pre_submission_checks_passed'],
            'preview_computable' => $blockers === [],
            'blockers' => array_values(array_unique($blockers)),
            'execution_enabled' => false,
            'order_submitted' => false,
            'position_updated' => false,
            'sl_tp_activated' => false,
            'copy_propagated' => false,
            'next_safety_gates' => [
                'exchange_contract_unit_and_position_mode',
                'balance_and_leverage_preflight',
                'atomic_submit_claim_and_exchange_idempotency',
                'exchange_fill_reconciliation_and_fee_accounting',
                'independent_sl_tp_lifecycle',
                'coin_matched_copy_execution',
                'demo_exchange_acceptance',
            ],
            'notice' => 'Rehearsal ONLY. Base-unit sizing estimate is not a valid exchange order for every market. No exchange adapter is invoked and no records are modified.',
        ];
    }
}
