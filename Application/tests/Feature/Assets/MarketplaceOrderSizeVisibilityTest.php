<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplaceOrderSizeVisibilityTest extends TestCase
{
    public function test_marketplace_detail_does_not_expose_parent_bot_order_size(): void
    {
        $view = file_get_contents(
            resource_path('views/public-bots/show.blade.php')
        );

        $this->assertStringContainsString(
            'Ticket 003: Order Size is intentionally hidden from public Marketplace visitors.',
            $view
        );

        $this->assertStringNotContainsString(
            '<dt>Order Size</dt>',
            $view
        );

        $this->assertStringNotContainsString(
            '$bot->order_size',
            $view
        );
    }

    public function test_other_public_configuration_fields_remain_visible(): void
    {
        $view = file_get_contents(
            resource_path('views/public-bots/show.blade.php')
        );

        foreach ([
            '<dt>Symbol</dt>',
            '<dt>Exchange</dt>',
            '<dt>Market</dt>',
            '<dt>Investment Type</dt>',
            '<dt>Leverage</dt>',
            '<dt>SL/TP</dt>',
            '<dt>Copiers</dt>',
        ] as $field) {
            $this->assertStringContainsString(
                $field,
                $view
            );
        }
    }

    public function test_copy_action_remains_available(): void
    {
        $view = file_get_contents(
            resource_path('views/public-bots/show.blade.php')
        );

        $this->assertStringContainsString(
            "route('public-bots.copy', \$bot->public_slug)",
            $view
        );

        $this->assertStringContainsString(
            'Copy to My Account',
            $view
        );
    }
}