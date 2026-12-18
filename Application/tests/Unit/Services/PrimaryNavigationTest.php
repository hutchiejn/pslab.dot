<?php

namespace Tests\Unit\Services;

use App\Services\Navigation\PrimaryNavigation;
use PHPUnit\Framework\TestCase;

class PrimaryNavigationTest extends TestCase
{
    private function record(string $name, string $link, array $children = []): object
    {
        return (object) ['name' => $name, 'link' => $link, 'children' => $children];
    }

    private function resolve(array $records, bool $available = true, bool $public = true): array
    {
        return PrimaryNavigation::resolve($records, $available, $public,
            'https://example.test/marketplace', 'https://example.test/copy-trading',
            'https://example.test/affiliates', 'Marketplace', 'Copy Trading', 'Affiliate');
    }

    public function test_order_and_custom_links_are_preserved(): void
    {
        $items = $this->resolve([$this->record('Scripts', '/scripts'), $this->record('Pricing', '/pricing'),
            $this->record('More', '/', [$this->record('Blog', '/blog')])]);
        self::assertSame(['Copy Trading', 'Marketplace', 'Pricing', 'Affiliate', 'More'], array_column($items, 'label'));
        self::assertSame('/blog', $items[4]['children'][0]['url']);
    }

    public function test_availability_and_duplicate_aliases_apply_to_nested_links(): void
    {
        $records = [$this->record('Translated legacy label', '/scripts'), $this->record('More', '/', [
            $this->record('Market', '/marketplace?source=menu'), $this->record('Custom', '/custom')])];
        $enabled = $this->resolve($records, true, false);
        self::assertSame(['Marketplace', 'More'], array_column($enabled, 'label'));
        self::assertSame(['Custom'], array_column($enabled[1]['children'], 'label'));
        $disabled = $this->resolve($records, false, false);
        self::assertSame(['More'], array_column($disabled, 'label'));
        self::assertSame(['Custom'], array_column($disabled[0]['children'], 'label'));
    }

    public function test_existing_nested_affiliate_and_copy_links_are_not_duplicated(): void
    {
        $items = $this->resolve([$this->record('More', '/', [
            $this->record('Affiliate', '/affiliates'), $this->record('Copy', '/copy-trading')])], false);
        self::assertSame(['More'], array_column($items, 'label'));
        self::assertSame(['Affiliate', 'Copy'], array_column($items[0]['children'], 'label'));
    }

    public function test_current_link_does_not_match_external_or_query_links(): void
    {
        self::assertTrue(PrimaryNavigation::isCurrent('/tools/', 'https://example.test/tools'));
        self::assertFalse(PrimaryNavigation::isCurrent('https://other.test/tools', 'https://example.test/tools'));
        self::assertFalse(PrimaryNavigation::isCurrent('//other.test/tools', 'https://example.test/tools'));
        self::assertFalse(PrimaryNavigation::isCurrent('/tools?q=1', 'https://example.test/tools'));
    }
}
