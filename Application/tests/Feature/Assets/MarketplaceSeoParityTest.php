<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplaceSeoParityTest extends TestCase
{
    public function test_bot_model_and_admin_editor_expose_marketplace_seo_fields(): void
    {
        $model = file_get_contents(app_path('Models/Bot.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Admin/TradingBotController.php'));
        $editor = file_get_contents(resource_path('views/admin/bots/public-edit.blade.php'));

        foreach ([
            "'public_short_description'",
            "'public_seo_keywords'",
        ] as $field) {
            $this->assertStringContainsString($field, $model);
            $this->assertStringContainsString($field, $controller);
        }

        foreach ([
            'Public Short Description',
            'name="public_short_description"',
            'SEO Keywords',
            'name="public_seo_keywords"',
            'Recommended: 50-160 characters',
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $editor);
        }
    }

    public function test_marketplace_index_has_page_metadata_and_list_structured_data(): void
    {
        $view = file_get_contents(resource_path('views/public-bots/index.blade.php'));

        foreach ([
            "@section('title', 'Trading Bots Marketplace')",
            "@section('description', \$marketplaceSeoDescription)",
            "@section('keywords', \$marketplaceSeoKeywords)",
            "@section('canonical', \$marketplaceCanonicalUrl)",
            '<x-seo.structured-data type="webpage-list"',
            '<x-seo.structured-data type="breadcrumb"',
            '$bot->public_short_description',
            "'url' => route('public-bots.show', \$bot->public_slug)",
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $view);
        }
    }

    public function test_marketplace_detail_prefers_short_description_and_has_complete_social_metadata(): void
    {
        $view = file_get_contents(resource_path('views/public-bots/show.blade.php'));

        foreach ([
            '$bot->public_short_description',
            '$bot->public_seo_keywords',
            "@section('description', \$marketplaceShareDescription)",
            "@section('keywords', \$marketplaceSeoKeywords)",
            "@section('og_image', \$marketplaceShareImage)",
            "@section('twitter_card', 'summary_large_image')",
            "@section('canonical', \$marketplaceShareUrl)",
            '<x-seo.structured-data type="software"',
            '<x-seo.structured-data type="breadcrumb"',
            "'url' => \$marketplaceShareUrl",
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $view);
        }
    }

    public function test_seo_helper_supports_urls_for_software_and_item_list_entries(): void
    {
        $helper = file_get_contents(app_path('Helpers/SeoHelper.php'));

        $this->assertStringContainsString(
            "\$schema['url'] = \$data['url'];",
            $helper
        );

        $this->assertStringContainsString(
            "\$itemSchema['url'] = \$item['url'];",
            $helper
        );

        $this->assertStringContainsString(
            "\$itemSchema['screenshot'] = \$item['screenshot'];",
            $helper
        );
    }

    public function test_migration_adds_nullable_marketplace_seo_columns(): void
    {
        $migration = file_get_contents(
            database_path('migrations/2026_08_21_131700_add_marketplace_seo_fields_to_bots_table.php')
        );

        foreach ([
            "string('public_short_description', 200)",
            "string('public_seo_keywords', 500)",
            '->nullable()',
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $migration);
        }
    }
}