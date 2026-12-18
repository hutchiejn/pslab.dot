<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use Illuminate\Support\Facades\DB;

class BotPauseService
{
    public function __construct(
        private BotOrderExecutionService $executionService,
        private BotStatusHistoryService $statusHistoryService,
        private BotCopyTradeExecutionService $copyService
    ) {
    }

    public function pause(Bot $bot, ?string $executionReference = null): array
    {
        if (!$bot->isActive()) {
            return [
                'status' => 'ignored',
                'message' => 'Bot is already paused.',
            ];
        }

        $closedChildPositions = 0;

        if (!$bot->is_child_bot) {
            $childCloseResult = $this->copyService->closeActiveChildPositionsForParent($bot, $executionReference);
            $closedChildPositions = $childCloseResult['closed_count'] ?? 0;

            if (($childCloseResult['status'] ?? 'failed') === 'pending') {
                return $childCloseResult;
            }

            if (($childCloseResult['status'] ?? 'failed') === 'failed') {
                return $childCloseResult;
            }
        }

        $shouldClosePosition = $bot->activePosition()->exists();
        $closeResult = null;

        if ($shouldClosePosition) {
            $closeResult = $this->executionService->executeManualClose($bot, $bot->is_child_bot, $executionReference);

            if (($closeResult['status'] ?? 'failed') === 'pending') {
                return $closeResult;
            }

            if (($closeResult['status'] ?? 'failed') === 'failed') {
                return [
                    'status' => 'failed',
                    'message' => 'Unable to pause the bot because the open position could not be closed. '
                        . trim((string) ($closeResult['message'] ?? '')),
                ];
            }

            $bot->refresh();
        }

        $childPausedCount = 0;
        DB::transaction(function () use ($bot, &$childPausedCount) {
            $bot->update(['status' => 0]);
            $this->statusHistoryService->recordPaused($bot);

            if (!$bot->is_child_bot) {
                $childPausedCount = $this->copyService->pauseChildBotsForParent($bot);
            }
        });

        if ($childPausedCount > 0) {
            $desc = $childPausedCount . ' copied bot(s) paused.';
            if ($closedChildPositions > 0) {
                $desc .= ' ' . $closedChildPositions . ' had position(s) closed.';
            }
            BotHistory::create([
                'bot_id' => $bot->id,
                'type' => 'status',
                'name' => 'children_paused',
                'description' => $desc,
                'pnl' => 0,
            ]);
        }

        if (!$shouldClosePosition) {
            return [
                'status' => 'success',
                'message' => 'Bot paused.',
            ];
        }

        return [
            'status' => 'success',
            'message' => ($closeResult['status'] ?? null) === 'success'
                ? 'Bot paused and the open position was closed.'
                : 'Bot paused. The exchange position was already closed, so no additional close order was needed.',
        ];
    }
}
