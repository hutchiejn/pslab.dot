<?php

namespace Tests\Feature;

use App\Models\Bot;
use Illuminate\Http\Request;
use Tests\TestCase;

class UserBreadcrumbTest extends TestCase
{
    public function test_user_breadcrumb_formats_hyphenated_url_segments_as_words(): void
    {
        $this->app->instance('request', Request::create('/user/exchange-accounts', 'GET'));

        $html = view('user.includes.breadcrumb')->render();

        $this->assertStringContainsString('Exchange Accounts', $html);
        $this->assertStringNotContainsString('Exchange-Accounts', $html);
    }

    public function test_bot_name_with_slashes_stays_in_one_breadcrumb_link(): void
    {
        $bot = new Bot(['hash' => 'example-bot-hash', 'name' => 'Test/Test/Test']);
        $request = Request::create(route('user.bots.edit', $bot));
        $route = app('router')->getRoutes()->match($request);
        $route->setParameter('bot', $bot);
        $request->setRouteResolver(fn () => $route);
        $this->app->instance('request', $request);

        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">'.view('user.includes.breadcrumb')->render());
        $xpath = new \DOMXPath($document);

        $this->assertSame(4, $xpath->query('//nav/ol/li')->length);
        $this->assertSame(1, $xpath->query('//a[. = "Test/Test/Test"]')->length);
        $this->assertSame(route('user.bots.show', $bot), $xpath->evaluate('string(//a[. = "Test/Test/Test"]/@href)'));
        $this->assertStringContainsString('›', $xpath->evaluate('string(//nav/ol/@style)'));
        $this->assertSame('Edit', $xpath->evaluate('normalize-space(//li[@aria-current="page"])'));
    }
}
