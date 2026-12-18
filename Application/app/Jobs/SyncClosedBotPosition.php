<?php

namespace App\Jobs;

use App\Jobs\Concerns\RejectsUnverifiedIsolationQueue;

use App\Models\BotPosition;
use App\Services\System\SystemOperationsMonitorService;
use App\Services\TradingBots\BotPositionCloseSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncClosedBotPosition implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use RejectsUnverifiedIsolationQueue;

    public int $tries = 4;
    public int $timeout = 120;

    public function __construct(public int $positionId)
    {
    }

    public function handle(BotPositionCloseSyncService $syncService): void
    {
        $this->rejectUnverifiedIsolationQueue();

        $operations = app(SystemOperationsMonitorService::class);
        $position = BotPosition::query()->with('bot')->find($this->positionId);

        if (!$position) {
            return;
        }

        if ($position->bot) {
            $operations->tagCurrentQueueRun(
                $this->job,
                (int) $position->bot->user_id,
                (int) $position->bot_id,
                'Position close synchronization'
            );
        }

        $result = $syncService->sync($position);

        if (in_array($result, ['pending', 'retry'], true)) {
            $attempt = $this->attempts();
            $delay = $this->retryDelaySeconds($position, $attempt);

            if ($delay !== null) {
                $this->release($delay);

                return;
            }

            $syncService->sync($position->fresh() ?: $position, true);
        }
    }

    protected function retryDelaySeconds(BotPosition $position, int $attempt): ?int
    {
        $retryAtSeconds = [
            1 => 10,
            2 => 600,
            3 => 1800,
        ][$attempt] ?? null;

        if ($retryAtSeconds === null) {
            return null;
        }

        $closeRequestedAt = $position->close_requested_at ?: now();
        $retryAt = $closeRequestedAt->copy()->addSeconds($retryAtSeconds);

        return max(1, $retryAt->getTimestamp() - now()->getTimestamp());
    }
}
