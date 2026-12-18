<?php

namespace App\Services\TradingBots;

use App\Models\BotScheduledAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BotScheduledActionExecutionService
{
    private BotScheduledActionHistoryService $history;

    public function __construct(
        private BotOrderExecutionService $orderExecutionService,
        ?BotScheduledActionHistoryService $history = null
    ) {
        $this->history = $history ?? app(BotScheduledActionHistoryService::class);
    }

    public function execute(int $scheduledActionId): array
    {
        $scheduledAction = $this->claimForExecution($scheduledActionId);

        if (!$scheduledAction) {
            return ['status' => 'ignored', 'message' => 'Scheduled action is no longer pending for execution.'];
        }

        try {
            $scheduledAction->load(['bot.activePosition', 'bot.exchangeApiKey.exchange']);
            $bot = $scheduledAction->bot;

            if (!$bot) {
                return $this->finish($scheduledAction, BotScheduledAction::STATUS_SKIPPED, 'The bot no longer exists.');
            }

            if (is_array($scheduledAction->target_ids) && $scheduledAction->target_ids !== []) {
                $result = app(BotScheduledActionTargetExecutionService::class)->execute($scheduledAction, $bot);
            } elseif ($bot->executionTargets()->count() > 1 || ($bot->executionTargets()->exists() && !$bot->enabledExecutionTargets()->exists())) {
                // Fail-closed for pre-migration multi-exchange instructions that captured
                // only a single position. They must be re-created with scoped bindings.
                return $this->finish($scheduledAction, BotScheduledAction::STATUS_SKIPPED,
                    'Legacy scheduled action has no execution-target scope. Cancel/recreate it to prevent a partial multi-exchange trade.');
            } elseif ($scheduledAction->action === BotScheduledAction::ACTION_OPEN
                && !in_array(data_get($scheduledAction->execution_result, 'status'), ['pending', 'success'], true)
                && !app(BotScheduledActionEligibilityService::class)->forBot($bot)['can_open']) {
                // Legacy one-account schedules must obey the same bot-wide flat gate.
                return $this->finish($scheduledAction, BotScheduledAction::STATUS_SKIPPED,
                    'Scheduled OPEN skipped: a bot position or exchange operation is still open or pending.');
            } elseif ($scheduledAction->action === BotScheduledAction::ACTION_CLOSE) {
                $trackedPositionId = $scheduledAction->bot_position_id ? (int) $scheduledAction->bot_position_id : null;
                $activePositionId = $bot->activePosition?->id ? (int) $bot->activePosition->id : null;

                if (!$trackedPositionId) {
                    return $this->finish(
                        $scheduledAction,
                        BotScheduledAction::STATUS_SKIPPED,
                        'The position selected when this scheduled close triggered is no longer available.'
                    );
                }

                if ($activePositionId !== null && $activePositionId !== $trackedPositionId) {
                    return $this->finish(
                        $scheduledAction,
                        BotScheduledAction::STATUS_SKIPPED,
                        'The position selected when this scheduled close triggered is no longer open.'
                    );
                }

                $result = $this->orderExecutionService->executeScheduledClose(
                    $bot,
                    $trackedPositionId,
                    $scheduledAction->id
                );
            } else {
                $result = $scheduledAction->sl_tp_config !== null
                    ? $this->orderExecutionService->executeScheduledOpen(
                        $bot,
                        (string) $scheduledAction->position_type,
                        $scheduledAction->sl_tp_config,
                        $scheduledAction->id
                    )
                    : $this->orderExecutionService->executeScheduledOpen(
                        $bot,
                        (string) $scheduledAction->position_type,
                        null,
                        $scheduledAction->id
                    );
            }

            if (($result['status'] ?? null) === 'success') {
                if ($scheduledAction->action === BotScheduledAction::ACTION_OPEN
                    && !empty($result['bot_position_id'])) {
                    $scheduledAction->bot_position_id = (int) $result['bot_position_id'];
                    $scheduledAction->save();
                }

                return $this->finish(
                    $scheduledAction,
                    BotScheduledAction::STATUS_EXECUTED,
                    null,
                    $result
                );
            }

            if ($this->isRetryableResult($result)) {
                $scheduledAction->update([
                    'status' => BotScheduledAction::STATUS_PENDING,
                    'queued_at' => null,
                    'failure_message' => (string) ($result['message'] ?? 'Execution is temporarily busy.'),
                    'execution_result' => $result,
                ]);

                return $result;
            }

            $terminalStatus = ($result['status'] ?? null) === 'ignored'
                ? BotScheduledAction::STATUS_SKIPPED
                : BotScheduledAction::STATUS_FAILED;

            return $this->finish(
                $scheduledAction,
                $terminalStatus,
                (string) ($result['message'] ?? 'Scheduled action execution failed.'),
                $result
            );
        } catch (\Throwable $e) {
            Log::error('Scheduled bot action execution threw an exception.', [
                'scheduled_action_id' => $scheduledAction->id,
                'bot_id' => $scheduledAction->bot_id,
                'message' => $e->getMessage(),
            ]);

            $this->finish(
                $scheduledAction,
                BotScheduledAction::STATUS_FAILED,
                'Scheduled action execution failed unexpectedly. Review the bot and exchange logs before scheduling another action.',
                (array) $scheduledAction->fresh()->execution_result
            );

            throw $e;
        }
    }

    protected function claimForExecution(int $scheduledActionId): ?BotScheduledAction
    {
        return DB::transaction(function () use ($scheduledActionId) {
            $scheduledAction = BotScheduledAction::query()
                ->lockForUpdate()
                ->find($scheduledActionId);

            if (!$scheduledAction
                || $scheduledAction->status !== BotScheduledAction::STATUS_PENDING
                || !$scheduledAction->triggered_at) {
                return null;
            }

            $scheduledAction->update([
                'status' => BotScheduledAction::STATUS_EXECUTING,
                'attempt_count' => (int) $scheduledAction->attempt_count + 1,
                'last_attempt_at' => now(),
                'failure_message' => null,
            ]);

            return $scheduledAction->fresh();
        });
    }

    protected function finish(
        BotScheduledAction $scheduledAction,
        string $status,
        ?string $message,
        ?array $result = null
    ): array {
        $scheduledAction->update([
            'status' => $status,
            'executed_at' => $status === BotScheduledAction::STATUS_EXECUTED ? now() : null,
            'queued_at' => null,
            'failure_message' => $message,
            'execution_result' => $result,
        ]);

        if (in_array($status, [
            BotScheduledAction::STATUS_FAILED,
            BotScheduledAction::STATUS_SKIPPED,
        ], true)) {
            $this->history->record($scheduledAction, $status);
        }

        return $result ?? [
            'status' => $status === BotScheduledAction::STATUS_SKIPPED ? 'ignored' : $status,
            'message' => $message ?? 'Scheduled action completed.',
        ];
    }

    protected function isRetryableResult(array $result): bool
    {
        if (($result['status'] ?? null) === 'pending') {
            return true;
        }

        if (($result['status'] ?? null) !== 'ignored') {
            return false;
        }

        $message = strtolower((string) ($result['message'] ?? ''));

        return str_contains($message, 'another order is already being processed')
            || str_contains($message, 'cooldown active after close');
    }
}
