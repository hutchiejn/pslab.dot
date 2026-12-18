<?php

namespace App\Jobs;

use App\Models\BotWebhookEvent;
use App\Services\System\SystemOperationsMonitorService;
use App\Services\TradingBots\BotWebhookService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessBotWebhookEvent implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 20;
    public int $timeout = 120;

    /**
     * @var array<int>
     */
    public array $backoff = [2, 5, 10, 15, 20, 30];

    public function __construct(public int $eventId)
    {
    }

    public function handle(BotWebhookService $webhookService): void
    {
        $operations = app(SystemOperationsMonitorService::class);
        $event = BotWebhookEvent::query()->with('bot:id,user_id')->find($this->eventId);

        if ($event?->bot) {
            $operations->tagCurrentQueueRun(
                $this->job,
                (int) $event->bot->user_id,
                (int) $event->bot_id,
                'Webhook processing'
            );
        }

        $result = $webhookService->processQueuedEvent($this->eventId);

        if (in_array($result, ['locked', 'pending'], true)) {
            $this->release($result === 'locked' ? 2 : 5);
        }
    }

    public function failed(?\Throwable $exception): void
    {
        app(BotWebhookService::class)->failQueuedEvent($this->eventId);
    }
}
