<?php

namespace App\Jobs;

use App\Models\BotScaleInExecution;
use App\Services\System\SystemOperationsMonitorService;
use App\Services\TradingBots\BotOrderExecutionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ReconcilePendingScaleIn implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;
    public int $timeout = 75;
    public int $uniqueFor = 120;

    public function __construct(public int $executionId)
    {
    }

    public function uniqueId(): string
    {
        return (string) $this->executionId;
    }

    public function handle(BotOrderExecutionService $service): void
    {
        $operations = app(SystemOperationsMonitorService::class);
        $execution = BotScaleInExecution::query()->with('bot:id,user_id')->find($this->executionId);

        if ($execution?->bot) {
            $operations->tagCurrentQueueRun(
                $this->job,
                (int) $execution->bot->user_id,
                (int) $execution->bot_id,
                'Scale-In reconciliation'
            );
        }

        // One read-only reconciliation attempt per scheduler pass. If the
        // exchange is still eventually consistent, the next minute retries.
        $service->reconcilePendingScaleIn($this->executionId);
    }
}
