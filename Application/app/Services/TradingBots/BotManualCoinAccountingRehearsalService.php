<?php

namespace App\Services\TradingBots;

use App\Models\BotManualCoinTradeIntent;
use Illuminate\Validation\ValidationException;

/**
 * An offline fill-accounting projection. Never persists a position or P&L.
 * For now only explicitly verified BASE-quantity linear USDT instruments can
 * be projected. Exchange contract multipliers and fees require separate proof.
 */
final class BotManualCoinAccountingRehearsalService
{
    public function __construct(
        private BotManualCoinExecutionEnvelopeService $envelopes,
        private BotManualCoinPositionScopeService $scope,
        private BotManualCoinFillEvidenceService $evidence
    ) {}

    /** @return array<string, mixed> */
    public function preview(
        BotManualCoinTradeIntent $intent,
        array $exchangeResponse,
        string $verifiedQuantityUnit = 'unknown',
        string $verifiedQuoteCurrency = 'unknown'
    ): array {
        $plan = $this->envelopes->inspect($intent);
        $proof = $this->evidence->assess($exchangeResponse, $plan['client_order_id'], $plan['symbol']);
        $errors = array_merge($plan['blockers'], $proof['blockers']);
        if ($plan['action'] === 'reverse') {
            $errors[] = 'Reversal accounting requires separate verified CLOSE and OPEN fills and a verified flat exchange state between legs.';
        }
        if ($verifiedQuantityUnit !== 'base' || $verifiedQuoteCurrency !== 'USDT') {
            $errors[] = 'BASE quantity and linear USDT quote units must be independently verified per adapter.';
        }
        $normalized = data_get($exchangeResponse, 'data.normalized_order');
        $quantity = is_array($normalized) ? (float) ($normalized['filled_quantity'] ?? 0) : 0;
        $price = is_array($normalized) ? (float) ($normalized['average_fill_price'] ?? 0) : 0;
        $position = $intent->position;
        $currentQty = 0.0;
        $entry = 0.0;
        if (in_array($plan['action'], ['scale_in', 'close'], true)) {
            if (!$position || !$intent->allocation) {
                $errors[] = 'Original matching position or allocation is missing.';
            } else {
                try {
                    $this->scope->assertOpenPositionBelongsTo($intent->allocation, $position);
                } catch (ValidationException $exception) {
                    $errors[] = 'Original position is no longer safely scoped and open.';
                }
                $currentQty = (float) $position->contracts;
                $entry = (float) $position->price_entry;
                if (!is_finite($currentQty) || $currentQty <= 0 || !is_finite($entry) || $entry <= 0) {
                    $errors[] = 'Original position cost basis and quantity are invalid.';
                }
            }
        }
        if ($plan['action'] === 'close' && $currentQty > 0
            && abs($currentQty - $quantity) > max(0.00000001, $currentQty * 0.00000001)) {
            $errors[] = 'CLOSE evidence quantity does not match the scoped position quantity.';
        }
        $safe = $errors === [];
        $newQuantity = null;
        $newEntry = null;
        $grossPnl = null;
        if ($safe) {
            if (in_array($plan['action'], ['open_long', 'open_short'], true)) {
                $newQuantity = $quantity;
                $newEntry = $price;
            } elseif ($plan['action'] === 'scale_in') {
                $newQuantity = $currentQty + $quantity;
                $newEntry = ($currentQty * $entry + $quantity * $price) / $newQuantity;
            } elseif ($plan['action'] === 'close') {
                $newQuantity = 0.0;
                $grossPnl = ($price - $entry) * $currentQty * ($plan['position_type'] === 'long' ? 1 : -1);
            }
        }
        return [
            'intent_id' => $plan['intent_id'],
            'symbol' => $plan['symbol'],
            'exchange_account_id' => $plan['exchange_api_key_id'],
            'action' => $plan['action'],
            'evidence_consistent' => $proof['evidence_consistent'],
            'evidence_source_verified' => false, // Caller-supplied data is not an exchange-authenticated query.
            'exchange_queried' => false,
            'projection_possible' => $safe,
            'projected_open_quantity' => $newQuantity === null ? null : number_format($newQuantity, 8, '.', ''),
            'projected_entry_price' => $newEntry === null ? null : number_format($newEntry, 8, '.', ''),
            'projected_gross_pnl_usdt' => $grossPnl === null ? null : number_format($grossPnl, 8, '.', ''),
            'projected_net_pnl_usdt' => null, // fees, funding and SLTP/scale history are not proven.
            'blockers' => array_values(array_unique($errors)),
            'position_recorded' => false,
            'intent_advanced' => false,
            'notice' => 'Hypothetical BASE-linear USDT projection only; not exchange fill reconciliation or authoritative P&L.',
        ];
    }
}
