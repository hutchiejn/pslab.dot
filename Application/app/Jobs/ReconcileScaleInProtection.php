<?php

namespace App\Jobs;

use App\Models\BotScaleInExecution;
use App\Services\System\SystemOperationsMonitorService;
use App\Services\TradingBots\BotOrderExecutionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

class ReconcileScaleInProtection implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 20;
    public int $timeout = 75;
    public int $uniqueFor = 21600;
    public array $backoff = [30, 60, 120, 300, 600];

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
                'Scale-In protection recovery'
            );
        }

        if ($service->reconcileScaleInProtection($this->executionId)) {
            return;
        }

        $execution = $execution?->fresh() ?: BotScaleInExecution::query()->find($this->executionId);
        $message = trim((string) data_get($execution?->request_payload, 'protection_message', ''));
        $rateLimitDelay = $this->rateLimitDelaySeconds($message);

        if ($rateLimitDelay !== null) {
            $this->release($rateLimitDelay);

            return;
        }

        throw new RuntimeException(
            trim('Scale-In SL/TP protection is still degraded. ' . $message)
        );
    }

    protected function rateLimitDelaySeconds(string $message): ?int
    {
        if ($message === '') {
            return null;
        }

        if (preg_match('/banned until\s+(\d{13})/i', $message, $matches) === 1) {
            $banUntilSeconds = (int) ceil(((int) $matches[1]) / 1000);

            return max(60, min(259200, $banUntilSeconds - now()->timestamp + 15));
        }

        $normalized = strtolower($message);
        foreach (['too many requests', 'http 418', 'http 429', 'binance -1003'] as $needle) {
            if (str_contains($normalized, $needle)) {
                return 120;
            }
        }

        return null;
    }
}
