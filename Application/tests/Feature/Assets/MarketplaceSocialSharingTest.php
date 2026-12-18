<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplaceSocialSharingTest extends TestCase
{
    public function test_marketplace_detail_reuses_script_share_panel_component(): void
    {
        $show = file_get_contents(
            resource_path('views/public-bots/show.blade.php')
        );

        $this->assertStringContainsString(
            'Marketplace Share panel: same component used by script details.',
            $show
        );

        $this->assertStringContainsString(
            "partials.share-buttons",
            $show
        );

        $this->assertStringContainsString(
            "'link' => \$marketplaceShareUrl",
            $show
        );

        $this->assertStringContainsString(
            "'title' => \$marketplaceShareTitle",
            $show
        );

        $this->assertStringContainsString(
            "'image' => \$marketplaceShareImage",
            $show
        );

        $this->assertStringContainsString(
            'class="btn btn-outline-purple ldp-btn-gradient btn-sm w-100 copy-link-btn"',
            $show
        );
    }

    public function test_marketplace_social_metadata_prefers_bot_preview_image(): void
    {
        $show = file_get_contents(
            resource_path('views/public-bots/show.blade.php')
        );

        $this->assertStringContainsString(
            '$bot->getPreviewImageUrl()',
            $show
        );

        $this->assertStringContainsString(
            '$marketplaceShareScreenshots[0] ?? null',
            $show
        );

        $this->assertStringContainsString(
            "@section('og_image', \$marketplaceShareImage)",
            $show
        );

        $this->assertStringContainsString(
            "@section('twitter_card', 'summary_large_image')",
            $show
        );

        $this->assertStringContainsString(
            "@section('canonical', \$marketplaceShareUrl)",
            $show
        );
    }

    public function test_shared_social_buttons_support_explicit_pinterest_thumbnail(): void
    {
        $partial = file_get_contents(
            resource_path('views/partials/share-buttons.blade.php')
        );

        foreach ([
            'social-facebook',
            'social-x',
            'social-linkedin',
            'social-whatsapp',
            'social-pinterest',
        ] as $social) {
            $this->assertStringContainsString(
                $social,
                $partial
            );
        }

        $this->assertStringContainsString(
            '$shareImage = !empty($image)',
            $partial
        );

        $this->assertStringContainsString(
            '&media={{ rawurlencode($shareImage) }}',
            $partial
        );

        $this->assertStringContainsString(
            '&description={{ $encodedShareTitle }}',
            $partial
        );
    }

    public function test_global_meta_supports_large_page_specific_social_cards(): void
    {
        $meta = file_get_contents(
            resource_path('views/configurations/metaTags.blade.php')
        );

        $this->assertStringContainsString(
            '$twitterCard = trim((string) $__env->yieldContent(\'twitter_card\')) ?: \'summary\';',
            $meta
        );

        $this->assertStringContainsString(
            '<meta property="og:image" content="{{ $ogImage }}">',
            $meta
        );

        $this->assertStringContainsString(
            '<meta property="og:image:alt" content="{{ $title }}">',
            $meta
        );

        $this->assertStringContainsString(
            '<meta name="twitter:card" content="{{ $twitterCard }}">',
            $meta
        );

        $this->assertStringContainsString(
            '<meta name="twitter:image" content="{{ $ogImage }}">',
            $meta
        );

        $this->assertStringContainsString(
            '@if($customOgImage === \'\')',
            $meta
        );
    }

    public function test_marketplace_copy_link_has_its_own_small_handler_without_loading_script_view_js(): void
    {
        $show = file_get_contents(
            resource_path('views/public-bots/show.blade.php')
        );

        $this->assertStringContainsString(
            'Marketplace social-share copy-link handler.',
            $show
        );

        $this->assertStringContainsString(
            "document.querySelector('.marketplace-share-card .copy-link-btn')",
            $show
        );

        $this->assertStringContainsString(
            'navigator.clipboard.writeText(value)',
            $show
        );

        $this->assertStringNotContainsString(
            "assets/extra/js/script-view.js",
            $show
        );
    }
}