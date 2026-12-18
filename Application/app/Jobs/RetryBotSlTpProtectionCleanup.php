<?php

namespace App\Jobs;

use App\Jobs\Concerns\RejectsUnverifiedIsolationQueue;

use App\Models\BotPosition;
use App\Services\TradingBots\BotSlTpService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

class RetryBotSlTpProtectionCleanup implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, RejectsUnverifiedIsolationQueue;

    public int $tries = 20;
    public int $timeout = 75;
    public int $uniqueFor = 21600;
    public array $backoff = [30, 60, 120, 300, 600];

    public function __construct(public int $positionId)
    {
    }

    public function uniqueId(): string
    {
        return (string) $this->positionId;
    }

    public function handle(BotSlTpService $service): void
    {
        $this->rejectUnverifiedIsolationQueue();

        $position = BotPosition::query()
            ->with(['bot.exchangeApiKey.exchange', 'executionTarget.exchangeApiKey.exchange'])
            ->find($this->positionId);

        if (!$position || $position->native_protection === null || !$position->bot) {
            return;
        }

        $bot = $position->executionTarget
            ? $position->bot->forExecutionTarget($position->executionTarget)
            : $position->bot;
        $result = $service->cancelSlTpOrders($bot, $position);

        if (($result['ok'] ?? false) === true) {
            return;
        }

        throw new RuntimeException(
            (string) ($result['message'] ?? 'Tracked SL/TP protection cleanup is still pending.')
        );
    }
}
