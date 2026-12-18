<?php

namespace App\Console\Commands;

use App\Models\BotManualCoinExecutionAttempt;
use App\Services\TradingBots\BotManualCoinDemoReconciliationService;
use Illuminate\Console\Command;

/** No scheduler, job or POST route. Read-only operator inspection. */
final class ReconcileManualCoinDemoAttempt extends Command
{
    protected $signature = 'bots:reconcile-manual-coin-demo-attempt
        {attempt_id : Previously reserved DEMO attempt ID}
        {--query-demo-exchange : Permit read-only signed TESTNET GET requests}';

    protected $description = 'Read-only Binance Futures TESTNET order and position evidence for a reserved manual coin attempt.';

    public function handle(BotManualCoinDemoReconciliationService $service): int
    {
        $id = filter_var($this->argument('attempt_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $attempt = $id ? BotManualCoinExecutionAttempt::query()->find($id) : null;
        if (!$attempt) {
            $this->error('Valid reserved DEMO attempt not found.');
            return self::FAILURE;
        }
        $result = $service->inspect($attempt, (bool) $this->option('query-demo-exchange'));
        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $this->warn('READ ONLY: Never treat this report as permission to submit, retry, or finalize a trade.');
        // Even FILLED_BUT_UNACCOUNTED is not a reconciled local position.
        return self::FAILURE;
    }
}
