<?php

namespace App\Console\Commands;

use App\Jobs\EvaluateChildBotSlTp;
use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSlTpService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class EvaluateBotSlTp extends Command
{
    protected $signature = 'bots:evaluate-sl-tp';
    protected $description = 'Reconcile active bot positions and evaluate configured stop-loss and take-profit rules';

    public function handle(
        BotSlTpService $slTpService,
        BotOrderExecutionService $orderExecutionService
    ): int
    {
        $parentBots = BotExecutionTarget::with(['bot', 'exchangeApiKey.exchange'])
            ->where('enabled', true)
            ->whereHas('bot', fn ($query) => $query->where('status', true)->where('is_child_bot', false))
            ->whereHas('activePosition')
            ->get()
            ->map(fn (BotExecutionTarget $target) => $target->bot->forExecutionTarget($target))
            ->concat(
                Bot::with('activePosition')
                    ->where('status', true)
                    ->where('is_child_bot', false)
                    ->whereDoesntHave('executionTargets')
                    ->whereHas('activePosition')
                    ->get()
            );

        $count = 0;
        $triggeredParentBotIds = [];

        foreach ($parentBots as $bot) {
            try {
                $position = $bot->activePosition;

                if (!$position) {
                    continue;
                }

                $positionState = $orderExecutionService
                    ->reconcileAuthoritativeOpenPosition($bot, (int) $position->id);

                if (($positionState['status'] ?? null) !== 'open') {
                    continue;
                }

                if (!$slTpService->hasEffectiveConfiguration($bot, $position)) {
                    continue;
                }

                $result = $slTpService->evaluateSlTp($bot);

                if ($result) {
                    $count++;
                    $this->info("SL/TP triggered for bot ID {$bot->id}: {$bot->name}");
                    $triggeredParentBotIds[(int) $bot->id] = true;
                }
            } catch (\Throwable $e) {
                Log::error("EvaluateBotSlTp: Failed for bot ID {$bot->id}: {$e->getMessage()}", [
                    'bot_id' => $bot->id,
                    'exception' => $e,
                ]);
                $this->error("Error evaluating bot ID {$bot->id}: {$e->getMessage()}");
            }
        }

        foreach (array_keys($triggeredParentBotIds) as $parentBotId) {
            $childBots = Bot::query()
                ->where('parent_bot_id', $parentBotId)
                ->where('status', true)
                ->get();

            foreach ($childBots as $child) {
                $targets = $child->enabledExecutionTargets()->whereHas('activePosition')->get();

                foreach ($targets as $target) {
                    EvaluateChildBotSlTp::dispatch($child->id, $target->id)
                        ->onConnection('database')
                        ->onQueue('bot-copy');
                }

                if ($targets->isEmpty()) {
                    EvaluateChildBotSlTp::dispatch($child->id)
                        ->onConnection('database')
                        ->onQueue('bot-copy');
                }
            }
        }

        $this->info("Evaluated SL/TP for {$parentBots->count()} parent bots. Triggered: {$count}.");

        return self::SUCCESS;
    }
}
