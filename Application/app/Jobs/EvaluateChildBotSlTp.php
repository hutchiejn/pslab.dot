<?php

namespace App\Jobs;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Services\System\SystemOperationsMonitorService;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\BotOrderExecutionService;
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

    public function __construct(public int $botId, public ?int $executionTargetId = null)
    {
    }

    public function handle(
        BotSlTpService $slTpService,
        BotOrderExecutionService $orderExecutionService,
        ?BotMarketPriceService $priceService = null
    ): void
    {
        $operations = app(SystemOperationsMonitorService::class);
        $bot = Bot::with(['activePosition', 'parentBot', 'exchangeApiKey', 'symbolRecord.exchange'])
            ->find($this->botId);

        if ($bot && $this->executionTargetId) {
            $target = BotExecutionTarget::with('exchangeApiKey.exchange')
                ->where('bot_id', $bot->id)
                ->find($this->executionTargetId);
            $bot = $target ? $bot->forExecutionTarget($target) : null;
        }

        if (!$bot || !$bot->is_child_bot || !$bot->activePosition) {
            return;
        }

        $operations->tagCurrentQueueRun(
            $this->job,
            (int) $bot->user_id,
            (int) $bot->id,
            'Copy bot SL/TP evaluation'
        );

        $position = $bot->activePosition;
        $positionState = $orderExecutionService
            ->reconcileAuthoritativeOpenPosition($bot, (int) $position->id);

        if (($positionState['status'] ?? null) !== 'open') {
            return;
        }

        if (!$bot->parentBot
            || !$slTpService->hasEffectiveConfiguration($bot->parentBot, $position)
        ) {
            return;
        }

        $currentPrice = $priceService?->cachedPriceForBot($bot);

        if ($currentPrice) {
            $slTpService->evaluateSlTpWithPrice($bot, $currentPrice);

            return;
        }

        // Retain fixed-USDT evaluation when the shared market cache is unavailable.
        $slTpService->evaluateSlTp($bot);
    }
}
