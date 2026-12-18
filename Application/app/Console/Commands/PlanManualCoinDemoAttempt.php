<?php

namespace App\Console\Commands;

use App\Models\BotManualCoinExecutionAttempt;
use App\Services\TradingBots\BotManualCoinDemoOrderPlanService;
use Illuminate\Console\Command;
use Throwable;

/** Offline-only market worksheet; never contacts an exchange or submits orders. */
final class PlanManualCoinDemoAttempt extends Command
{
    protected $signature = 'bots:plan-manual-coin-demo-attempt
        {attempt_id : Reserved TESTNET attempt ID}
        {market_file : Local venue-specific market metadata JSON file}
        {--reference-price= : Operator-supplied synthetic price}
        {--exchange-position-quantity= : Operator-supplied signed position quantity}
        {--record-offline-only : Save immutable UNVERIFIED worksheet in DB; no exchange calls}';

    protected $description = 'Inspect offline manual coin TESTNET sizing; no network, submission or accounting.';

    public function handle(BotManualCoinDemoOrderPlanService $service): int
    {
        $id = filter_var($this->argument('attempt_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $attempt = $id ? BotManualCoinExecutionAttempt::query()->find($id) : null;
        if (!$attempt) { $this->error('Valid attempt not found.'); return self::FAILURE; }
        $path = (string) $this->argument('market_file');
        if (!is_file($path) || filesize($path) > 32768) {
            $this->error('Market metadata JSON file is missing or too large.');
            return self::FAILURE;
        }
        try {
            $market = json_decode((string) file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($market)) { throw new \RuntimeException('Market JSON must be an object.'); }
            $price = (string) $this->option('reference-price');
            $signedQty = (string) $this->option('exchange-position-quantity');
            $result = $service->inspect($attempt, $market, $price, $signedQty);
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            if (!$result['offline_preview_computable']) { return self::FAILURE; }
            if ($this->option('record-offline-only')) {
                $row = $service->recordOffline($attempt, $market, $price, $signedQty);
                $this->info('OFFLINE UNVERIFIED worksheet #' . $row->id . ' recorded. NO order submitted.');
            }
            $this->warn('OFFLINE DATA: Never treat this result as exchange verification or submission permission.');
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Offline worksheet blocked. Inspect input, venue, ownership and database schema.');
            return self::FAILURE;
        }
    }
}
