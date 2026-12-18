<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotDetailsAnalyticalMobileVisibilityContractTest extends TestCase
{
    public function test_mobile_activity_cards_override_legacy_table_minimum_width(): void
    {
        $css = file_get_contents(base_path('../assets/extra/css/extra.css'));
        $this->assertStringContainsString('.bot-ui .table-responsive.bot-detail-table-scroll.bot-activity-history', $css);
        $this->assertStringContainsString('.bot-ui .bot-detail-table-scroll.bot-activity-history > .bot-table.bot-activity-table', $css);
        $this->assertStringContainsString('min-width: 0 !important;', $css);
        $this->assertStringContainsString("grid-template-areas: 'event event' 'time category' 'result details';", str_replace('"', "'", $css));
    }

    public function test_mobile_closed_pnl_history_has_full_value_access_without_horizontal_scroll(): void
    {
        $css = file_get_contents(base_path('../assets/extra/css/extra.css'));
        $blade = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $this->assertStringContainsString('#bot-closed-pnl-chart-pane .table-responsive.bot-detail-table-scroll', $css);
        $this->assertStringContainsString('grid-template-areas: "date pnl" "event pnl";', $css);
        $this->assertStringContainsString('grid-area: pnl;', $css);
        foreach (['botClosedPnlChart', '$closedPnlEntries', 'Realized P&amp;L', 'id="detailsModal"'] as $marker) {
            $this->assertStringContainsString($marker, $blade);
        }
    }

    public function test_trading_controls_and_phase4_gate_are_not_changed_by_mobile_styles(): void
    {
        $blade = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        foreach (['botSlTpForm', 'botScaleInForm', 'botScheduleActionForm', 'botOpenPositionModal', 'rotateWebhookTokenForm'] as $marker) {
            $this->assertStringContainsString($marker, $blade);
        }
    }
}
