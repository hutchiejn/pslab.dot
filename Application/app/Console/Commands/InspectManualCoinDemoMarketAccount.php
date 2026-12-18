<?php

namespace App\Console\Commands;

use App\Models\BotManualCoinTradeIntent;
use App\Services\TradingBots\BotManualCoinDemoMarketAccountInspectionService;
use Illuminate\Console\Command;

/** Diagnostic-only CLI; no route, scheduler, job or mutation entry point. */
final class InspectManualCoinDemoMarketAccount extends Command
{
    protected $signature = 'bots:inspect-manual-coin-demo-market-account
        {intent_id : Existing prepared manual coin trade intent ID}
        {--query-public-market : Allow one public symbolInfo lookup in testnet mode (not endpoint-certified)}
        {--query-demo-account : Allow a signed account GET only through an independently DEMO-guarded adapter}
        {--query-demo-position : With --query-demo-account, inspect signed position GET; no order permission}';

    protected $description = 'Read-only five-exchange market/account inspection; cannot submit orders or certify execution.';

    public function handle(BotManualCoinDemoMarketAccountInspectionService $service): int
    {
        $id = filter_var($this->argument('intent_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $intent = $id ? BotManualCoinTradeIntent::query()->find($id) : null;
        if (!$intent) {
            $this->error('Valid prepared intent not found.');
            return self::FAILURE;
        }
        $report = $service->inspect(
            $intent,
            (bool) $this->option('query-public-market'),
            (bool) $this->option('query-demo-account'),
            (bool) $this->option('query-demo-position')
        );
        $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->warn('READ ONLY: No orders, position accounting, or submission authorization. A nonzero diagnostic exit code is intentional.');
        return self::FAILURE;
    }
}
