<?php

namespace App\Console\Commands;

use App\Jobs\EvaluateChildBotSlTp;
use App\Models\Bot;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSlTpService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class EvaluateBotSlTp extends Command
{
    protected $signature = 'bots:evaluate-sl-tp';
    protected $description = 'Evaluate and execute stop-loss and take-profit orders for active bots';

    public function handle(
        BotSlTpService $slTpService,
        BotOrderExecutionService $orderExecutionService
    ): int
    {
        $parentBots = Bot::with('activePosition')
            ->where('status', true)
            ->where('is_child_bot', false)
            ->needsSlTpEvaluation()
            ->get();

        $count = 0;

        foreach ($parentBots as $bot) {
            try {
                $positionState = $orderExecutionService
                    ->reconcileAuthoritativeOpenPosition($bot);

                if (($positionState['status'] ?? null) !== 'open') {
                    continue;
                }

                $result = $slTpService->evaluateSlTp($bot);

                if ($result) {
                    $count++;
                    $this->info("SL/TP triggered for bot ID {$bot->id}: {$bot->name}");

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
            } catch (\Throwable $e) {
                Log::error("EvaluateBotSlTp: Failed for bot ID {$bot->id}: {$e->getMessage()}", [
                    'bot_id' => $bot->id,
                    'exception' => $e,
                ]);
                $this->error("Error evaluating bot ID {$bot->id}: {$e->getMessage()}");
            }
        }

        $this->info("Evaluated SL/TP for {$parentBots->count()} parent bots. Triggered: {$count}.");

        return self::SUCCESS;
    }
}
