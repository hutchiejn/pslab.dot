<?php

namespace App\Console\Commands;

use App\Jobs\ProcessSymbolBotsJob;
use App\Models\Bot;
use App\Services\TradingBots\BotMarketPriceService;
use Illuminate\Console\Command;

class QueueSymbolSlTpEvaluation extends Command
{
    protected $signature = 'bots:queue-sl-tp';
    protected $description = 'Group active SL/TP bots by exchange market identity and dispatch processing jobs';

    public function handle(BotMarketPriceService $priceService): int
    {
        $bots = Bot::with(['activePosition', 'exchangeApiKey.exchange'])
            ->where('status', true)
            ->where('is_child_bot', false)
            ->needsSlTpEvaluation()
            ->get()
            ->filter(fn (Bot $bot) => $bot->activePosition && $bot->exchangeApiKey);

        $symbolGroups = $bots->groupBy(fn (Bot $bot) => $priceService->identityKey($bot));

        $dispatched = 0;

        foreach ($symbolGroups as $group) {
            /** @var Bot $firstBot */
            $firstBot = $group->first();
            $identity = $priceService->identityForBot($firstBot);
            $botIds = $group->pluck('id')->values()->all();

            // Keep the established job signature for queued-job deployment compatibility.
            ProcessSymbolBotsJob::dispatch($identity['exchange'], $identity['symbol'], $botIds)
                ->onConnection('database')
                ->onQueue('default');

            $dispatched++;
        }

        $this->info("Dispatched {$dispatched} market jobs for " . $bots->count() . ' eligible bots.');

        return self::SUCCESS;
    }
}
