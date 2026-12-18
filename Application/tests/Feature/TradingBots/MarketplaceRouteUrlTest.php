<?php

namespace Tests\Feature\TradingBots;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MarketplaceRouteUrlTest extends TestCase
{
    public function test_marketplace_is_the_canonical_public_bot_url(): void
    {
        $index = Route::getRoutes()->getByName('public-bots.index');
        $show = Route::getRoutes()->getByName('public-bots.show');
        $copy = Route::getRoutes()->getByName('public-bots.copy');

        $this->assertNotNull($index);
        $this->assertNotNull($show);
        $this->assertNotNull($copy);

        $this->assertStringEndsWith(
            'marketplace',
            trim($index->uri(), '/')
        );

        $this->assertStringEndsWith(
            'marketplace/{slug}',
            trim($show->uri(), '/')
        );

        $this->assertStringEndsWith(
            'marketplace/{slug}/copy',
            trim($copy->uri(), '/')
        );

        $this->assertStringNotContainsString(
            'bots/public',
            $index->uri()
        );

        $this->assertStringNotContainsString(
            'bots/public',
            $show->uri()
        );

        $this->assertStringNotContainsString(
            'bots/public',
            $copy->uri()
        );
    }

    public function test_route_helpers_generate_marketplace_urls(): void
    {
        $indexUrl = route(
            'public-bots.index',
            [],
            false
        );

        $showUrl = route(
            'public-bots.show',
            ['slug' => 'example-bot'],
            false
        );

        $copyUrl = route(
            'public-bots.copy',
            ['slug' => 'example-bot'],
            false
        );

        $this->assertStringContainsString(
            '/marketplace',
            $indexUrl
        );

        $this->assertStringContainsString(
            '/marketplace/example-bot',
            $showUrl
        );

        $this->assertStringContainsString(
            '/marketplace/example-bot/copy',
            $copyUrl
        );

        $this->assertStringNotContainsString(
            '/bots/public',
            $indexUrl
        );

        $this->assertStringNotContainsString(
            '/bots/public',
            $showUrl
        );

        $this->assertStringNotContainsString(
            '/bots/public',
            $copyUrl
        );
    }

    public function test_legacy_urls_are_kept_as_compatibility_routes(): void
    {
        $routes = Route::getRoutes();

        $legacyIndex = $routes->match(
            \Illuminate\Http\Request::create(
                '/bots/public',
                'GET'
            )
        );

        $legacyShow = $routes->match(
            \Illuminate\Http\Request::create(
                '/bots/public/example-bot',
                'GET'
            )
        );

        $legacyCopy = $routes->match(
            \Illuminate\Http\Request::create(
                '/bots/public/example-bot/copy',
                'POST'
            )
        );

        $this->assertStringContainsString(
            'redirectLegacyIndex',
            $legacyIndex->getActionName()
        );

        $this->assertStringContainsString(
            'redirectLegacyShow',
            $legacyShow->getActionName()
        );

        $this->assertStringContainsString(
            'PublicBotController@copy',
            $legacyCopy->getActionName()
        );
    }
}