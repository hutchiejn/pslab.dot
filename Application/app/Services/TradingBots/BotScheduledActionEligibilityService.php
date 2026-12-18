<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;

/** One authoritative position/in-flight-order gate for the scheduled-action UI and backend. */
class BotScheduledActionEligibilityService
{
    public function forBot(Bot $bot): array
    {
        // Do not use bot->activePosition: it represents just one account on multi-target bots.
        // Include disabled/legacy target positions when deciding whether the ENTIRE bot is flat.
        $positions = $bot->positions()->get([
            'id', 'bot_execution_target_id', 'price_exit', 'close_source',
            'close_status', 'close_requested_at',
        ]);
        $active = $positions->filter(fn (BotPosition $p) =>
            $p->price_exit === null && $p->close_source === null
        );
        $unresolved = $positions->filter(fn (BotPosition $p) =>
            in_array((string) $p->close_status, [
                BotPosition::CLOSE_STATUS_PENDING_SYNC,
                BotPosition::CLOSE_STATUS_SYNC_FAILED,
            ], true)
        );
        $busyTargetIds = BotOrderExecution::query()->where('bot_id', $bot->id)
            ->whereIn('status', [
                BotOrderExecution::STATUS_PREPARED,
                BotOrderExecution::STATUS_SUBMITTED,
                BotOrderExecution::STATUS_UNKNOWN,
                BotOrderExecution::STATUS_EXCHANGE_FULFILLED,
            ])->pluck('bot_execution_target_id')
            ->map(fn ($id) => (int) $id)->all();

        $eligible = [];
        $ambiguous = [];
        foreach ($active->groupBy('bot_execution_target_id') as $id => $rows) {
            $targetId = (int) $id;
            if ($targetId <= 0 || count($rows) !== 1) {
                if ($targetId > 0) $ambiguous[] = $targetId;
                continue;
            }
            $position = $rows->first();
            if ($position->close_status !== null || $position->close_requested_at !== null
                || in_array($targetId, $busyTargetIds, true)) continue;
            $eligible[$targetId] = (int) $position->id;
        }

        $legacyCandidates = $active->filter(fn (BotPosition $p) =>
            $p->bot_execution_target_id === null
            && $p->close_status === null && $p->close_requested_at === null
        );
        $legacyCloseId = $legacyCandidates->count() === 1 && $busyTargetIds === []
            ? (int) $legacyCandidates->first()->id : null;

        // No position or unfinished exchange operation can remain anywhere on the bot.
        $flat = $active->isEmpty() && $unresolved->isEmpty()
            && $busyTargetIds === [] && !$bot->isAwaitingFlat() && $bot->isActive();

        return [
            'can_open' => $flat,
            'open_count' => $active->count(),
            'unresolved_count' => $unresolved->count(),
            'in_flight_count' => count($busyTargetIds),
            'legacy_close_position_id' => $legacyCloseId,
            'close_bindings' => $eligible,
            'close_target_ids' => array_map('intval', array_keys($eligible)),
            'ambiguous_target_ids' => $ambiguous,
        ];
    }
}
