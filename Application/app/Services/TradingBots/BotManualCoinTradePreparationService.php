<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotManualCoinTarget;
use App\Models\BotOrderExecution;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotScaleInExecution;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Schema;
use LogicException;

/**
 * Phase 2B-1: database-only manual-coin action readiness. This class is NOT an
 * executor: no exchange adapter, order service, job, or write is called here.
 * Readiness is not an exchange acknowledgement or permission to submit orders.
 */
final class BotManualCoinTradePreparationService
{
    public const EXECUTION_ENABLED = false;

    public function __construct(
        private BotManualCoinTargetService $targets,
        private BotManualCoinPositionScopeService $positions
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function review(Bot $bot, BotManualCoinTarget $allocation, ?int $excludeIntentId = null): array
    {
        abort_unless((int) $allocation->bot_id === (int) $bot->id, 404);

        $common = $this->commonBlockers($bot, $allocation, $excludeIntentId);
        $openPositions = $this->positions->openPositionsFor($allocation)
            ->orderBy('id')->limit(2)->get();
        $openCount = $this->positions->openPositionsFor($allocation)->count();
        $position = $openCount === 1 ? $openPositions->first() : null;

        $openBlockers = $common;
        if ($openCount > 0) {
            $openBlockers[] = 'This allocation already has an open position. An additional OPEN is not allowed.';
        }

        $shortBlockers = $openBlockers;
        $account = $allocation->exchangeApiKey;
        if ($account?->exchange?->isSpotMarket()) {
            $shortBlockers[] = 'Spot accounts cannot open short positions.';
        }

        $mutationBlockers = $common;
        if ($openCount !== 1 || $position === null) {
            $mutationBlockers[] = $openCount === 0
                ? 'No exactly attributed open position exists for this coin and account.'
                : 'Multiple scoped positions exist; manual review is required before a mutation.';
        } else {
            try {
                $this->positions->assertOpenPositionBelongsTo($allocation, $position);
            } catch (ValidationException $exception) {
                $mutationBlockers[] = 'The matching position failed the strict coin/account ownership guard.';
            }
        }

        $scaleInBlockers = $mutationBlockers;
        if (!$bot->scale_in_enabled) {
            $scaleInBlockers[] = 'Scale-In is disabled for this bot.';
        }

        $reverseBlockers = $mutationBlockers;
        if ($account?->exchange?->isSpotMarket()) {
            $reverseBlockers[] = 'Spot accounts cannot reverse into a short position.';
        }
        if ($position && !in_array($position->type, ['long', 'short'], true)) {
            $reverseBlockers[] = 'Reversal requires a LONG or SHORT futures position.';
        }

        // A database-only preview can never prove an exchange position, balance,
        // leverage, order status, SL/TP state, or copier consistency.
        return [
            'execution_enabled' => self::EXECUTION_ENABLED,
            'review_only' => true,
            'exchange_checked' => false,
            'bot_id' => (int) $bot->id,
            'allocation_id' => (int) $allocation->id,
            'exchange_api_key_id' => (int) $allocation->exchange_api_key_id,
            'symbol' => (string) $allocation->symbol,
            'margin_amount' => (string) $allocation->margin_amount,
            'leverage' => (int) $allocation->leverage,
            'matching_open_positions' => $openCount,
            'matching_position_id' => $position ? (int) $position->id : null,
            'actions' => [
                'open_long' => $this->action($openBlockers),
                'open_short' => $this->action($shortBlockers),
                'scale_in' => $this->action($scaleInBlockers),
                'close' => $this->action($mutationBlockers),
                'reverse' => $this->action($reverseBlockers),
            ],
            'notice' => 'Database-only preparation. No exchange reconciliation, order submission, queue dispatch, SL/TP changes, or copy propagation performed.',
        ];
    }

    /**
     * Mandatory gate until a separate, fully isolated order lifecycle passes
     * integration and DEMO tests. Even a "ready" preview cannot bypass it.
     */
    public function assertExecutionEnabled(): never
    {
        throw new LogicException(
            'Manual multi-coin order submission remains disabled pending per-symbol exchange execution, SL/TP, and copier isolation acceptance.'
        );
    }

    /** @return array{prerequisites_met:bool,submission_enabled:bool,blockers:array<int,string>} */
    private function action(array $blockers): array
    {
        return [
            'prerequisites_met' => $blockers === [],
            'submission_enabled' => false,
            'blockers' => array_values(array_unique($blockers)),
        ];
    }

    /** @return array<int,string> */
    private function commonBlockers(Bot $bot, BotManualCoinTarget $allocation, ?int $excludeIntentId = null): array
    {
        $blockers = [];
        $ownerExit = $bot->is_child_bot && app(BotManualCoinCopyExecutionService::class)->hasOwnerExitProvenance($bot, $allocation, $excludeIntentId);
        if ($bot->is_child_bot && !app(BotManualCoinCopyExecutionService::class)->hasChildProvenance($bot, $allocation, $excludeIntentId)) {
            $blockers[] = 'Copy-trading child bots cannot initiate manual coin actions.';
        }
        if (!$bot->isActive() && !$ownerExit) {
            $blockers[] = 'Bot is not active.';
        }
        if ($bot->isAwaitingFlat()) {
            $blockers[] = 'Bot is awaiting inherited exchange position reconciliation.';
        }
        if (!$allocation->enabled) {
            $blockers[] = 'This allocation is disabled.';
        }
        if (!is_numeric($allocation->margin_amount) || !is_finite((float) $allocation->margin_amount)
            || (float) $allocation->margin_amount < 1 || (float) $allocation->margin_amount > 100000000
            || (int) $allocation->leverage < 1 || (int) $allocation->leverage > 125) {
            $blockers[] = 'Saved margin or leverage is invalid.';
        }

        $accounts = $this->targets->eligibleAccounts($bot);
        $account = $accounts->firstWhere('id', (int) $allocation->exchange_api_key_id);
        if ($account === null) {
            $blockers[] = 'Exchange account is no longer eligible or linked to this bot.';
        } else {
            $allowed = $this->targets->availableSymbolsForAccounts(collect([$account]))[(int) $account->id] ?? [];
            if (!in_array((string) $allocation->symbol, $allowed, true)) {
                $blockers[] = 'Coin is not explicitly allowed by this account and admin.';
            }
            if ($account->exchange?->isSpotMarket() && (int) $allocation->leverage !== 1) {
                $blockers[] = 'Spot allocation must use 1x leverage.';
            }
        }

        // A filled Scale-In with incomplete SL/TP protection is not safe to
        // mutate just because its order row is no longer PREPARED/SUBMITTED.
        if (BotScaleInExecution::query()->where('bot_id', $bot->id)
            ->where('status', BotScaleInExecution::STATUS_FILLED)
            ->where(function ($query): void {
                $query->whereNull('protection_status')
                    ->orWhereNotIn('protection_status', [
                        BotScaleInExecution::PROTECTION_OK,
                        BotScaleInExecution::PROTECTION_APPLICATION_ONLY,
                    ]);
            })->exists()) {
            $blockers[] = 'A filled Scale-In has unresolved SL/TP protection.';
        }

        // Historical open positions cannot be safely assumed to belong to a
        // selected coin. Any unscoped row blocks ALL new manual actions.
        $audit = $this->positions->audit($bot);
        if ($audit['scope_review_required']) {
            $blockers[] = 'A legacy or mismatched open position requires manual ownership review.';
        }

        // Staged intents are durable and block new requests until explicitly
        // cancelled/reconciled; don't assume another coin is independent while
        // the legacy order engine still has bot-wide execution state.
        if (Schema::hasTable('bot_manual_coin_trade_intents') &&
            BotManualCoinTradeIntent::query()->where('bot_id', $bot->id)
            ->when($excludeIntentId !== null, fn ($query) => $query->where('id', '!=', $excludeIntentId))
            ->whereIn('status', BotManualCoinTradeIntent::UNRESOLVED_STATUSES)->exists()) {
            $blockers[] = 'An unresolved manual coin intent requires cancellation or reconciliation.';
        }

        // Legacy durable orders do not carry a reliable manual-coin symbol;
        // uncertainty at any bot target must be reconciled first.
        if (BotOrderExecution::query()->where('bot_id', $bot->id)
            ->whereIn('status', [
                BotOrderExecution::STATUS_PREPARED,
                BotOrderExecution::STATUS_SUBMITTED,
                BotOrderExecution::STATUS_EXCHANGE_FULFILLED,
                BotOrderExecution::STATUS_UNKNOWN,
            ])->exists()) {
            $blockers[] = 'An unfinished or uncertain order execution requires reconciliation.';
        }
        if (BotScaleInExecution::query()->where('bot_id', $bot->id)
            ->whereIn('status', [
                BotScaleInExecution::STATUS_PREPARED,
                BotScaleInExecution::STATUS_SUBMITTED,
                BotScaleInExecution::STATUS_UNKNOWN,
            ])->exists()) {
            $blockers[] = 'An unfinished or uncertain Scale-In requires reconciliation.';
        }

        return array_values(array_unique($blockers));
    }
}
