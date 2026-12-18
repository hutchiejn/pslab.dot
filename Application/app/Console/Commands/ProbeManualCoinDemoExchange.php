<?php

namespace App\Console\Commands;

use App\Models\BotManualCoinTradeIntent;
use App\Services\TradingBots\BotManualCoinDemoExchangeProbeService;
use Illuminate\Console\Command;

/** Explicit operator-only DEMO GET inspection; never a queue worker. */
final class ProbeManualCoinDemoExchange extends Command
{
    protected $signature = 'bots:probe-manual-coin-demo
        {intent_id : Existing staged manual coin trade intent ID}
        {--query-demo-exchange : Allow read-only signed GET requests to an approved TESTNET endpoint}';

    protected $description = 'Inspect a Binance Futures TESTNET manual coin intent without sending orders or writing records.';

    public function handle(BotManualCoinDemoExchangeProbeService $service): int
    {
        $id = filter_var($this->argument('intent_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $intent = $id ? BotManualCoinTradeIntent::query()->find($id) : null;
        if (!$intent) {
            $this->error('Valid staged manual coin intent not found.');
            return self::FAILURE;
        }
        $report = $service->inspect($intent, (bool) $this->option('query-demo-exchange'));
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $this->warn('READ ONLY: This cannot submit a trade, confirm a fill, or authorize a retry.');
        // Diagnostic failure is intentional when any safety prerequisite is absent.
        return $report['blockers'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
