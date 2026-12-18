<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotDetailsPositionHistoryResponsiveContractTest extends TestCase
{
    public function test_position_rows_and_details_remain_present_with_mobile_labels(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'))
            . "\n" . file_get_contents(resource_path('views/user/bots/partials/position-explorer.blade.php'));

        foreach ([
            'data-bot-position-id="{{ $position->id }}"',
            'bot-position-list-scroll',
            'bot-position-history-context',
            'data-bot-mobile-label="Direction and account"',
            'data-bot-mobile-label="Price and contracts"',
            'data-bot-mobile-label="State and P&amp;L"',
            'data-bot-mobile-label="Times"',
            'bot-trading-details-row d-none',
            "nextElementSibling.classList.toggle('d-none')",
            '$positions->links()',
            'data-bot-position-status',
            'data-bot-position-pnl',
        ] as $marker) {
            $this->assertStringContainsString($marker, $view, $marker);
        }
    }

    public function test_responsive_styles_are_scoped_to_positions_and_not_all_tables(): void
    {
        $css = file_get_contents(base_path('../assets/extra/css/extra.css'));

        foreach ([
            '.bot-ui .bot-position-list-scroll',
            'max-height: 640px',
            '.bot-ui .bot-tab-list',
            'grid-template-columns: repeat(2, minmax(0, 1fr))',
            'tr[data-bot-position-id]',
            "grid-template-areas: 'direction status' 'price dates'",
            'tr.bot-trading-details-row:not(.d-none)',
        ] as $marker) {
            $this->assertStringContainsString($marker, $css, $marker);
        }
    }

    public function test_trading_controls_and_existing_tabs_are_unchanged(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));

        foreach ([
            'botDetailTabs', 'bot-positions-pane', 'bot-performance-breakdown-pane',
            'bot-activity-pane', 'bot-charts-pane', 'bot-shares-pane',
            'bot-sltp-pane', 'bot-schedule-history-pane', 'botSlTpForm',
            'botOpenPositionModal', 'botClosePositionConfirmModal', 'botScaleInModal',
            'botScheduleActionModal', 'rotateWebhookTokenForm',
        ] as $marker) {
            $this->assertStringContainsString($marker, $view, $marker);
        }
    }
}
