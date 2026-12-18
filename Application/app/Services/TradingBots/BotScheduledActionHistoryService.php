<?php

namespace App\Services\TradingBots;

use App\Models\BotHistory;
use App\Models\BotScheduledAction;
use InvalidArgumentException;

class BotScheduledActionHistoryService
{
    private const LIFECYCLE_LABELS = [
        'triggered' => 'triggered',
        'cancelled' => 'cancelled',
        'failed' => 'failed',
        'skipped' => 'skipped',
    ];

    public function record(BotScheduledAction $scheduledAction, string $lifecycle): BotHistory
    {
        if (!isset(self::LIFECYCLE_LABELS[$lifecycle])) {
            throw new InvalidArgumentException('Unsupported scheduled action lifecycle.');
        }

        $action = $scheduledAction->action === BotScheduledAction::ACTION_CLOSE ? 'close' : 'open';

        return BotHistory::query()->create([
            'bot_id' => $scheduledAction->bot_id,
            'bot_position_id' => $scheduledAction->bot_position_id,
            'bot_webhook_event_id' => null,
            'type' => 'status',
            'name' => 'scheduled_' . $action . '_' . $lifecycle,
            'description' => 'Scheduled ' . $action . ' action ' . self::LIFECYCLE_LABELS[$lifecycle] . '.',
            'pnl' => 0,
        ]);
    }
}
