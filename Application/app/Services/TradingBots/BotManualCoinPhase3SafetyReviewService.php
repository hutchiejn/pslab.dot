<?php

namespace App\Services\TradingBots;

use App\Models\BotManualCoinTarget;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotPosition;
use DomainException;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Phase 3: read-only review of two-leg reversal and allocation-scoped SL/TP.
 * Never infer authenticated exchange state from operator-supplied arrays.
 * No trading, account mutation, SL/TP installation, schedules or copy execution.
 */
final class BotManualCoinPhase3SafetyReviewService
{
    private const DRIVERS = ['binance_futures', 'bybit_futures', 'bitget_futures', 'okx_futures', 'kucoin_futures'];

    public function __construct(
        private BotManualCoinPositionScopeService $scope,
        private BotManualCoinExecutionEnvelopeService $envelopes,
        private ManualCoinPhase3ExactPricePolicy $prices,
        private ManualCoinPhase3ReversalEvidenceGate $flatGate
    ) {}

    /**
     * Structural reversal evidence review. NEVER releases the staged OPEN leg.
     * @param array<string,mixed> $unverifiedClose
     * @param array<string,mixed> $unverifiedFlat
     * @return array<string,mixed>
     */
    public function inspectReversal(BotManualCoinTradeIntent $intent, array $unverifiedClose, array $unverifiedFlat): array
    {
        $intent = BotManualCoinTradeIntent::query()->findOrFail($intent->id);
        if ($intent->action !== 'reverse') {
            throw new DomainException('Only a staged reversal can use the Phase 3 reversal gate.');
        }
        $snapshot = $this->envelopes->inspect($intent);
        $errors = $snapshot['blockers'];
        $allocation = $intent->allocation;
        $position = $intent->position;
        if (!$allocation || !$position || !$this->safeScope($allocation, $position)
            || (int) $position->id !== (int) $intent->bot_position_id
            || (int) $this->scope->openPositionsFor($allocation)->count() !== 1) {
            $errors[] = 'Original CLOSE position is not the one exactly scoped open allocation position.';
        }
        if (!$this->validDemoAccount($allocation, (int) $intent->exchange_api_key_id)) {
            $errors[] = 'Only enabled DEMO one-way Futures allocations can be reviewed.';
        }
        $legs = $intent->reversalLegs()->get()->keyBy('leg');
        $close = $legs->get('close');
        $open = $legs->get('open');
        if ($legs->count() !== 2 || !$close || !$open
            || $close->status !== 'prepared' || $open->status !== 'awaiting_verified_flat'
            || !$close->reduce_only || $open->reduce_only
            || $close->client_order_id === $open->client_order_id) {
            $errors[] = 'Reversal CLOSE/OPEN legs are missing, altered or already advanced.';
        }
        $expected = [
            'driver' => (string) ($allocation?->exchangeApiKey?->exchange?->driver ?? ''),
            'account_id' => (string) $intent->exchange_api_key_id,
            'symbol' => (string) $intent->symbol,
            'client_order_id' => (string) ($close?->client_order_id ?? ''),
            'position_id' => (string) $intent->bot_position_id,
            'side' => (string) ($close?->order_side ?? ''),
            'reduce_only' => true,
            'quantity_base' => $position ? (string) $position->contracts : null,
        ];
        $evidence = $this->flatGate->inspect($expected, $unverifiedClose, $unverifiedFlat);
        $errors = array_values(array_unique([...$errors, ...$evidence['blockers']]));
        return [
            'intent_id' => (int) $intent->id,
            'original_position_id' => $intent->bot_position_id,
            'close_leg_client_id' => $close?->client_order_id,
            'open_leg_client_id' => $open?->client_order_id,
            'operator_evidence_structurally_consistent' => $errors === [],
            'authenticated_close_accounting_completed' => false,
            'authenticated_flat_position_verified' => false,
            'opening_leg_authorized' => false,
            'orders_submitted' => 0,
            'positions_updated' => 0,
            'blockers' => $errors,
            'notice' => 'Offline claims are not signed exchange evidence. Opposite OPEN must remain held pending verified close booking AND independent flat confirmation.',
        ];
    }

    /**
     * Read-only allocation/position-specific protective threshold draft.
     * The mark price is OPERATOR-SUPPLIED reference, never signed market data.
     * @param array<string,mixed> $requested
     * @return array<string,mixed>
     */
    public function inspectProtection(BotManualCoinTarget $allocation, BotPosition $position, array $requested): array
    {
        $allocation = BotManualCoinTarget::query()->findOrFail($allocation->id);
        $position = BotPosition::query()->findOrFail($position->id);
        $errors = [];
        if (!$this->safeScope($allocation, $position)
            || (int) $this->scope->openPositionsFor($allocation)->count() !== 1) {
            $errors[] = 'Exactly one attributed, open position is required for this coin and account.';
        }
        if (!$this->validDemoAccount($allocation, (int) $allocation->exchange_api_key_id)) {
            $errors[] = 'Protection preview requires an enabled DEMO Futures allocation.';
        }
        if (!empty($position->sl_tp_config)) {
            $errors[] = 'Existing bot-level or legacy SL/TP configuration must be reconciled first.';
        }
        if (BotManualCoinTradeIntent::query()->where('bot_id', $allocation->bot_id)
            ->whereIn('status', BotManualCoinTradeIntent::UNRESOLVED_STATUSES)->exists()) {
            $errors[] = 'Unresolved manual-coin trade or reversal blocks protective order preparation.';
        }
        $draft = null;
        if ($errors === []) {
            try {
                $draft = $this->prices->compile(
                    (string) $position->type,
                    (string) $position->price_entry,
                    (string) $position->contracts,
                    $requested['stop_loss_price_usdt'] ?? null,
                    $requested['take_profit_price_usdt'] ?? null,
                    $requested['reference_mark_price_usdt'] ?? null
                );
            } catch (DomainException $exception) {
                $errors[] = $exception->getMessage();
            }
        }
        $identity = null;
        if ($draft !== null) {
            $identity = hash('sha256', json_encode([
                (int) $allocation->bot_id, (int) $allocation->id,
                (int) $allocation->exchange_api_key_id, (string) $allocation->symbol,
                (int) $position->id, $draft,
            ], JSON_THROW_ON_ERROR));
        }
        return [
            'bot_id' => (int) $allocation->bot_id,
            'allocation_id' => (int) $allocation->id,
            'account_id' => (int) $allocation->exchange_api_key_id,
            'symbol' => (string) $allocation->symbol,
            'position_id' => (int) $position->id,
            'draft_structurally_valid' => $draft !== null && $errors === [],
            'draft' => $draft,
            'draft_digest' => $identity,
            'authenticated_position_verified' => false,
            'authenticated_mark_verified' => false,
            'sl_tp_submission_enabled' => false,
            'legacy_bot_sltp_reused' => false,
            'orders_submitted' => 0,
            'positions_updated' => 0,
            'blockers' => array_values(array_unique($errors)),
            'notice' => 'Operator price draft only. Actual reduce-only SL/TP requires exchange-native trigger mapping, authenticated positions and cancellation authority.',
        ];
    }

    public function releaseReversalOpen(): never
    {
        throw new LogicException('Manual coin reversal OPEN release is disabled until Phase 2 authenticated close settlement and separate flat evidence exist.');
    }

    public function submitProtection(): never
    {
        throw new LogicException('Manual coin SL/TP submission is disabled pending authenticated position verification and per-venue cancellation lifecycle.');
    }

    private function safeScope(BotManualCoinTarget $allocation, BotPosition $position): bool
    {
        try {
            $this->scope->assertOpenPositionBelongsTo($allocation, $position);
            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    private function validDemoAccount(BotManualCoinTarget $allocation, int $accountId): bool
    {
        $account = $allocation->exchangeApiKey;
        $exchange = $account?->exchange;
        return (bool) $allocation->enabled && $account !== null && !$account->is_live
            && (int) $account->id === $accountId
            && $exchange !== null && in_array((string) $exchange->driver, self::DRIVERS, true)
            && !$exchange->isSpotMarket()
            && $account->allowsSymbol((string) $allocation->symbol);
    }
}
