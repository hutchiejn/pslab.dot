<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class UserBotDashboardMetricStatusToneTest extends TestCase
{
    public function test_dashboard_view_maps_pnl_and_win_rate_to_status_tones(): void
    {
        $view = str_replace(
            "\r\n",
            "\n",
            file_get_contents(resource_path('views/user/gallery/partials/activation-dashboard.blade.php'))
        );

        foreach ([
            '$overallBotPnlTone = $overallBotPnl > 0',
            "? 'acx-stat-card-ok'",
            ': ($overallBotPnl < 0 ? \'acx-stat-card-danger\' : \'acx-stat-card-accent\')',
            '$overallBotPnlValueClass = $overallBotPnl > 0',
            '$overallBotWinRateTone = is_null($overallBotWinRate)',
            "? 'acx-stat-card-accent'",
            "? 'acx-stat-card-danger'",
            ': ($overallBotWinRate < 50 ? \'acx-stat-card-warn\' : \'acx-stat-card-ok\')',
            '$overallBotWinRateValueClass = is_null($overallBotWinRate)',
            "? 'text-danger'",
            ': ($overallBotWinRate < 50 ? \'text-warning\' : \'text-success\')',
            'class="bot-metric {{ $overallBotPnlTone }} h-100"',
            'class="acx-stat-value {{ $overallBotPnlValueClass }}"',
            'class="bot-metric {{ $overallBotWinRateTone }} h-100"',
            'class="acx-stat-value {{ $overallBotWinRateValueClass }}"',
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $view);
        }
    }

    public function test_dashboard_css_includes_red_danger_top_border_tone(): void
    {
        $css = file_get_contents(base_path('../assets/extra/css/extra.css'));

        $this->assertStringContainsString(
            '.acx-dashboard .acx-stat-card-danger {',
            $css
        );

        $this->assertStringContainsString(
            '--acx-stat-top-start: rgba(239, 68, 68, 0.96);',
            $css
        );

        $this->assertStringContainsString(
            '--acx-stat-top-end: rgba(220, 38, 38, 0.74);',
            $css
        );
    }

    public function test_light_theme_preserves_dashboard_status_tones_and_value_colors(): void
    {
        $css = file_get_contents(base_path('../assets/main/css/light-theme.css'));

        foreach ([
            '.acx-stat-card-ok { --acx-stat-color: var(--ui-success); }',
            '.acx-stat-card-warn { --acx-stat-color: var(--ui-warning); }',
            '.acx-stat-card-danger { --acx-stat-color: var(--ui-danger); }',
            '.acx-stat-value.text-success { color: var(--ui-success) !important; }',
            '.acx-stat-value.text-warning { color: var(--ui-warning) !important; }',
            '.acx-stat-value.text-danger { color: var(--ui-danger) !important; }',
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $css);
        }
    }
}
