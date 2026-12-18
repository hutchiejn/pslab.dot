<?php

namespace App\Services\TradingBots;

use App\Models\BotManualCoinTradeIntent;
use App\Services\Exchanges\ExchangeOrderRulesService;

/**
 * Offline two-leg reversal preview. NEVER closes or opens an exchange position.
 * A future worker MUST confirm the original CLOSE fill AND flat position state
 * independently before the OPEN leg may be eligible, even if a query timed out.
 */
final class BotManualCoinReversalRehearsalService
{
    public function __construct(
        private BotManualCoinExecutionEnvelopeService $envelopes,
        private ExchangeOrderRulesService $rules
    ) {}

    /** @return array<string, mixed> */
    public function rehearse(BotManualCoinTradeIntent $intent, array $market = []): array
    {
        $plan = $this->envelopes->inspect($intent);
        if ($plan['action'] !== 'reverse') {
            throw new \InvalidArgumentException('Only reversal intents may use this rehearsal.');
        }
        $errors = $plan['blockers'];
        $position = $intent->position;
        $source = $plan['position_type'];
        $destination = $source === 'long' ? 'short' : 'long';
        $closeQuantity = null;
        if (!$position || (int) $position->id !== (int) $plan['position_id']
            || !is_numeric($position->contracts) || (float) $position->contracts <= 0) {
            $errors[] = 'Original exact position quantity is unavailable or invalid.';
        } else {
            $closeQuantity = (string) $position->contracts;
        }
        $exchange = $intent->allocation?->exchangeApiKey?->exchange;
        if (!$exchange || $exchange->isSpotMarket()) {
            $errors[] = 'Reversal requires a verified futures exchange account.';
        }
        $price = $market['price'] ?? null;
        $referencePrice = is_numeric($price) && is_finite((float) $price) && (float) $price > 0
            ? (float) $price : null;
        $symbolInfo = $market['symbol_info'] ?? null;
        $newQuantity = null;
        if ($referencePrice === null || !is_array($symbolInfo)
            || ($symbolInfo['symbol'] ?? '') !== $plan['symbol']
            || $this->rules->quantityFilter($symbolInfo) === []) {
            $errors[] = 'Matched symbol filters and a positive synthetic reference price are required.';
        } else {
            $estimatedNotional = (float) $plan['margin_amount'] * (int) $plan['leverage'];
            $newQuantity = $this->rules->formatQuantity($estimatedNotional / $referencePrice, $symbolInfo);
            $filters = $this->rules->quantityFilter($symbolInfo);
            $q = (float) $newQuantity;
            if (!is_finite($q) || $q <= 0 || ($filters['minQty'] ?? 0) > $q
                || ((float) ($filters['maxQty'] ?? 0) > 0 && $q > (float) $filters['maxQty'])
                || $this->rules->isBelowMinimumNotional($q, $referencePrice, $symbolInfo)) {
                $errors[] = 'Hypothetical opening size violates exchange filters.';
            }
        }
        $legs = $intent->reversalLegs()->get()->keyBy('leg');
        $errors = array_values(array_unique($errors));
        return [
            'intent_id' => (int) $intent->id,
            'action' => 'reverse',
            'bot_id' => (int) $intent->bot_id,
            'allocation_id' => (int) $intent->manual_coin_target_id,
            'exchange_account_id' => (int) $intent->exchange_api_key_id,
            'symbol' => (string) $intent->symbol,
            'original_position_id' => (int) $intent->bot_position_id,
            'original_position_type' => $source,
            'target_position_type' => $destination,
            'close_leg' => [
                'client_order_id' => $legs->get('close')?->client_order_id,
                'status' => $legs->get('close')?->status,
                'side' => $source === 'long' ? 'sell' : 'buy',
                'reduce_only' => true,
                'estimated_base_quantity' => $closeQuantity,
            ],
            'open_leg' => [
                'client_order_id' => $legs->get('open')?->client_order_id,
                'status' => $legs->get('open')?->status,
                'side' => $destination === 'long' ? 'buy' : 'sell',
                'reduce_only' => false,
                'estimated_base_quantity' => $newQuantity,
                'requires_verified_close_fill' => true,
                'requires_verified_flat_exchange_position' => true,
                'opening_leg_authorized' => false,
            ],
            'preview_computable' => $errors === [],
            'database_readiness_passed' => $plan['pre_submission_checks_passed'],
            'blockers' => $errors,
            'exchange_queried' => false,
            'execution_enabled' => false,
            'order_submitted' => false,
            'position_updated' => false,
            'sl_tp_activated' => false,
            'copy_propagated' => false,
            'notice' => 'Two-leg REVERSAL REHEARSAL ONLY. Close first, verify fill AND flat on exchange, then consider opposite OPEN. No adapter, database mutations or order submission.',
        ];
    }
}
