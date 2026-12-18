<?php

namespace App\Console\Commands;

use App\Models\BotScheduledAction;
use App\Services\TradingBots\BotScheduledActionExecutionService;
use App\Services\TradingBots\BotScheduledActionTriggerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class QueueBotScheduledActions extends Command
{
    protected $signature = 'bots:queue-scheduled-actions';
    protected $description = 'Evaluate and execute one-time bot scheduled actions directly from the Laravel scheduler';

    public function handle(
        BotScheduledActionTriggerService $triggerService,
        BotScheduledActionExecutionService $executionService
    ): int {
        $actionIds = $triggerService->executableActionIds();

        $processed = 0;
        $executed = 0;
        $skipped = 0;
        $failed = 0;
        $deferred = 0;

        foreach ($actionIds as $actionId) {
            try {
                $executionService->execute($actionId);
                $processed++;
            } catch (\Throwable $e) {
                $processed++;
                $failed++;

                Log::error('Unable to execute scheduled bot action from scheduler.', [
                    'scheduled_action_id' => $actionId,
                    'message' => $e->getMessage(),
                ]);

                continue;
            }

            $status = BotScheduledAction::query()
                ->whereKey($actionId)
                ->value('status');

            match ($status) {
                BotScheduledAction::STATUS_EXECUTED => $executed++,
                BotScheduledAction::STATUS_SKIPPED => $skipped++,
                BotScheduledAction::STATUS_FAILED => $failed++,
                BotScheduledAction::STATUS_PENDING => $deferred++,
                default => $deferred++,
            };
        }

        $this->info(
            "Processed {$processed} scheduled bot action(s): "
            . "{$executed} executed, {$skipped} skipped, {$failed} failed, {$deferred} deferred."
        );

        return self::SUCCESS;
    }
}