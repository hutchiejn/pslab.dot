<?php

namespace App\Jobs;

use App\Models\BotScheduledAction;
use App\Services\System\SystemOperationsMonitorService;
use App\Services\TradingBots\BotScheduledActionExecutionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ExecuteBotScheduledAction implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 300;

    public function __construct(public int $scheduledActionId)
    {
    }

    public function handle(BotScheduledActionExecutionService $executionService): void
    {
        $operations = app(SystemOperationsMonitorService::class);
        $action = BotScheduledAction::query()->with('bot:id,user_id')->find($this->scheduledActionId);

        if ($action?->bot) {
            $operations->tagCurrentQueueRun(
                $this->job,
                (int) $action->bot->user_id,
                (int) $action->bot_id,
                ucfirst((string) $action->action) . ' scheduled action'
            );
        }

        $executionService->execute($this->scheduledActionId);
    }
}
