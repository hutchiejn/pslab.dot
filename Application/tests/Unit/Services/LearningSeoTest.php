<?php

namespace Tests\Unit\Services;

use App\Services\Blog\LearningSeo;
use PHPUnit\Framework\TestCase;

class LearningSeoTest extends TestCase
{
    public function test_menu_discovery_paths_are_managed_by_the_authoritative_sitemap(): void
    {
        $clusters = ['cryptocurrencies', 'crypto-exchanges', 'trading-indicators', 'tradingview-automation'];
        foreach (['/learn', '/learn?q=bitcoin', '/learn?page=2', '/cryptocurrencies/bitcoin', '/crypto-exchanges/old-slug', '/trading-indicators/rsi?ref=nav', '/tradingview-automation/', '/blog/articles/old-slug', '/blog?search=bitcoin', '/blog/articles?topic=cryptocurrencies', '/blog/categories/news?page=2'] as $url) {
            $this->assertTrue(LearningSeo::isManagedDiscoveryPath('https://example.com'.$url, $clusters));
        }
        foreach (['/learning', '/tools', '/blog', '/blog/articles', '/blog/categories/news'] as $url) {
            $this->assertFalse(LearningSeo::isManagedDiscoveryPath($url, $clusters));
        }
    }

    public function test_json_ld_does_not_invent_author_or_dates_and_escapes_script_termination(): void
    {
        $title = '</script><script>alert(1)</script>';
        $schema = LearningSeo::article($title, 'https://example.com/guide', 'Summary', 'en', null);
        $json = LearningSeo::json($schema);
        $this->assertStringNotContainsString('</script>', $json);
        $this->assertSame($schema, json_decode($json, true, 512, JSON_THROW_ON_ERROR));
        $this->assertArrayNotHasKey('author', $schema);
        $this->assertArrayNotHasKey('datePublished', $schema);
        $this->assertArrayNotHasKey('image', $schema);
        $collection = LearningSeo::collection('Learn', 'https://example.com/learn', [5 => ['name' => $title, 'url' => 'https://example.com/guide']]);
        $this->assertSame(1, $collection['mainEntity']['itemListElement'][0]['position']);
    }
}
