<?php

namespace App\Console\Commands;

use App\Jobs\EvaluateChildBotSlTp;
use App\Jobs\ProcessSymbolBotsJob;
use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\SlTpIsolatedEvaluationDispatch;
use DomainException;
use Illuminate\Console\Command;

class QueueSymbolSlTpEvaluation extends Command
{
    protected $signature = 'bots:queue-sl-tp {--isolation-run= : Explicit authorized TESTNET monitoring run ID}';
    protected $description = 'Queue authoritative reconciliation and configured SL/TP evaluation for active bot positions';

    public function handle(BotMarketPriceService $priceService): int
    {
        // Explicitly scoped dispatch must never fall through to the global
        // production bot selection or child/copy dispatch branch.
        if ($this->option('isolation-run') !== null) {
            $runId = $this->option('isolation-run');
            if (!is_string($runId) || trim($runId) === '') {
                throw new DomainException('An isolated SL/TP run ID is required.');
            }
            $dispatched = app(SlTpIsolatedEvaluationDispatch::class)->dispatch($runId);
            $this->info("Dispatched {$dispatched} authenticated TESTNET evaluation jobs.");

            return self::SUCCESS;
        }

        $targets = BotExecutionTarget::with(['bot', 'exchangeApiKey.exchange', 'activePosition'])
            ->where('enabled', true)
            ->whereHas('bot', fn ($query) => $query->where('status', true)->where('is_child_bot', false))
            ->whereHas('activePosition')
            ->get();
        $bots = $targets->map(fn (BotExecutionTarget $target) => $target->bot->forExecutionTarget($target));
        $bots = $bots->concat(
            Bot::with(['activePosition', 'exchangeApiKey.exchange'])
                ->where('status', true)
                ->where('is_child_bot', false)
                ->whereDoesntHave('executionTargets')
                ->whereHas('activePosition')
                ->get()
        );

        $symbolGroups = $bots->groupBy(fn (Bot $bot) => $priceService->identityKey($bot));

        $dispatched = 0;

        foreach ($symbolGroups as $group) {
            /** @var Bot $firstBot */
            $firstBot = $group->first();
            $identity = $priceService->identityForBot($firstBot);
            $botIds = $group->pluck('id')->values()->all();
            $targetIds = $group->map(fn (Bot $bot) => $bot->executionTargetId())->filter()->values()->all();

            // Keep the established job signature for queued-job deployment compatibility.
            ProcessSymbolBotsJob::dispatch($identity['exchange'], $identity['symbol'], $botIds, $targetIds)
                ->onConnection('database')
                ->onQueue('default');

            $dispatched++;
        }

        $childTargets = BotExecutionTarget::query()
            ->where('enabled', true)
            ->whereHas('bot', fn ($query) => $query->where('status', true)->where('is_child_bot', true))
            ->whereHas('activePosition')
            ->get();

        foreach ($childTargets as $target) {
            EvaluateChildBotSlTp::dispatch($target->bot_id, $target->id)
                ->onConnection('database')
                ->onQueue('bot-copy');
        }

        $legacyChildren = Bot::query()
            ->where('status', true)
            ->where('is_child_bot', true)
            ->whereDoesntHave('executionTargets')
            ->whereHas('activePosition')
            ->get();

        foreach ($legacyChildren as $child) {
            EvaluateChildBotSlTp::dispatch($child->id)
                ->onConnection('database')
                ->onQueue('bot-copy');
        }

        $this->info("Dispatched {$dispatched} market jobs for " . $bots->count() . ' eligible bots.');
        $this->info('Dispatched ' . ($childTargets->count() + $legacyChildren->count()) . ' child reconciliation jobs.');

        return self::SUCCESS;
    }
}
