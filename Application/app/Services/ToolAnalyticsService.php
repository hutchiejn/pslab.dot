<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;
use Throwable;

class ToolAnalyticsService
{
    public const VIEW = 'page_view';
    public const ACTION = 'tool_action';

    public function catalog(): array
    {
        $catalog = [];
        foreach (config('crypto-tools', []) as $slug => $tool) {
            $catalog[$slug] = $tool['name'];
        }

        return $catalog + [
            'strategy-analyzer' => 'Strategy Analyzer',
            'tradingview-analyzer' => 'TradingView Strategy Tester',
            'strategy-performance-table' => 'Marketplace Bot Performance Table',
        ];
    }

    public function pageTool(?string $route, mixed $slug = null): ?string
    {
        return match ($route) {
            'tools.crypto' => is_string($slug) && array_key_exists($slug, config('crypto-tools', [])) ? $slug : null,
            'tools.strategy-analyzer' => 'strategy-analyzer',
            'tools.tradingview-strategy-tester' => 'tradingview-analyzer',
            'tools.strategy-performance-table' => 'strategy-performance-table',
            default => null,
        };
    }

    public function actionTool(?string $route): ?string
    {
        return match ($route) {
            'landing.strategy-metrics' => 'strategy-analyzer',
            'tools.tradingview-strategy-tester.upload',
            'tools.tradingview-strategy-tester.calculate' => 'tradingview-analyzer',
            'tools.strategy-performance-table.calculate' => 'strategy-performance-table',
            default => null,
        };
    }

    // Aggregate anonymous counters only. Never write to quota/fingerprint tables.
    public function record(string $tool, string $type): bool
    {
        if (!array_key_exists($tool, $this->catalog()) || !in_array($type, [self::VIEW, self::ACTION], true)) {
            return false;
        }

        try {
            $key = ['usage_date' => now()->toDateString(), 'tool_name' => $tool, 'event_type' => $type];
            DB::table('tool_analytics_daily')->upsert(
                [$key + ['event_count' => 1]],
                ['usage_date', 'tool_name', 'event_type'],
                ['event_count' => DB::raw('tool_analytics_daily.event_count + 1')]
            );
            return true;
        } catch (Throwable $e) {
            // Telemetry must never interrupt calculations or public page rendering.
            try {
                Log::warning('Tool analytics write failed', ['exception_type' => get_class($e)]);
            } catch (Throwable) {
                // A broken logging backend must not make telemetry critical.
            }
            return false;
        }
    }

    public function available(): bool
    {
        return Schema::hasTable('tool_analytics_daily');
    }

    public function report(int $days, ?string $filter = null): array
    {
        $days = $days >= 1 && $days <= 365 ? $days : 30;
        $catalog = $this->catalog();
        $filter = $filter !== null && isset($catalog[$filter]) ? $filter : null;
        $today = now()->startOfDay();
        $start = $today->copy()->subDays($days - 1);
        $dates = [];
        for ($i = 0; $i < $days; $i++) {
            $dates[] = $start->copy()->addDays($i)->toDateString();
        }
        $available = $this->available();
        $rows = $available ? DB::table('tool_analytics_daily')
            ->whereBetween('usage_date', [$dates[0], $dates[$days - 1]])
            ->when($filter, fn ($query) => $query->where('tool_name', $filter))
            ->get() : [];
        $selected = $filter ? [$filter => $catalog[$filter]] : $catalog;
        $byTool = [];
        foreach ($selected as $slug => $name) {
            $byTool[$slug] = ['name' => $name, 'views' => 0, 'actions' => 0];
        }
        $daily = array_fill_keys($dates, ['views' => 0, 'actions' => 0]);
        foreach ($rows as $row) {
            if (!isset($byTool[$row->tool_name], $daily[$row->usage_date])) {
                continue;
            }
            $metric = match ($row->event_type) {
                self::VIEW => 'views', self::ACTION => 'actions', default => null,
            };
            if ($metric === null) {
                continue;
            }
            $byTool[$row->tool_name][$metric] += (int) $row->event_count;
            $daily[$row->usage_date][$metric] += (int) $row->event_count;
        }
        uasort($byTool, fn ($a, $b) => ($b['actions'] <=> $a['actions']) ?: ($b['views'] <=> $a['views']) ?: strcmp($a['name'], $b['name']));
        $views = array_sum(array_column($byTool, 'views'));
        $actions = array_sum(array_column($byTool, 'actions'));
        // Historic logs are request attempts, not verified successful tool actions.
        // Display separately: these may overlap new analytics and must not be added.
        $legacyRequests = Schema::hasTable('tool_usage_logs') ? DB::table('tool_usage_logs')
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $today->copy()->addDay())
            ->when($filter, fn ($query) => $query->where('tool_name', $filter))
            ->count() : null;
        return compact('available', 'catalog', 'filter', 'days', 'dates', 'byTool', 'daily', 'views', 'actions', 'legacyRequests') + [
            'activeTools' => count(array_filter($byTool, fn ($row) => $row['views'] + $row['actions'] > 0)),
        ];
    }
}
