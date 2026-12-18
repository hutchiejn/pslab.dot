<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotManualCoinTarget;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotManualCoinReversalLeg;
use Illuminate\Support\Facades\Schema;
use App\Models\BotPosition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Phase 2B-2A: serializable, idempotent, per-coin trade intent staging.
 * This service NEVER calls an exchange, a queue, or the legacy order engine.
 * Only a separately reviewed executor may implement actual trade submission.
 */
final class BotManualCoinTradeIntentService
{
    private const ACTIONS = ['open_long', 'open_short', 'scale_in', 'close', 'reverse'];


    public function __construct(
        private BotManualCoinTradePreparationService $readiness,
        private BotManualCoinPositionScopeService $scope,
        private BotManualCoinExecutionEnvelopeService $envelopes
    ) {}

    /**
     * Return an existing identical request on retries. Reusing an idempotency
     * key for a different coin/action/position is an error, not a new trade.
     * Manual OPEN callers supply whether the allocation passed DEMO preflight.
     */
    public function stage(
        Bot $bot,
        BotManualCoinTarget $allocation,
        string $action,
        string $idempotencyKey,
        ?int $positionId = null,
        ?bool $configurationChecked = null
    ): BotManualCoinTradeIntent {
        abort_unless((int) $allocation->bot_id === (int) $bot->id, 404);
        if (!in_array($action, self::ACTIONS, true) || !Str::isUuid($idempotencyKey)) {
            throw ValidationException::withMessages([
                'action' => 'Use a supported action and a valid UUID idempotency key.',
            ]);
        }
        if ($positionId !== null && $positionId < 1) {
            throw ValidationException::withMessages(['position_id' => 'Invalid position ID.']);
        }

        return DB::transaction(function () use ($bot, $allocation, $action, $idempotencyKey, $positionId, $configurationChecked): BotManualCoinTradeIntent {
            // One serialization point per bot, even across different coins:
            // bot-wide legacy unresolved orders are not yet symbol-aware.
            Bot::query()->whereKey($bot->id)->lockForUpdate()->firstOrFail();
            $locked = BotManualCoinTarget::query()->whereKey($allocation->id)
                ->where('bot_id', $bot->id)->lockForUpdate()->firstOrFail();

            $existing = BotManualCoinTradeIntent::query()
                ->where('bot_id', $bot->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing) {
                if ((int) $existing->manual_coin_target_id !== (int) $locked->id
                    || $existing->action !== $action
                    || ($existing->bot_position_id === null ? null : (int) $existing->bot_position_id) !== $positionId) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'This request key was already used for a different trade intent.',
                    ]);
                }
                if ($action === 'reverse' && $existing->reversalLegs()->count() !== 2) {
                    throw ValidationException::withMessages([
                        'action' => 'Reversal legs are missing; the original request requires operator review.',
                    ]);
                }
                return $existing; // Includes cancelled requests: never silently rearm.
            }

            if ($configurationChecked !== null) {
                $checkedFields = ['exchange_api_key_id', 'symbol', 'leverage'];
                if ($configurationChecked !== BotManualCoinCompatibilityService::supports($locked)
                    || ($configurationChecked && ($locked->only($checkedFields) !== $allocation->only($checkedFields)
                        || $locked->exchangeApiKey->exchange->driverKey() !== $allocation->exchangeApiKey->exchange->driverKey()))) {
                    throw ValidationException::withMessages([
                        'action' => 'The allocation changed during the DEMO configuration check. Review the saved settings and check again. No trade intent was created.',
                    ]);
                }
            }

            if (BotManualCoinTradeIntent::query()->where('bot_id', $bot->id)
                ->whereIn('status', BotManualCoinTradeIntent::UNRESOLVED_STATUSES)->exists()) {
                throw ValidationException::withMessages([
                    'action' => 'A manual coin intent is already unresolved for this bot. Cancel or reconcile it before staging another.',
                ]);
            }

            $review = $this->readiness->review($bot->fresh(), $locked);
            $result = $review['actions'][$action];
            if (!$result['prerequisites_met']) {
                throw ValidationException::withMessages([
                    'action' => implode(' ', $result['blockers']),
                ]);
            }

            $position = null;
            if (in_array($action, ['scale_in', 'close', 'reverse'], true)) {
                if ($positionId === null || (int) $review['matching_position_id'] !== $positionId) {
                    throw ValidationException::withMessages([
                        'position_id' => 'Select the one exactly attributed open position for this coin/account.',
                    ]);
                }
                $position = BotPosition::query()->whereKey($positionId)->lockForUpdate()->firstOrFail();
                $this->scope->assertOpenPositionBelongsTo($locked, $position);
                // Recheck after the row lock to prevent a close/open race.
                if ((int) $this->scope->openPositionsFor($locked)->count() !== 1) {
                    throw ValidationException::withMessages([
                        'position_id' => 'Matching open positions changed while staging this request.',
                    ]);
                }
            } elseif ($positionId !== null) {
                throw ValidationException::withMessages([
                    'position_id' => 'OPEN actions cannot specify an existing position.',
                ]);
            }

            $type = $action === 'open_long' ? 'long'
                : ($action === 'open_short' ? 'short' : (string) $position->type);
            if (!in_array($type, ['long', 'short'], true)) {
                throw ValidationException::withMessages([
                    'position_id' => 'Position direction is not supported for a manual trade.',
                ]);
            }

            if ($action === 'reverse' && !Schema::hasTable('bot_manual_coin_reversal_legs')) {
                throw ValidationException::withMessages([
                    'action' => 'Reversal staging migration is missing; no intent was created.',
                ]);
            }

            $intent = BotManualCoinTradeIntent::query()->create([
                'bot_id' => $bot->id,
                'manual_coin_target_id' => $locked->id,
                'exchange_api_key_id' => $locked->exchange_api_key_id,
                'symbol' => $locked->symbol,
                'bot_position_id' => $position?->id,
                'action' => $action,
                'position_type' => $type,
                'margin_amount' => $locked->margin_amount,
                'leverage' => $locked->leverage,
                'idempotency_key' => $idempotencyKey,
                'status' => BotManualCoinTradeIntent::STATUS_PREPARED,
            ]);

            // OKX permits alphanumeric client IDs only. Persist the native identity
            // at staging; never rewrite an existing attempt or uncertain order ID.
            if ($locked->exchangeApiKey?->exchange?->driverKey() === 'okx_futures'
                && Schema::hasColumn('bot_manual_coin_trade_intents', 'native_client_order_id')) {
                $intent->forceFill(['native_client_order_id' => str_replace('-', '', $this->envelopes->clientOrderId($intent))])->save();
            }

            if ($action === 'reverse') {
                // Atomic with the parent intent: never leave a half-staged reversal.
                // No leg can execute through this code. OPEN is specifically held
                // until a future reconciler verifies the exchange is FLAT.
                $closeSide = $type === 'long' ? 'sell' : 'buy';
                $opposite = $type === 'long' ? 'short' : 'long';
                foreach ([
                    ['close', $type, $closeSide, true, BotManualCoinReversalLeg::PREPARED],
                    ['open', $opposite, $type === 'long' ? 'sell' : 'buy', false,
                        BotManualCoinReversalLeg::AWAITING_VERIFIED_FLAT],
                ] as [$leg, $legType, $legSide, $reduceOnly, $status]) {
                    $intent->reversalLegs()->create([
                        'leg' => $leg,
                        'client_order_id' => $this->envelopes->reversalClientOrderId($intent, $leg),
                        'position_type' => $legType,
                        'order_side' => $legSide,
                        'reduce_only' => $reduceOnly,
                        'status' => $status,
                    ]);
                }
            }
            return $intent;
        }, 3);
    }

    /** Explicitly abandon a PREPARED intent; never cancel submitted/unknown orders. */
    public function cancel(Bot $bot, BotManualCoinTradeIntent $intent): BotManualCoinTradeIntent
    {
        abort_unless((int) $intent->bot_id === (int) $bot->id, 404);
        return DB::transaction(function () use ($bot, $intent): BotManualCoinTradeIntent {
            Bot::query()->whereKey($bot->id)->lockForUpdate()->firstOrFail();
            $row = BotManualCoinTradeIntent::query()->where('bot_id', $bot->id)
                ->whereKey($intent->id)->lockForUpdate()->firstOrFail();
            if ($row->status !== BotManualCoinTradeIntent::STATUS_PREPARED) {
                throw ValidationException::withMessages([
                    'intent' => 'Only an unsubmitted prepared intent may be cancelled.',
                ]);
            }
            if ($row->action === 'reverse') {
                $legs = $row->reversalLegs()->lockForUpdate()->get();
                if ($legs->count() !== 2 || $legs->pluck('leg')->sort()->values()->all() !== ['close', 'open']
                    || $legs->firstWhere('leg', 'close')->status !== BotManualCoinReversalLeg::PREPARED
                    || $legs->firstWhere('leg', 'open')->status !== BotManualCoinReversalLeg::AWAITING_VERIFIED_FLAT) {
                    throw ValidationException::withMessages([
                        'intent' => 'Reversal leg state is incomplete or modified; manual reconciliation is required.',
                    ]);
                }
                $row->reversalLegs()->update(['status' => BotManualCoinReversalLeg::CANCELLED]);
            }
            $row->update(['status' => BotManualCoinTradeIntent::STATUS_CANCELLED, 'cancelled_at' => now()]);
            return $row;
        }, 3);
    }

    /** Hard execution boundary. Nothing in this release can submit orders. */
    public function execute(BotManualCoinTradeIntent $intent): never
    {
        throw new LogicException('Manual multi-coin exchange submission is disabled until order, fill, SL/TP, and copier isolation acceptance.');
    }
}
