<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotHistory;

class BotStatusHistoryService
{
    public function recordPaused(Bot $bot): BotHistory
    {
        return $this->record($bot, 'bot_paused', 'Bot paused manually from the user panel.');
    }

    public function recordResumed(Bot $bot): BotHistory
    {
        return $this->record($bot, 'bot_resumed', 'Bot resumed manually from the user panel.');
    }

    public function recordExchangeExecutionChanged(Bot $bot, BotExecutionTarget $target, bool $enabled): BotHistory
    {
        return $this->record(
            $bot,
            $enabled ? 'exchange_execution_turned_on' : 'exchange_execution_turned_off',
            BotHistory::descriptionWithSource(
                $enabled ? 'Execution was turned on for this exchange account.' : 'Execution was turned off for this exchange account.',
                BotHistory::SOURCE_MANUAL,
            ),
            $target,
        );
    }

    protected function record(Bot $bot, string $name, string $description, ?BotExecutionTarget $target = null): BotHistory
    {
        return BotHistory::query()->create([
            'bot_id' => $bot->id,
            ...($target ? ['bot_execution_target_id' => $target->id] : []),
            'bot_position_id' => null,
            'bot_webhook_event_id' => null,
            'type' => 'status',
            'name' => $name,
            'description' => $description,
            'pnl' => 0,
        ]);
    }
}
