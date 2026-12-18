<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * All-page position counts for a single bot. The Positions table itself remains paginated.
 *
 * Match the position explorer's state precedence: a close awaiting reconciliation
 * (including an unfinalized manual close) is PENDING, not historical.
 */
class BotPositionOverviewCountService
{
    /** @return array{open: int, pending: int, history: int} */
    public function forBot(Bot $bot, ?int $targetId = null, ?CarbonInterface $cutoff = null): array
    {
        // Aggregate inside the database; never load all historical rows just to count.
        $pending = '(close_status IN (?, ?) OR (close_source = ? AND close_status IS NULL AND price_exit IS NULL))';
        $bindings = [
            BotPosition::CLOSE_STATUS_PENDING_SYNC,
            BotPosition::CLOSE_STATUS_SYNC_FAILED,
            BotPosition::CLOSE_SOURCE_MANUAL_UI,
        ];

        $query = $bot->positions();
        if ($targetId !== null) {
            $query->where('bot_execution_target_id', $targetId);
        }
        $visibleClose = $cutoff ? ' AND ' . BotPosition::CLOSE_TIMESTAMP_SQL . ' >= ?' : '';
        $totals = $query->selectRaw(
            'SUM(CASE WHEN ' . $pending . ' THEN 1 ELSE 0 END) AS pending_count, '
            . 'SUM(CASE WHEN ' . $pending . ' THEN 0 '
            . 'WHEN (price_exit IS NOT NULL OR close_source IS NOT NULL)' . $visibleClose . ' THEN 1 ELSE 0 END) AS history_count, '
            . 'SUM(CASE WHEN ' . $pending . ' THEN 0 WHEN price_exit IS NULL AND close_source IS NULL THEN 1 ELSE 0 END) AS open_count',
            [...$bindings, ...$bindings, ...($cutoff ? [$cutoff] : []), ...$bindings]
        )->first();

        $pendingCount = (int) ($totals?->pending_count ?? 0);
        $historyCount = (int) ($totals?->history_count ?? 0);

        return [
            'open' => (int) ($totals?->open_count ?? 0),
            'pending' => $pendingCount,
            'history' => $historyCount,
        ];
    }
    /**
     * Filter before pagination, not after the 20 most recent positions are loaded.
     * Pending has precedence over History, matching the counters and row badges.
     * The CASE expression treats SQL NULL as false (NOT nullable boolean does not).
     *
     * @return HasMany<BotPosition, Bot>
     */
    public function forBotView(Bot $bot, string $view, ?int $targetId = null, ?CarbonInterface $cutoff = null): HasMany
    {
        $query = $bot->positions();
        if ($targetId !== null) {
            $query->where('bot_execution_target_id', $targetId);
        }

        $pending = '(close_status IN (?, ?) OR (close_source = ? AND close_status IS NULL AND price_exit IS NULL))';
        $pendingCase = '(CASE WHEN ' . $pending . ' THEN 1 ELSE 0 END)';
        $bindings = [
            BotPosition::CLOSE_STATUS_PENDING_SYNC,
            BotPosition::CLOSE_STATUS_SYNC_FAILED,
            BotPosition::CLOSE_SOURCE_MANUAL_UI,
        ];

        if ($view === 'pending') {
            return $query->whereRaw($pendingCase . ' = 1', $bindings);
        }
        if ($view === 'history') {
            return $query->whereRaw(
                $pendingCase . ' = 0 AND (price_exit IS NOT NULL OR close_source IS NOT NULL)',
                $bindings
            )->when($cutoff, fn ($query) => $query->whereRaw(BotPosition::CLOSE_TIMESTAMP_SQL . ' >= ?', [$cutoff]));
        }

        // Default and invalid statuses fail closed to the explicitly open rows.
        return $query->whereRaw(
            $pendingCase . ' = 0 AND price_exit IS NULL AND close_source IS NULL',
            $bindings
        );
    }

}
