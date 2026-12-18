<?php

namespace App\Jobs;

use App\Models\Bot;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSlTpService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessSymbolBotsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 300;

    public function __construct(
        public string $exchange,
        public string $symbol,
        public array $botIds,
    ) {
    }

    public function handle(
        BotSlTpService $slTpService,
        BotMarketPriceService $priceService,
        BotOrderExecutionService $orderExecutionService
    ): void
    {
        $bots = Bot::with(['activePosition', 'parentBot', 'exchangeApiKey.exchange'])
            ->whereIn('id', $this->botIds)
            ->where('status', true)
            ->where('is_child_bot', false)
            ->needsSlTpEvaluation()
            ->get();

        foreach ($bots as $bot) {
            if (!$bot->activePosition) {
                continue;
            }

            $positionState = $orderExecutionService
                ->reconcileAuthoritativeOpenPosition($bot);

            if (($positionState['status'] ?? null) !== 'open') {
                continue;
            }

            $currentPrice = $priceService->cachedPriceForBot($bot);

            if (!$currentPrice) {
                continue;
            }

            $triggered = $slTpService->evaluateSlTpWithPrice($bot, $currentPrice);

            if ($triggered) {
                $childBots = Bot::with('activePosition')
                    ->where('parent_bot_id', $bot->id)
                    ->where('status', true)
                    ->get();

                foreach ($childBots as $child) {
                    EvaluateChildBotSlTp::dispatch($child->id)
                        ->onConnection('database')
                        ->onQueue('bot-copy');
                }
            }
        }
    }
}
