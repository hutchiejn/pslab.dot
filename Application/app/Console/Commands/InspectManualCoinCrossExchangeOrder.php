<?php

namespace App\Console\Commands;

use App\Models\BotManualCoinExecutionAttempt;
use App\Services\TradingBots\BotManualCoinCrossExchangeReconciliationService;
use Illuminate\Console\Command;

/** Manual operator-only diagnostic; never registered with scheduler or HTTP routes. */
final class InspectManualCoinCrossExchangeOrder extends Command
{
    protected $signature = 'bots:inspect-manual-coin-cross-exchange-order
        {attempt_id : Previously reserved manual coin attempt ID}
        {--query-demo-exchange : Allow a signed read-only TESTNET order lookup}';

    protected $description = 'Read-only native order identity checks across five Futures venues; never submits or books.';

    public function handle(BotManualCoinCrossExchangeReconciliationService $service): int
    {
        $id = filter_var($this->argument('attempt_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $attempt = $id ? BotManualCoinExecutionAttempt::query()->find($id) : null;
        if (!$attempt) {
            $this->error('Valid reserved manual coin attempt not found.');
            return self::FAILURE;
        }
        $report = $service->inspect($attempt, (bool) $this->option('query-demo-exchange'));
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        $this->warn('DIAGNOSTIC ONLY: No retry, reversal release, fill booking or order submission authorized.');
        return self::FAILURE;
    }
}
