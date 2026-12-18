<?php

namespace App\Console\Commands;

use App\Models\BotManualCoinTradeIntent;
use App\Services\TradingBots\BotManualCoinDemoAttemptService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/** Operator-only, never scheduled. No exchange requests are made. */
final class ReserveManualCoinDemoAttempt extends Command
{
    protected $signature = 'bots:reserve-manual-coin-demo-attempt
        {intent_id : Persisted staged manual coin intent ID}
        {--leg=single : SINGLE for ordinary action, CLOSE for reversal}
        {--confirm-database-only : Explicitly allow a database-only reservation (no exchange order)}';

    protected $description = 'Preview or reserve a Binance TESTNET manual-coin attempt. Never submits an exchange order.';

    public function handle(BotManualCoinDemoAttemptService $service): int
    {
        $id = filter_var($this->argument('intent_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $intent = $id ? BotManualCoinTradeIntent::query()->find($id) : null;
        if (!$intent) {
            $this->error('Valid staged intent not found.');
            return self::FAILURE;
        }
        $leg = strtolower(trim((string) $this->option('leg')));
        $plan = $service->inspect($intent, $leg);
        if (!(bool) $this->option('confirm-database-only')) {
            $this->line(json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $this->warn('READ ONLY: Use --confirm-database-only to create a reserved_unsubmitted DB row; no order is sent.');
            return $plan['can_reserve_database_only'] ? self::SUCCESS : self::FAILURE;
        }
        try {
            $attempt = $service->reserve($intent, $leg);
            $this->line(json_encode([
                'attempt_id' => $attempt->id,
                'intent_id' => $attempt->manual_coin_trade_intent_id,
                'leg' => $attempt->leg,
                'status' => $attempt->status,
                'client_order_id' => $attempt->client_order_id,
                'exchange_submission_enabled' => false,
                'orders_submitted' => 0,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            return self::SUCCESS;
        } catch (ValidationException $e) {
            $this->error('Reservation blocked: ' . implode(' ', $e->errors()['intent'] ?? ['Safety validation failed.']));
            return self::FAILURE;
        }
    }
}
