<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotHistory;

/**
 * Read-only projections from completed copy-trading target results.
 * The recorder stores only an allowlisted status and target ID, never raw
 * exchange errors, account credentials, or signal payloads.
 */
class BotCopyExecutionCoverageService
{
    private const ACTIONS = ['open', 'scale_in', 'reverse', 'add_margin', 'close', 'close_only'];

    private const STATUSES = [
        'success', 'pending', 'failed', 'ignored', 'error',
        'skipped_insufficient_balance', 'skipped_missed_entry',
    ];

    public function record(Bot $child, string $action, array $result): ?BotHistory
    {
        $targets = $result['target_results'] ?? null;

        if (!in_array($action, self::ACTIONS, true)
            || !is_array($targets)
            || count($targets) < 2
            || !array_is_list($targets)) {
            return null;
        }

        $safeTargets = [];
        foreach ($targets as $target) {
            if (!is_array($target)) {
                return null;
            }
            $status = (string) ($target['status'] ?? 'failed');
            if ($status === 'pending') {
                // A pending exchange result is not final; never label it as complete.
                return null;
            }
            $safeTargets[] = [
                'bot_execution_target_id' => max(0, (int) ($target['bot_execution_target_id'] ?? 0)),
                'status' => in_array($status, self::STATUSES, true) ? $status : 'failed',
            ];
        }

        $successful = count(array_filter($safeTargets, fn ($target) => $target['status'] === 'success'));
        $total = count($safeTargets);
        $completion = $successful === $total ? 'complete' : ($successful > 0 ? 'partial' : 'unsuccessful');
        $safeAction = $action === 'close_only' ? 'close' : $action;

        return BotHistory::create([
            'bot_id' => $child->id,
            'type' => 'trade',
            'name' => 'copy_' . $safeAction . '_coverage',
            'description' => 'Copied ' . str_replace('_', ' ', $safeAction)
                . ' exchange coverage: ' . $successful . '/' . $total
                . ' targets succeeded (' . $completion . ').',
            'configuration_snapshot' => [
                'symbol' => strtoupper((string) $child->symbol),
                'action' => $safeAction,
                'completion_status' => $completion,
                'successful_target_count' => $successful,
                'target_count' => $total,
                'target_results' => $safeTargets,
            ],
            // Coverage is a status, not a P&L or a zero-value trade.
            'pnl' => null,
        ]);
    }

    /**
     * @param array<int> $botIds
     * @return array<int, array<string,mixed>>
     */
    public function latestForBotIds(array $botIds): array
    {
        $botIds = array_values(array_unique(array_filter(array_map('intval', $botIds), fn ($id) => $id > 0)));
        if ($botIds === []) {
            return [];
        }

        $names = array_map(fn ($action) => 'copy_' . $action . '_coverage', self::ACTIONS);
        $latestIds = BotHistory::query()
            ->selectRaw('MAX(id)')
            ->whereIn('bot_id', $botIds)
            ->whereIn('name', $names)
            ->groupBy('bot_id');

        $histories = BotHistory::query()->whereIn('id', $latestIds)
            ->get(['id', 'bot_id', 'name', 'configuration_snapshot', 'created_at']);

        if ($histories->isEmpty()) {
            return [];
        }

        $knownTargets = BotExecutionTarget::query()
            ->with('exchangeApiKey.exchange')
            ->whereIn('bot_id', $botIds)
            ->get()
            ->keyBy('id');

        $summaries = [];
        foreach ($histories as $history) {
            $snapshot = $history->configuration_snapshot ?? [];
            $rows = is_array($snapshot['target_results'] ?? null) ? $snapshot['target_results'] : [];
            $breakdown = [];
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $targetId = (int) ($row['bot_execution_target_id'] ?? 0);
                $target = $knownTargets->get($targetId);
                // Do not resolve a target from another user's/bot's saved history.
                if ($target && (int) $target->bot_id !== (int) $history->bot_id) {
                    $target = null;
                }
                $status = (string) ($row['status'] ?? 'failed');
                $breakdown[] = [
                    'label' => $target?->exchangeApiKey?->exchange?->displayLabel() ?? 'Unknown exchange',
                    'target_id' => $targetId > 0 ? $targetId : null,
                    'status' => in_array($status, self::STATUSES, true) ? $status : 'failed',
                ];
            }

            $success = count(array_filter($breakdown, fn ($row) => $row['status'] === 'success'));
            $total = count($breakdown);
            $completion = $total === 0 ? 'unknown' : ($success === $total ? 'complete' : ($success > 0 ? 'partial' : 'unsuccessful'));
            $summaries[(int) $history->bot_id] = [
                'action' => (string) ($snapshot['action'] ?? 'open'),
                'symbol' => (string) ($snapshot['symbol'] ?? ''),
                'completion_status' => $completion,
                'successful_target_count' => $success,
                'target_count' => $total,
                'has_funds_skip' => count(array_filter($breakdown, fn ($row) => $row['status'] === 'skipped_insufficient_balance')) > 0,
                'targets' => $breakdown,
                'created_at' => $history->created_at,
            ];
        }

        return $summaries;
    }
}
