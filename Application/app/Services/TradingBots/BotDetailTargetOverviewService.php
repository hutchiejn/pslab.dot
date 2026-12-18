<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Read-only, per-execution-target display projection of recorded positions.
 * Does not use exchange adapters and is not an account balance or live P&L feed.
 */
class BotDetailTargetOverviewService
{
    public function forBot(Bot $bot, ?CarbonInterface $cutoff = null): array
    {
        $bot->loadMissing('exchangeApiKey.exchange', 'executionTargets.exchangeApiKey.exchange');

        $targets = $bot->executionTargets->sortBy(fn ($target) =>
            (int) $target->exchange_api_key_id === (int) $bot->exchange_api_key_id ? 0 : 1
        )->values();

        $hasTargetRecords = $targets->isNotEmpty();
        $rows = [];
        foreach ($targets as $target) {
            $account = $target->exchangeApiKey;
            // Never display another user's exchange account metadata, even on a malformed record.
            $account = $account && (int) $account->user_id === (int) $bot->user_id ? $account : null;
            $exchange = $account?->exchange;
            $spot = (bool) ($exchange?->isSpotMarket() ?? false);
            $leverage = max(1, (int) $target->leverage);
            $notional = (float) $target->order_size;

            $rows[] = [
                'key' => 'target-' . $target->id,
                'target_id' => (int) $target->id,
                'name' => $exchange?->displayLabel() ?? 'Unavailable exchange',
                'account' => $account?->name ?? 'Unavailable account',
                'logo_url' => $exchange?->logo_url,
                'mode' => $account?->is_live ? 'Live' : 'Testnet',
                'market' => $spot ? 'Spot' : 'Futures',
                'enabled' => (bool) $target->enabled,
                'sync_pending' => $target->position_sync_state === Bot::POSITION_SYNC_AWAITING_FLAT,
                'investment_type' => (string) $target->investment_type,
                'compounding_percentage' => (float) ($target->compounding_percentage ?? 0),
                'initial_margin' => $notional / ($spot ? 1 : $leverage),
                'entry_notional' => $notional,
                'leverage' => $spot ? null : $leverage,
            ];
        }

        if (!$hasTargetRecords) {
            $account = $bot->exchangeApiKey;
            $account = $account && (int) $account->user_id === (int) $bot->user_id ? $account : null;
            $exchange = $account?->exchange;
            $spot = (bool) ($exchange?->isSpotMarket() ?? false);
            $leverage = max(1, (int) $bot->leverage);
            $notional = (float) $bot->order_size;
            $rows[] = [
                'key' => 'legacy',
                'target_id' => null,
                'name' => $exchange?->displayLabel() ?? 'Unavailable exchange',
                'account' => $account?->name ?? 'Unavailable account',
                'logo_url' => $exchange?->logo_url,
                'mode' => $account?->is_live ? 'Live' : 'Testnet',
                'market' => $spot ? 'Spot' : 'Futures',
                'enabled' => (bool) $bot->status,
                'sync_pending' => $bot->position_sync_state === Bot::POSITION_SYNC_AWAITING_FLAT,
                'investment_type' => (string) $bot->investment_type,
                'compounding_percentage' => (float) ($bot->compounding_percentage ?? 0),
                'initial_margin' => $notional / ($spot ? 1 : $leverage),
                'entry_notional' => $notional,
                'leverage' => $spot ? null : $leverage,
            ];
        }

        // Query all recorded bot positions once, independent of the displayed history pagination.
        $positions = $bot->positions()
            ->when($cutoff, fn ($query) => $query->where(fn ($scope) => $scope
                ->whereRaw(BotPosition::CLOSE_TIMESTAMP_SQL . ' >= ?', [$cutoff])
                ->orWhere(fn ($open) => $open->whereNull('price_exit')->where(fn ($status) => $status
                    ->whereNull('close_status')->orWhere('close_status', '!=', BotPosition::CLOSE_STATUS_SYNCED)))
                ->orWhereIn('close_status', [BotPosition::CLOSE_STATUS_PENDING_SYNC, BotPosition::CLOSE_STATUS_SYNC_FAILED])))
            ->get(['id', 'bot_execution_target_id', 'pnl', 'price_exit', 'close_status',
                'close_synced_at', 'close_requested_at', 'created_at', 'updated_at']);

        $groups = [];
        foreach ($rows as $row) {
            $groups[$row['key']] = collect();
        }
        $unassigned = collect();
        foreach ($positions as $position) {
            $key = $hasTargetRecords
                ? 'target-' . (string) $position->bot_execution_target_id
                : 'legacy';
            if (array_key_exists($key, $groups)) {
                $groups[$key]->push($position);
            } else {
                // Legacy/unattributed records must not silently inflate the primary exchange.
                $unassigned->push($position);
            }
        }

        foreach ($rows as &$row) {
            $row['statistics'] = $this->summarize($groups[$row['key']]);
        }
        unset($row);

        $unassignedStats = $this->summarize($unassigned);
        if ($hasTargetRecords && $unassigned->isNotEmpty()) {
            $rows[] = [
                'key' => 'unassigned',
                'target_id' => null,
                'name' => 'Unattributed history',
                'account' => 'Legacy or removed target records',
                'logo_url' => null,
                'mode' => null,
                'market' => null,
                'enabled' => false,
                'sync_pending' => false,
                'investment_type' => null,
                'compounding_percentage' => null,
                'initial_margin' => null,
                'entry_notional' => null,
                'leverage' => null,
                'statistics' => $unassignedStats,
            ];
        }

        $configuredTargets = collect($rows)->whereNotNull('target_id');
        // Legacy single-account bots have no target id but still have one configured allocation.
        if (!$hasTargetRecords) {
            $configuredTargets = collect($rows)->where('key', 'legacy');
        }

        return [
            'overall' => $this->summarize($positions),
            'targets' => $rows,
            'configured_count' => $configuredTargets->count(),
            'combined_initial_margin' => $configuredTargets->sum('initial_margin'),
            'combined_entry_notional' => $configuredTargets->sum('entry_notional'),
            'has_unattributed_history' => $hasTargetRecords && $unassigned->isNotEmpty(),
        ];
    }

    private function summarize(Collection $positions): array
    {
        $open = 0;
        $closed = [];
        foreach ($positions as $position) {
            if (in_array((string) $position->close_status, [
                BotPosition::CLOSE_STATUS_PENDING_SYNC,
                BotPosition::CLOSE_STATUS_SYNC_FAILED,
            ], true)) {
                $open++;
                continue;
            }

            if ($position->price_exit === null
                && $position->close_status !== BotPosition::CLOSE_STATUS_SYNCED) {
                $open++;
                continue;
            }
            $closed[] = $position;
        }

        usort($closed, static function (BotPosition $a, BotPosition $b): int {
            $timeA = ($a->close_synced_at ?? $a->close_requested_at ?? $a->updated_at)?->getTimestamp() ?? 0;
            $timeB = ($b->close_synced_at ?? $b->close_requested_at ?? $b->updated_at)?->getTimestamp() ?? 0;
            return ($timeA <=> $timeB) ?: ($a->id <=> $b->id);
        });

        $total = 0.0;
        $wins = 0;
        $losses = 0;
        $points = [];
        foreach ($closed as $position) {
            $pnl = (float) ($position->pnl ?? 0);
            $total += $pnl;
            $wins += (int) ($pnl > 0);
            $losses += (int) ($pnl < 0);
            $time = $position->close_synced_at ?? $position->close_requested_at ?? $position->updated_at;
            $points[] = [
                'label' => $time?->format('M d, Y') ?? 'Trade',
                'value' => round($total, 8),
            ];
        }

        return [
            'closed_trades' => count($closed),
            'wins' => $wins,
            'losses' => $losses,
            'win_rate' => count($closed) > 0 ? 100 * $wins / count($closed) : null,
            'closed_pnl' => round($total, 8),
            'open_records' => $open,
            // Limit chart data, not the aggregate totals.
            'chart' => array_slice($points, -36),
        ];
    }
}
