<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplaceTerminologyTest extends TestCase
{
    public function test_public_and_user_navigation_use_marketplace_label(): void
    {
        foreach (['includes/navbar', 'user/includes/navbar'] as $entry) {
            $this->assertStringContainsString("includes.navigation.shared", file_get_contents(resource_path("views/{$entry}.blade.php")));
        }
        $primary = file_get_contents(resource_path('views/includes/navigation/primary.blade.php'));
        $this->assertStringContainsString("lang('Marketplace')", $primary);
        $this->assertStringNotContainsString("lang('Public Bots')", $primary);
        $this->assertStringContainsString("route('public-bots.index')", $primary);
    }

    public function test_marketplace_pages_use_consistent_customer_facing_terminology(): void
    {
        $index = file_get_contents(
            resource_path('views/public-bots/index.blade.php')
        );

        $show = file_get_contents(
            resource_path('views/public-bots/show.blade.php')
        );

        $this->assertStringContainsString(
            'Trading Bots Marketplace',
            $index
        );

        $this->assertStringContainsString(
            'Browse, compare, and copy marketplace bots through your own exchange account.',
            $index
        );

        $this->assertStringContainsString(
            'No marketplace bots found',
            $index
        );

        $this->assertStringNotContainsString(
            'No public bots found',
            $index
        );

        $this->assertStringContainsString(
            '>Marketplace</a>',
            $show
        );

        $this->assertStringContainsString(
            '>Marketplace Bot</p>',
            $show
        );

        $this->assertStringContainsString(
            '>Related Marketplace Bots</h2>',
            $show
        );

        $this->assertStringNotContainsString(
            '>Public Bots</a>',
            $show
        );

        $this->assertStringNotContainsString(
            '>Public Parent Bot</p>',
            $show
        );

        $this->assertStringNotContainsString(
            '>Related Public Bots</h2>',
            $show
        );

        // Existing internal route names are intentionally preserved; the public URL is /marketplace.
        $this->assertStringContainsString(
            "route('public-bots.index')",
            $show
        );
    }

    public function test_marketplace_translation_key_is_preseeded(): void
    {
        foreach (['en', 'fr'] as $locale) {
            $translations = file_get_contents(
                base_path("lang/{$locale}/general.php")
            );

            $this->assertStringContainsString(
                "'marketplace' => 'Marketplace',",
                $translations
            );

            $this->assertStringNotContainsString(
                "'public_bots' => 'Public Bots',",
                $translations
            );
        }
    }
}