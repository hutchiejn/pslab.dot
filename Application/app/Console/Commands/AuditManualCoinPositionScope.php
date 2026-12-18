<?php

namespace App\Console\Commands;

use App\Models\Bot;
use App\Services\TradingBots\BotManualCoinPositionScopeService;
use Illuminate\Console\Command;

class AuditManualCoinPositionScope extends Command
{
    protected $signature = 'bots:audit-manual-coin-scope {bot_id : Bot ID to inspect}';

    protected $description = 'Read-only coin/account position scope audit; never contacts exchanges or queues orders.';

    public function handle(BotManualCoinPositionScopeService $scope): int
    {
        $id = filter_var($this->argument('bot_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) {
            $this->error('Bot ID must be a positive integer.');
            return self::FAILURE;
        }
        $bot = Bot::query()->find($id);
        if (!$bot) {
            $this->error('Bot not found.');
            return self::FAILURE;
        }
        $this->line(json_encode($scope->audit($bot), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $this->warn('READ ONLY: This is not an exchange fill audit or authorization to execute multi-coin orders.');
        return self::SUCCESS;
    }
}
