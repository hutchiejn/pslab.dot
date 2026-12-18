<?php

namespace App\Jobs;

use App\Models\Bot;
use App\Services\System\SystemOperationsMonitorService;
use App\Services\TradingBots\BotSlTpService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class EvaluateChildBotSlTp implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 120;

    public function __construct(public int $botId)
    {
    }

    public function handle(BotSlTpService $slTpService): void
    {
        $operations = app(SystemOperationsMonitorService::class);
        $bot = Bot::with(['activePosition', 'parentBot', 'exchangeApiKey', 'symbolRecord.exchange'])
            ->find($this->botId);

        if (!$bot || !$bot->is_child_bot) {
            return;
        }

        $operations->tagCurrentQueueRun(
            $this->job,
            (int) $bot->user_id,
            (int) $bot->id,
            'Copy bot SL/TP evaluation'
        );

        $slTpService->evaluateSlTp($bot);
    }
}
