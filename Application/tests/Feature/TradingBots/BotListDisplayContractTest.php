<?php

namespace Tests\Feature\TradingBots;

use Tests\TestCase;

class BotListDisplayContractTest extends TestCase
{
    public function test_standard_page_loads_only_the_scoped_metric_card_styles(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/index.blade.php'));
        $this->assertStringNotContainsString('experimental', $view);
        $this->assertStringNotContainsString('data-bot-list-search', $view);
        $this->assertStringContainsString('bot-list-metrics.css', $view);
        $this->assertFileDoesNotExist(public_path('assets/extra/css/bot-list-experimental.css'));
        $this->assertFileDoesNotExist(base_path('../assets/extra/css/bot-list-experimental.css'));
        $this->assertSame(
            file_get_contents(base_path('../assets/extra/css/bot-list-metrics.css')),
            file_get_contents(public_path('assets/extra/css/bot-list-metrics.css'))
        );
    }

    public function test_my_bots_page_keeps_multi_target_data_and_existing_management_actions(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/index.blade.php'));

        $this->assertStringContainsString('forBot($bot)', $view);
        $this->assertStringContainsString('bot-list-target-mobile-investment', $view);
        $this->assertStringContainsString('bot-list-outcome-note', $view);
        $this->assertStringContainsString('Catalog status · not trade readiness', $view);
        $this->assertStringContainsString("route('user.bots.show', \$bot)", $view);
        $this->assertStringContainsString("route('user.bots.edit', \$bot)", $view);
        $this->assertStringContainsString('data-bot-status-trigger', $view);
        $this->assertStringContainsString('botStatusConfirmModal', $view);
        $this->assertStringContainsString("'compactMetrics' => true", $view);
    }

    public function test_compact_statistics_omit_duplicate_drawdown_without_changing_detail_metrics(): void
    {
        $data = [
            'metrics' => [
                'trade_breakdown' => [['cumulative_pnl_usdt' => 20]],
                'profit_at_new_peak_total' => 5,
                'highest_profit_at_new_peak' => 5,
                'max_drawdown' => 3,
                'avg_raw_pnl_per_day' => 2,
                'avg_raw_pnl_per_month' => 6,
                'total_days' => 3,
                'total_months' => 1,
                'best_trade' => 8,
                'worst_trade' => -3,
                'best_year' => '2026',
                'best_year_total' => 6,
                'worst_year' => '2026',
                'worst_year_total' => 6,
            ],
            'formatBotDate' => fn ($date) => (string) $date,
        ];
        $compact = view('user.bots.partials.extra-metrics', $data + ['compactMetrics' => true])->render();
        preg_match_all('/data-metric-key="([^"]+)"/', $compact, $matches);
        $this->assertCount(8, $matches[1]);
        $this->assertCount(8, array_unique($matches[1]));
        $this->assertStringNotContainsString('Highest Cumulative Drawdown', $compact);
        $this->assertStringNotContainsString('class="bot-metric"', $compact);
        $this->assertStringContainsString('20.00', $compact);
        $this->assertStringContainsString('5.00', $compact);
        $this->assertStringContainsString('(1 month)', $compact);
        $detail = view('user.bots.partials.extra-metrics', $data)->render();
        $this->assertStringContainsString('Highest Cumulative Drawdown', $detail);
        $this->assertSame(9, substr_count($detail, 'class="bot-metric"'));
    }
}
