<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotDetailsAnalyticalSectionsResponsiveContractTest extends TestCase
{
    public function test_activity_rows_retain_categories_results_and_technical_detail_handlers(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $this->assertStringContainsString('class="bot-activity-row"', $view);
        foreach (['Time', 'Category', 'Event', 'Result', 'Details'] as $field) {
            $this->assertStringContainsString('data-bot-mobile-label="'.$field.'"', $view);
        }
        foreach (['$recentActivityLogs', 'data-json=', 'data-message=', 'data-resolved=', "route('user.bots.logs', \$bot)", 'id="detailsModal"'] as $marker) {
            $this->assertStringContainsString($marker, $view);
        }
    }

    public function test_existing_charts_and_performance_tables_keep_original_identifiers(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $partial = file_get_contents(resource_path('views/user/bots/partials/performance-breakdown.blade.php'));
        foreach (['botChartTabs', 'botClosedPnlChart', 'botCumulativePnlChart', 'botInitialMarginChart', 'botLeverageChart', 'data-bs-toggle="tab"'] as $marker) {
            $this->assertStringContainsString($marker, $view);
        }
        foreach (['botBreakdownTabNav', 'bot-peak-drawdown-content', 'bot-monthly-breakdown-content', 'bot-yearly-breakdown-content', 'scripts.partials.performance.peak-drawdown-table', 'scripts.partials.performance.monthly-table', 'scripts.partials.performance.yearly-table'] as $marker) {
            $this->assertStringContainsString($marker, $partial);
        }
        $this->assertStringContainsString('bot-breakdown-scroll-hint', $partial);
    }

    public function test_responsive_styles_are_scoped_and_original_execution_forms_still_exist(): void
    {
        $css = file_get_contents(base_path('../assets/extra/css/extra.css'));
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        foreach (['.bot-ui .bot-activity-table', '.bot-ui .bot-breakdown-nav', '.bot-ui .bot-chart-tab-list'] as $marker) {
            $this->assertStringContainsString($marker, $css);
        }
        foreach (['botSlTpForm', 'botScaleInForm', 'botScheduleActionForm', 'botOpenPositionModal', 'rotateWebhookTokenForm'] as $marker) {
            $this->assertStringContainsString($marker, $view);
        }
    }
}
