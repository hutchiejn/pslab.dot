<?php

namespace App\Services\TradingBots;

use App\Models\BotScheduledAction;
use Illuminate\Support\Facades\Log;

class BotScheduledActionTriggerService
{
    private const REQUEUE_AFTER_MINUTES = 5;
    private const MAX_BATCH = 500;

    private BotScheduledActionHistoryService $history;

    public function __construct(
        private BotMarketPriceService $priceService,
        ?BotScheduledActionHistoryService $history = null
    ) {
        $this->history = $history ?? app(BotScheduledActionHistoryService::class);
    }

    /**
     * Return triggered pending actions for direct scheduler execution.
     *
     * The execution service performs the authoritative pending -> executing
     * database lock/transition, so an old queued_at marker must not prevent
     * the scheduler from recovering and executing a previously queued action.
     */
    public function executableActionIds(): array
    {
        $this->refreshTriggerState();

        return BotScheduledAction::query()
            ->pending()
            ->whereNotNull('triggered_at')
            ->orderBy('id')
            ->limit(self::MAX_BATCH)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Backward-compatible queue claim path retained for any already-deployed
     * code that may still call it. Scheduled Actions no longer require this
     * path when invoked by Laravel Scheduler.
     */
    public function claimQueueableActionIds(): array
    {
        $this->refreshTriggerState();

        $candidateIds = BotScheduledAction::query()
            ->pending()
            ->whereNotNull('triggered_at')
            ->where(function ($query) {
                $query->whereNull('queued_at')
                    ->orWhere('queued_at', '<=', now()->subMinutes(self::REQUEUE_AFTER_MINUTES));
            })
            ->orderBy('id')
            ->limit(self::MAX_BATCH)
            ->pluck('id');

        $claimed = [];

        foreach ($candidateIds as $id) {
            $updated = BotScheduledAction::query()
                ->whereKey($id)
                ->where('status', BotScheduledAction::STATUS_PENDING)
                ->whereNotNull('triggered_at')
                ->where(function ($query) {
                    $query->whereNull('queued_at')
                        ->orWhere('queued_at', '<=', now()->subMinutes(self::REQUEUE_AFTER_MINUTES));
                })
                ->update(['queued_at' => now()]);

            if ($updated === 1) {
                $claimed[] = (int) $id;
            }
        }

        return $claimed;
    }

    public function releaseQueueClaim(int $scheduledActionId): void
    {
        BotScheduledAction::query()
            ->whereKey($scheduledActionId)
            ->where('status', BotScheduledAction::STATUS_PENDING)
            ->update(['queued_at' => null]);
    }

    protected function refreshTriggerState(): void
    {
        $this->skipCloseActionsWhoseTrackedPositionEnded();
        $this->markDueDatetimeActions();
        $this->markReachedPriceActions();
    }

    protected function markDueDatetimeActions(): void
    {
        BotScheduledAction::query()
            ->with(['bot.activePosition'])
            ->pending()
            ->where('trigger_type', BotScheduledAction::TRIGGER_DATETIME)
            ->whereNull('triggered_at')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->orderBy('id')
            ->limit(self::MAX_BATCH)
            ->get()
            ->each(fn (BotScheduledAction $scheduledAction) => $this->latchTriggeredAction($scheduledAction));
    }

    protected function markReachedPriceActions(): void
    {
        BotScheduledAction::query()
            ->with(['bot.exchangeApiKey.exchange', 'bot.activePosition'])
            ->pending()
            ->whereIn('trigger_type', BotScheduledAction::PRICE_TRIGGER_TYPES)
            ->whereNull('triggered_at')
            ->orderBy('id')
            ->limit(self::MAX_BATCH)
            ->get()
            ->each(function (BotScheduledAction $scheduledAction) {
                $bot = $scheduledAction->bot;

                if (!$bot) {
                    return;
                }

                try {
                    $currentPrice = $this->priceService->cachedPriceForBot($bot);
                } catch (\Throwable $e) {
                    Log::warning('Scheduled action price identity could not be resolved.', [
                        'scheduled_action_id' => $scheduledAction->id,
                        'bot_id' => $scheduledAction->bot_id,
                        'message' => $e->getMessage(),
                    ]);
                    return;
                }

                if (!$currentPrice || !$this->hasReachedPrice($scheduledAction, $currentPrice)) {
                    return;
                }

                $this->latchTriggeredAction($scheduledAction);
            });
    }

    protected function latchTriggeredAction(BotScheduledAction $scheduledAction): void
    {
        $updates = [
            'triggered_at' => now(),
            'queued_at' => null,
        ];

        $query = BotScheduledAction::query()
            ->whereKey($scheduledAction->id)
            ->where('status', BotScheduledAction::STATUS_PENDING)
            ->whereNull('triggered_at');

        if ($scheduledAction->action === BotScheduledAction::ACTION_CLOSE) {
            if (is_array($scheduledAction->target_ids) && $scheduledAction->target_ids !== []) {
                $bindings = (array) $scheduledAction->target_position_bindings;
                // A non-null binding is immutable: new schedules bind at creation, never at trigger.
                // A null binding from an old schedule is intentionally not backfilled.
                if (!collect($bindings)->contains(fn ($id) => (int) $id > 0)) {
                    $updated = $query->update([
                        'status' => BotScheduledAction::STATUS_SKIPPED,
                        'failure_message' => 'No scoped exchange account had an eligible open position when this close triggered.',
                        'queued_at' => null,
                    ]);
                    if ($updated === 1) $this->history->record($scheduledAction, 'skipped');
                    return;
                }
                $updates['target_position_bindings'] = $bindings;
                if ($query->update($updates) === 1) {
                    $scheduledAction->forceFill($updates);
                    $this->history->record($scheduledAction, 'triggered');
                }
                return;
            }

            $positionId = $this->closePositionIdAtTrigger($scheduledAction);

            if (!$positionId) {
                $updated = $query->update([
                    'status' => BotScheduledAction::STATUS_SKIPPED,
                    'failure_message' => $scheduledAction->bot_position_id
                        ? 'The position this scheduled close was created for is no longer open.'
                        : 'No position was open when the scheduled close trigger was reached.',
                    'queued_at' => null,
                ]);

                if ($updated === 1) {
                    $this->history->record($scheduledAction, 'skipped');
                }

                return;
            }

            if ($scheduledAction->bot_position_id === null) {
                $query->whereNull('bot_position_id');
                $updates['bot_position_id'] = $positionId;
            } else {
                $query->where('bot_position_id', (int) $scheduledAction->bot_position_id);
            }
        }

        if ($query->update($updates) === 1) {
            $scheduledAction->forceFill($updates);
            $this->history->record($scheduledAction, 'triggered');
        }
    }

    protected function closePositionIdAtTrigger(BotScheduledAction $scheduledAction): ?int
    {
        $activePositionId = $scheduledAction->bot?->activePosition?->id;

        if (!$activePositionId) {
            return null;
        }

        if ($scheduledAction->bot_position_id !== null
            && (int) $scheduledAction->bot_position_id !== (int) $activePositionId) {
            return null;
        }

        return (int) $activePositionId;
    }

    protected function skipCloseActionsWhoseTrackedPositionEnded(): void
    {
        BotScheduledAction::query()
            ->with(['bot.activePosition'])
            ->pending()
            ->where('action', BotScheduledAction::ACTION_CLOSE)
            ->whereNotNull('bot_position_id')
            ->whereNull('triggered_at')
            ->orderBy('id')
            ->limit(self::MAX_BATCH)
            ->get()
            ->each(function (BotScheduledAction $scheduledAction) {
                if (is_array($scheduledAction->target_ids) && $scheduledAction->target_ids !== []) return;
                $activePositionId = $scheduledAction->bot?->activePosition?->id;

                if ((int) $activePositionId === (int) $scheduledAction->bot_position_id) {
                    return;
                }

                $updated = BotScheduledAction::query()
                    ->whereKey($scheduledAction->id)
                    ->where('status', BotScheduledAction::STATUS_PENDING)
                    ->whereNull('triggered_at')
                    ->update([
                        'status' => BotScheduledAction::STATUS_SKIPPED,
                        'failure_message' => 'The position this close action was created for is no longer open.',
                        'queued_at' => null,
                    ]);

                if ($updated === 1) {
                    $this->history->record($scheduledAction, 'skipped');
                }
            });
    }

    protected function hasReachedPrice(BotScheduledAction $scheduledAction, float $currentPrice): bool
    {
        $target = (float) $scheduledAction->target_price;

        if ($target <= 0) {
            return false;
        }

        return match ($scheduledAction->price_condition) {
            BotScheduledAction::PRICE_CONDITION_GTE => $currentPrice >= $target,
            BotScheduledAction::PRICE_CONDITION_LTE => $currentPrice <= $target,
            default => false,
        };
    }
}
