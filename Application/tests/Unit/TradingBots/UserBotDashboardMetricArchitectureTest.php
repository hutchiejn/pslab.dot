<?php

namespace Tests\Unit\TradingBots;

use Tests\TestCase;

class UserBotDashboardMetricArchitectureTest extends TestCase
{
    public function test_dashboard_metrics_are_queued_every_thirty_minutes(): void
    {
        $kernel = file_get_contents(app_path('Console/Kernel.php'));

        $this->assertStringContainsString(
            'new RefreshBotDashboardMetrics()',
            $kernel
        );
        $this->assertStringContainsString(
            '->everyThirtyMinutes()',
            $kernel
        );
        $this->assertStringContainsString(
            "'default', 'database'",
            $kernel
        );
    }

    public function test_metric_refresh_service_is_database_only_and_does_not_resolve_exchange_adapters(): void
    {
        $service = file_get_contents(
            app_path('Services/TradingBots/UserBotDashboardMetricService.php')
        );

        foreach ([
            'ExchangeManager',
            'ExchangeRegistry',
            'latestPrice(',
            'placeMarketOrder(',
            'Http::',
            'Guzzle',
        ] as $forbidden) {
            $this->assertStringNotContainsString(
                $forbidden,
                $service,
                "Dashboard metric refresh must remain DB-only; found {$forbidden}."
            );
        }

        $this->assertStringContainsString("join('bots'", $service);
        $this->assertStringContainsString("UserBotDashboardMetric::query()->upsert(", $service);
        $this->assertStringContainsString("'chart_data' => json_encode(", $service);
    }

    public function test_dashboard_uses_cached_metrics_with_read_only_fallback_when_stale(): void
    {
        $controller = file_get_contents(
            app_path('Http/Controllers/User/DashboardController.php')
        );
        $view = file_get_contents(
            resource_path('views/user/gallery/partials/activation-dashboard.blade.php')
        );

        $this->assertStringContainsString("'botDashboardMetric'", $controller);
        $this->assertStringContainsString("'botDashboardMetric' =>", $controller);
        $this->assertStringContainsString('readOnlySnapshotForUser', $controller);
        $this->assertStringContainsString('subMinutes(35)', $controller);
        $this->assertStringContainsString('Overall bot performance', $view);
        $this->assertStringContainsString('read-only fallback when refreshes are delayed', $view);
        $this->assertStringContainsString('Cumulative P&amp;L', $view);
        $this->assertStringContainsString('Monthly P&amp;L', $view);
        $this->assertStringContainsString('P&amp;L by Bot', $view);

        $userBundle = file_get_contents(resource_path('js/user.js'));
        $dashboardIndex = file_get_contents(resource_path('views/user/gallery/index.blade.php'));

        $this->assertStringContainsString('dashboard-bot-metrics.js', $userBundle);
        $this->assertStringContainsString('assets/vendor/libs/chartjs/chart.min.js', $dashboardIndex);

        $chartScript = file_get_contents(base_path('../assets/extra/js/dashboard-bot-metrics.js'));
        $this->assertStringContainsString('data.length === 0', $chartScript);
        $this->assertStringContainsString('Chart data is updating', $chartScript);
        $this->assertStringContainsString('setEmptyState(', $chartScript);
    }
}