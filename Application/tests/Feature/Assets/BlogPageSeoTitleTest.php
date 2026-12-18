<?php

namespace Tests\Feature\Assets;

use App\Models\Settings;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BlogPageSeoTitleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value');
            $table->timestamps();
        });
        Schema::create('seo_configurations', function (Blueprint $table) {
            $table->id();
            $table->string('lang');
        });
        DB::table('settings')->insert([
            ['key' => 'general', 'value' => json_encode(['site_name' => 'Tradeless'])],
            ['key' => 'colors', 'value' => json_encode(['primary_color' => '#6f42c1'])],
        ]);
        Settings::flushCache();
        (new \ReflectionProperty(Settings::class, 'settingsTableExists'))->setValue(null, null);
    }

    protected function tearDown(): void
    {
        Settings::flushCache();
        (new \ReflectionProperty(Settings::class, 'settingsTableExists'))->setValue(null, null);
        parent::tearDown();
    }

    public static function contentPages(): array
    {
        return [
            'blog index' => ['/blog', 'Blog'],
            'blog categories' => ['/blog/categories', 'Blog categories'],
            'blog article' => ['/blog/articles/example', 'How to Use Risk Management With TradingView Strategies'],
            'cms page' => ['/example-page', 'About our automation platform'],
            'escaped title' => ['/blog/articles/example', 'Signals & "Risk" <Guide>'],
        ];
    }

    #[DataProvider('contentPages')]
    public function test_content_titles_have_no_brand_prefix_in_browser_and_social_metadata(string $path, string $title): void
    {
        $head = $this->renderHead($path, $title);

        $this->assertSame($title, $head->evaluate('string(//title)'));
        foreach (['//meta[@name="title"]', '//meta[@property="og:title"]', '//meta[@name="twitter:title"]'] as $selector) {
            $this->assertSame($title, $head->evaluate('string(' . $selector . '/@content)'));
        }
        $this->assertSame('Tradeless', $head->evaluate('string(//meta[@property="og:site_name"]/@content)'));
        $this->assertSame(0, $head->query('//guide')->length);
        $this->assertSame(0, $head->query('//link[@hreflang="x-default"]')->length);
        $this->assertSame(1, $head->query('//link[@rel="apple-touch-icon"]')->length);
        $this->assertSame('https://tradeless.app/images/favicon.png', $head->evaluate('string(//link[@rel="apple-touch-icon"]/@href)'));
    }

    public function test_other_routes_keep_their_existing_branded_titles(): void
    {
        $head = $this->renderHead('/pricing', 'Pricing');

        $this->assertSame('Tradeless — Pricing', $head->evaluate('string(//title)'));
        $this->assertSame('Tradeless - Pricing', $head->evaluate('string(//meta[@property="og:title"]/@content)'));
    }

    public function test_an_empty_content_title_keeps_the_site_name_fallback(): void
    {
        $head = $this->renderHead('/example-page', '');

        $this->assertSame('Tradeless', $head->evaluate('string(//title)'));
        $this->assertSame('Tradeless', $head->evaluate('string(//meta[@name="title"]/@content)'));
    }

    private function renderHead(string $path, string $title): DOMXPath
    {
        $request = Request::create($path);
        $route = app('router')->getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route);
        $this->app->instance('request', $request);
        $factory = app('view');
        $factory->startSection('title', $title);
        $html = $factory->make('global.head', [
            'settings' => (object) ['general' => (object) ['site_name' => 'Tradeless']],
        ])->render();

        $document = new DOMDocument();
        $document->loadHTML('<html><head>' . $html . '</head></html>', LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}
