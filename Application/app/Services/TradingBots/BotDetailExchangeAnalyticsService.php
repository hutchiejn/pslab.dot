<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use Carbon\CarbonInterface;

/**
 * Read-only display projection for the existing Performance Breakdown and
 * Charts tabs. Uses closed position records, never exchange adapters or orders.
 */
class BotDetailExchangeAnalyticsService
{
    public function __construct(private BotPerformanceBreakdownService $breakdown)
    {
    }

    /** @return array<string, mixed> */
    public function forBot(Bot $bot, array $targetOverview, array $overallMetrics, ?CarbonInterface $cutoff = null): array
    {
        $options = [[
            'key' => 'overall',
            'label' => 'All recorded executions',
            'short_label' => 'Overall',
            'target_id' => null,
            'current_margin' => null,
            'current_leverage' => null,
        ]];
        $metrics = ['overall' => $overallMetrics];
        $displayNames = [];
        $configuredTargetIds = array_values(array_map(
            'intval',
            array_filter(array_column($targetOverview['targets'] ?? [], 'target_id'), fn ($id) => $id !== null)
        ));

        foreach ($targetOverview['targets'] ?? [] as $target) {
            $key = (string) $target['key'];
            $targetId = $target['target_id'];
            $isUnassigned = $key === 'unassigned';
            $shortName = $isUnassigned
                ? 'Unattributed history'
                : ($target['name'] . ' · Target #' . $targetId);
            $label = $isUnassigned ? $shortName
                : $shortName . ' · ' . $target['account']
                    . ($target['mode'] ? ' · ' . $target['mode'] : '');
            $options[] = [
                'key' => $key,
                'label' => $label,
                'short_label' => $shortName,
                'target_id' => $targetId,
                'current_margin' => $isUnassigned ? null : $target['initial_margin'],
                'current_leverage' => $isUnassigned ? null : $target['leverage'],
            ];
            if ($targetId !== null) {
                $displayNames[(int) $targetId] = $shortName;
            }
            $metrics[$key] = $isUnassigned
                ? $this->breakdown->metricsDataForUnattributed($bot, $configuredTargetIds, $cutoff)
                : $this->breakdown->metricsDataForTarget(
                    $bot, (int) $targetId, (float) $target['entry_notional'], $cutoff
                );
        }

        // The Peak & Drawdown table retains its columns, but each trade also
        // carries a target identifier inside the existing Signal cell.
        $optionLabels = [];
        foreach ($options as $option) {
            if ($option['target_id'] !== null) {
                $optionLabels[(int) $option['target_id']] = $option['label'];
            }
        }
        foreach ($metrics as &$scopeMetrics) {
            foreach ($scopeMetrics['trade_breakdown'] as &$trade) {
                $targetId = $trade['execution_target_id'] ?? null;
                $trade['execution_scope_label'] = $targetId === null
                    ? 'Unattributed history'
                    : ($optionLabels[(int) $targetId] ?? 'Unattributed / removed target #' . $targetId);
            }
            unset($trade);
        }
        unset($scopeMetrics);

        $charts = [];
        foreach ($options as $option) {
            $key = $option['key'];
            $rows = array_reverse($metrics[$key]['trade_breakdown'] ?? []);
            $running = 0.0;
            $points = [];
            foreach ($rows as $row) {
                $running += (float) ($row['net_pnl_usdt'] ?? 0);
                $targetId = $row['execution_target_id'] ?? null;
                $exchange = $targetId === null
                    ? 'Unattributed history'
                    : ($displayNames[(int) $targetId] ?? 'Removed target #' . $targetId);
                $points[] = [
                    'label' => (string) ($row['exit']['date'] ?? 'Trade') . ' · ' . $exchange,
                    'pnl' => round((float) ($row['net_pnl_usdt'] ?? 0), 8),
                    'cumulative' => round($running, 8),
                    'entry' => [
                        'label' => (string) ($row['exit']['signal'] ?? 'Bot Close'),
                        'recorded_at' => $row['exit']['date'] ?? null,
                        'pnl' => round((float) ($row['net_pnl_usdt'] ?? 0), 8),
                        'exchange' => $exchange,
                    ],
                ];
            }
            $points = array_slice($points, -36);
            $charts[$key] = [
                'labels' => array_column($points, 'label'),
                'closed' => array_column($points, 'pnl'),
                'cumulative' => array_column($points, 'cumulative'),
                'entries' => array_reverse(array_column($points, 'entry')),
                'label' => $option['label'],
                'current_margin' => $option['current_margin'],
                'current_leverage' => $option['current_leverage'],
            ];
        }

        // Shared chronological timestamps, with a separate line for each
        // execution target. Cumulative values carry forward between closes;
        // closed P&L has a point only when that target actually closed a trade.
        $overallTrades = array_reverse($overallMetrics['trade_breakdown'] ?? []);
        $comparisonRows = [];
        $runningPerTarget = [];
        $comparisonSeries = [];
        foreach (array_slice($options, 1) as $option) {
            $runningPerTarget[$option['key']] = 0.0;
            $comparisonSeries[$option['key']] = [
                'label' => $option['label'],
                'closed' => [],
                'cumulative' => [],
            ];
        }
        foreach ($overallTrades as $trade) {
            $targetId = $trade['execution_target_id'] ?? null;
            $key = $targetId !== null && in_array((int) $targetId, $configuredTargetIds, true)
                ? 'target-' . $targetId : 'unassigned';
            $comparisonRows[] = (string) ($trade['exit']['date'] ?? 'Trade') . ' · '
                . ($displayNames[(int) $targetId] ?? 'Unattributed history');
            foreach ($comparisonSeries as $seriesKey => &$series) {
                $pnl = $seriesKey === $key ? (float) ($trade['net_pnl_usdt'] ?? 0) : null;
                if ($pnl !== null) $runningPerTarget[$seriesKey] += $pnl;
                $series['closed'][] = $pnl;
                $series['cumulative'][] = round($runningPerTarget[$seriesKey], 8);
            }
            unset($series);
        }
        $charts['overall']['comparison'] = [
            'labels' => array_slice($comparisonRows, -36),
            'series' => array_values(array_map(static fn (array $series) => [
                'label' => $series['label'],
                'closed' => array_slice($series['closed'], -36),
                'cumulative' => array_slice($series['cumulative'], -36),
            ], $comparisonSeries)),
        ];

        return ['options' => $options, 'metrics' => $metrics, 'charts' => $charts];
    }
}
