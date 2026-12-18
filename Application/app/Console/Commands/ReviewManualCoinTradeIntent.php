<?php

namespace App\Console\Commands;

use App\Models\BotManualCoinTradeIntent;
use App\Services\TradingBots\BotManualCoinExecutionEnvelopeService;
use Illuminate\Console\Command;

/** Owner-independent operator diagnostic, local CLI only, no HTTP route. */
final class ReviewManualCoinTradeIntent extends Command
{
    protected $signature = 'bots:review-manual-coin-intent {intent_id : Persisted manual trade intent ID}';

    protected $description = 'Read-only manual coin execution-envelope review; does not use exchanges or queues.';

    public function handle(BotManualCoinExecutionEnvelopeService $envelopes): int
    {
        $id = filter_var($this->argument('intent_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $intent = $id ? BotManualCoinTradeIntent::query()->find($id) : null;
        if (!$intent) {
            $this->error('Valid manual coin trade intent not found.');
            return self::FAILURE;
        }
        $this->line(json_encode($envelopes->inspect($intent), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $this->warn('READ ONLY: No exchange quantity, order, or fill was verified or submitted.');
        return self::SUCCESS;
    }
}
