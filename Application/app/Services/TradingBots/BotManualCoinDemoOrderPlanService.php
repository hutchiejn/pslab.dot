<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotManualCoinDemoOrderPlan;
use App\Models\BotManualCoinExecutionAttempt;
use App\Models\Exchange;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Immutable, database-only worksheet for any supported USDT-M Futures DEMO attempt.
 * Market data/position quantities supplied by an operator are NOT authenticated
 * exchange evidence. A later submitting worker must re-fetch all values from a
 * certified TESTNET endpoint immediately before an irreversible send.
 * NO adapter, HTTP, queue, leverage change or order submission exists here.
 */
final class BotManualCoinDemoOrderPlanService
{
    public const SUBMISSION_ENABLED = false;

    public function __construct(
        private BotManualCoinDemoAttemptService $attempts,
        private BotManualCoinBinanceQuantityService $quantity,
        private BotManualCoinMultiExchangeSizingService $multiExchangeSizing
    ) {}

    /** @return array<string,mixed> */
    public function inspect(
        BotManualCoinExecutionAttempt $attempt,
        array $market,
        string $price,
        string $exchangePositionQuantity
    ): array {
        $attempt = BotManualCoinExecutionAttempt::query()->findOrFail($attempt->id);
        $intent = $attempt->intent;
        $leg = (string) $attempt->leg;
        $prepared = $intent ? $this->attempts->inspect($intent, $leg) : null;
        $blockers = $prepared['blockers'] ?? ['Original intent not found.'];
        if (!$prepared || !($prepared['can_reserve_database_only'] ?? false)) {
            $blockers[] = 'The original attempt is not currently preparable.';
        }
        if (!$prepared || !$this->matchesAttempt($attempt, $prepared)) {
            $blockers[] = 'Attempt identity, side, reduce-only mode or client reference does not match the staged intent.';
        }
        if ($attempt->status !== BotManualCoinExecutionAttempt::STATUS_RESERVED) {
            $blockers[] = 'Attempt was already claimed, altered or submitted.';
        }
        if (!$intent || $intent->action === 'reverse' && $leg !== 'close') {
            $blockers[] = 'Only the reversal CLOSE leg may have an offline worksheet.';
        }
        if ($blockers !== []) {
            return $this->report($attempt, null, null, $blockers);
        }

        try {
            // CLOSE must use its own exactly attributed position. An operator-
            // supplied exchange quantity is not accepted as proof of a fill.
            $positionQuantity = (bool) $attempt->reduce_only
                ? (string) ($intent->position?->contracts ?? '') : null;
            $venue = $prepared['venue'] ?? null;
            if (!is_string($venue)) {
                throw new \DomainException('Exact supported Futures venue is unavailable.');
            }
            if ($venue === 'binance') {
                // Retain the existing Binance worksheet and its immutable digest.
                $details = $this->quantity->calculate(
                    (string) $attempt->symbol,
                    (string) $intent->action,
                    (string) $attempt->position_type,
                    (string) $intent->margin_amount,
                    (int) $intent->leverage,
                    $price,
                    $market,
                    $positionQuantity,
                    $exchangePositionQuantity
                );
                $baseQuantity = $details['quantity'];
                $reference = $details['reference_price'];
                $contractQuantity = null;
                $metadataComplete = false;
            } else {
                // Contract math stays in the venue-specific sizing service.
                // This is still operator-supplied OFFLINE input, not a signed GET.
                $details = $this->multiExchangeSizing->preview(
                    $venue,
                    (string) $attempt->symbol,
                    (string) $intent->action,
                    (string) $attempt->position_type,
                    (string) $intent->margin_amount,
                    (int) $intent->leverage,
                    $price,
                    $market,
                    $positionQuantity,
                    $exchangePositionQuantity
                );
                $baseQuantity = $details['base_quantity'];
                $reference = $details['reference_price'];
                $contractQuantity = $details['contract_quantity_for_audit'];
                $metadataComplete = (bool) $details['metadata_fields_complete'];
            }
            // Hash the entire user-supplied snapshot, with the resolved venue
            // and exact contract count for venues that use contracts.
            $digestInput = [
                (int) $attempt->id, (string) $attempt->client_order_id,
                $market, $price, $exchangePositionQuantity,
                $baseQuantity, $reference,
            ];
            if ($venue !== 'binance') {
                $digestInput[] = $venue;
                $digestInput[] = $contractQuantity;
                $digestInput[] = $details['metadata_snapshot_sha256'];
            }
            $digest = hash('sha256', json_encode($digestInput, JSON_THROW_ON_ERROR));
            return $this->report($attempt, [
                'quantity' => $baseQuantity,
                'reference_price' => $reference,
                'venue' => $venue,
                'contract_quantity_for_audit' => $contractQuantity,
                'metadata_fields_complete' => $metadataComplete,
            ], $digest, []);
        } catch (\DomainException|\JsonException $exception) {
            return $this->report($attempt, null, null, [$exception->getMessage()]);
        }
    }

    /**
     * Optional immutable OFFLINE-only database snapshot.
     * No confirmed TESTNET evidence, and no submission authority.
     */
    public function recordOffline(
        BotManualCoinExecutionAttempt $attempt,
        array $market,
        string $price,
        string $exchangePositionQuantity
    ): BotManualCoinDemoOrderPlan {
        return DB::transaction(function () use ($attempt, $market, $price, $exchangePositionQuantity) {
            $attempt = BotManualCoinExecutionAttempt::query()->findOrFail($attempt->id);
            Bot::query()->whereKey($attempt->bot_id)->lockForUpdate()->firstOrFail();
            $attempt = BotManualCoinExecutionAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $report = $this->inspect($attempt, $market, $price, $exchangePositionQuantity);
            if (!$report['offline_preview_computable']) {
                throw ValidationException::withMessages(['attempt' => implode(' ', $report['blockers'])]);
            }
            $existing = BotManualCoinDemoOrderPlan::query()->where('manual_coin_execution_attempt_id', $attempt->id)
                ->lockForUpdate()->first();
            $expected = [
                'manual_coin_execution_attempt_id' => (int) $attempt->id,
                'bot_id' => (int) $attempt->bot_id,
                'exchange_api_key_id' => (int) $attempt->exchange_api_key_id,
                'symbol' => (string) $attempt->symbol,
                'client_order_id' => (string) $attempt->client_order_id,
                'order_side' => (string) $attempt->order_side,
                'reduce_only' => (bool) $attempt->reduce_only,
                'base_quantity' => (string) $report['base_quantity'],
                'reference_price' => (string) $report['reference_price'],
                'evidence_digest' => (string) $report['evidence_digest'],
                'source' => 'operator_supplied_unverified',
                'status' => BotManualCoinDemoOrderPlan::STATUS_OFFLINE,
            ];
            if ($existing) {
                foreach ($expected as $key => $value) {
                    $actual = $existing->{$key};
                    if (in_array($key, ['base_quantity', 'reference_price'], true)) {
                        if ($this->canonicalDecimal((string) $actual) !== $this->canonicalDecimal((string) $value)) {
                            throw ValidationException::withMessages(['attempt' => 'Existing offline worksheet changed; operator review required.']);
                        }
                    } elseif ((string) $actual !== (string) $value) {
                        throw ValidationException::withMessages(['attempt' => 'Existing offline worksheet changed; operator review required.']);
                    }
                }
                return $existing;
            }
            return BotManualCoinDemoOrderPlan::query()->create($expected);
        }, 3);
    }

    public function submit(BotManualCoinDemoOrderPlan $plan): never
    {
        throw new LogicException('Manual coin submission is disabled: an offline worksheet is never exchange authorization.');
    }

    private function canonicalDecimal(string $value): string
    {
        if (!preg_match('/^\d+(?:\.\d{1,8})?$/D', $value)) {
            throw new \LogicException('Offline worksheet contains invalid decimal data.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (ltrim($whole, '0') ?: '0') . '.' . str_pad($fraction, 8, '0');
    }

    /** @param array<string,mixed> $p */
    private function matchesAttempt(BotManualCoinExecutionAttempt $attempt, array $p): bool
    {
        foreach (['manual_coin_trade_intent_id' => 'intent_id', 'bot_id' => 'bot_id',
            'manual_coin_target_id' => 'allocation_id', 'exchange_api_key_id' => 'exchange_account_id',
            'exchange_driver' => 'exchange_driver',
            'symbol' => 'symbol', 'action' => 'action', 'leg' => 'leg',
            'position_type' => 'position_type', 'order_side' => 'order_side',
            'client_order_id' => 'client_order_id'] as $field => $key) {
            if ((string) $attempt->{$field} !== (string) $p[$key]) { return false; }
        }
        return ($attempt->bot_position_id === null ? null : (int) $attempt->bot_position_id) === $p['position_id']
            && (bool) $attempt->reduce_only === $p['reduce_only'];
    }

    /** @param array<string,mixed>|null $details @param list<string> $blockers */
    private function report(BotManualCoinExecutionAttempt $attempt, ?array $details, ?string $digest, array $blockers): array
    {
        return [
            'attempt_id' => (int) $attempt->id,
            'account_id' => (int) $attempt->exchange_api_key_id,
            'symbol' => (string) $attempt->symbol,
            'client_order_id' => (string) $attempt->client_order_id,
            'order_side' => (string) $attempt->order_side,
            'reduce_only' => (bool) $attempt->reduce_only,
            'venue' => $details['venue'] ?? null,
            'base_quantity' => $details['quantity'] ?? null,
            'contract_quantity_for_audit' => $details['contract_quantity_for_audit'] ?? null,
            'metadata_fields_complete' => $details['metadata_fields_complete'] ?? false,
            'reference_price' => $details['reference_price'] ?? null,
            'evidence_digest' => $digest,
            'offline_preview_computable' => $blockers === [],
            'exchange_evidence_verified' => false,
            'submission_enabled' => self::SUBMISSION_ENABLED,
            'orders_submitted' => 0,
            'blockers' => array_values(array_unique($blockers)),
            'notice' => 'OFFLINE UNVERIFIED worksheet. Operator-supplied market and position data are NOT authoritative. No exchange request, retry permission, fill booking, or live order.',
        ];
    }
}
