<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Models\User;
use Tests\TestCase;

class PublicBotMetricsAuthenticationGateTest extends TestCase
{
    public function test_bot_metrics_are_public_by_default_and_auth_only_when_enabled(): void
    {
        $bot = new Bot();
        $bot->public_metrics_require_auth = false;

        $this->assertTrue($bot->canShowPublicMetricsTo(null));

        $bot->public_metrics_require_auth = true;

        $this->assertFalse($bot->canShowPublicMetricsTo(null));
        $this->assertTrue($bot->canShowPublicMetricsTo(new User()));
    }

    public function test_admin_public_bot_list_exposes_per_bot_metrics_access_switch(): void
    {
        $routes = file_get_contents(base_path('routes/admin.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Admin/TradingBotController.php'));
        $view = file_get_contents(resource_path('views/admin/bots/public.blade.php'));

        $this->assertStringContainsString(
            "name('public.metrics-visibility')",
            $routes
        );

        $this->assertStringContainsString(
            'public function updatePublicMetricsVisibility(Request $request, Bot $bot)',
            $controller
        );

        foreach ([
            'Metrics Access',
            "route('admin.trading-bots.public.metrics-visibility', \$bot)",
            'name="public_metrics_require_auth"',
            'Sign-in required',
            'Public',
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $view);
        }
    }

    public function test_guest_locked_detail_does_not_build_public_performance_payload(): void
    {
        $controller = str_replace(
            "\r\n",
            "\n",
            file_get_contents(app_path('Http/Controllers/PublicBotController.php'))
        );

        $this->assertStringContainsString(
            '$canViewPublicMetrics = $bot->canShowPublicMetricsTo($request->user());',
            $controller
        );

        $this->assertStringContainsString(
            '$publicBotPerformance = $canViewPublicMetrics' . "\n"
                . '            ? $publicBotPerformanceService->data($bot)' . "\n"
                . '            : [];',
            $controller
        );
    }

    public function test_marketplace_cards_and_detail_use_authenticated_metrics_gate(): void
    {
        $index = file_get_contents(resource_path('views/public-bots/index.blade.php'));
        $tabs = file_get_contents(resource_path('views/public-bots/partials/performance-tabs.blade.php'));
        $lock = file_get_contents(resource_path('views/public-bots/partials/performance-auth-lock.blade.php'));

        $this->assertStringContainsString(
            '$canViewMetrics = $bot->canShowPublicMetricsTo(request()->user());',
            $index
        );

        $this->assertStringContainsString('@if ($canViewMetrics)', $index);
        $this->assertStringContainsString('to view metrics', $index);

        $this->assertStringContainsString(
            '$canViewPublicMetrics = $bot->canShowPublicMetricsTo(request()->user());',
            $tabs
        );

        $this->assertGreaterThanOrEqual(
            3,
            substr_count($tabs, "public-bots.partials.performance-auth-lock")
        );

        $this->assertStringContainsString(
            'Sign in to view performance',
            $lock
        );

        $this->assertStringContainsString(
            'Performance metrics and trade data are available to signed-in users.',
            $lock
        );

        $this->assertStringContainsString(
            "route('login')",
            $lock
        );
    }

    public function test_copier_count_remains_public_but_copier_pnl_is_gated(): void
    {
        $index = file_get_contents(resource_path('views/public-bots/index.blade.php'));
        $tabs = file_get_contents(resource_path('views/public-bots/partials/performance-tabs.blade.php'));

        $this->assertStringContainsString(
            '{{ (int) $bot->marketplace_copiers_count }}',
            $index
        );

        $this->assertStringContainsString(
            '<small>Copier PNL</small>',
            $tabs
        );

        $this->assertStringContainsString(
            'Sign in to view',
            $tabs
        );
    }

    public function test_migration_adds_auth_required_boolean_with_existing_public_default(): void
    {
        $migration = file_get_contents(
            database_path('migrations/2026_08_21_121900_add_public_metrics_require_auth_to_bots_table.php')
        );

        $this->assertStringContainsString(
            "boolean('public_metrics_require_auth')",
            $migration
        );

        $this->assertStringContainsString(
            '->default(false)',
            $migration
        );
    }
}