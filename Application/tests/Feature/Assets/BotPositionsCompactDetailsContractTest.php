<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotPositionsCompactDetailsContractTest extends TestCase
{
    public function test_expanded_position_details_are_compact_and_preserve_protection_and_accounting(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'))
            . "\n" . file_get_contents(resource_path('views/user/bots/partials/position-explorer.blade.php'));
        $css = file_get_contents(base_path('../assets/extra/css/bot-positions-table.css'));

        $detailsStart = strpos($view, 'class="bot-trading-details-row bot-position-details-row d-none"');
        $this->assertNotFalse($detailsStart);
        $detailsEnd = strpos($view, '<tr data-bot-position-no-records>', $detailsStart);
        $this->assertNotFalse($detailsEnd);
        $details = substr($view, $detailsStart, $detailsEnd - $detailsStart);

        foreach ([
            'data-bot-position-details=', 'colspan="6"',
            'bot-position-detail-grid--compact', 'bot-position-protection-details--compact',
            'data-bot-position-protection-details', 'bot-protection-compact-line',
            'bot-protection-compact-leg--sl', 'bot-protection-compact-leg--tp',
            'Calculated trigger:', 'bot-protection-compact-source',
            'monitoring unverified', 'Historical settings',
            'Closed P&amp;L', 'Trading fee', 'Funding', 'Realized P&amp;L',
            'close_sync_error',
        ] as $marker) {
            $this->assertStringContainsString($marker, $details, $marker);
        }

        // Entry and size are already visible in the master position row.
        $this->assertStringNotContainsString('<span>Weighted entry</span>', $details);
        $this->assertStringNotContainsString('<span>Contracts</span>', $details);
        $this->assertStringNotContainsString('bot-protection-detail-card', $details);

        foreach (['.bot-position-detail-grid--compact',
            '.bot-position-protection-details--compact', '.bot-protection-compact-leg',
            '.bot-position-closed-breakdown', '@media (max-width: 575px)'] as $selector) {
            $this->assertStringContainsString($selector, $css, $selector);
        }
    }
}
