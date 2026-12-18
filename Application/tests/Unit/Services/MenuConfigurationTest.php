<?php

namespace Tests\Unit\Services;

use App\Services\Navigation\MenuConfiguration;
use App\Services\Navigation\PrimaryNavigation;
use App\Services\Navigation\NavigationPresentation;
use PHPUnit\Framework\TestCase;

final class MenuConfigurationTest extends TestCase
{
    private function record(string $name, string $link, string $audience = 'all', string $placement = 'auto', array $children = []): object
    {
        return (object) compact('name', 'link', 'audience', 'placement', 'children');
    }

    private function resolve(array $records, bool $signedIn = false, bool $available = true): array
    {
        return PrimaryNavigation::resolve($records, $available, true,
            'https://example.test/marketplace', 'https://example.test/copy-trading',
            'https://example.test/affiliates', 'Marketplace', 'Copy Trading', 'Affiliate', $signedIn);
    }

    public function test_hidden_configured_marketplace_is_not_reintroduced(): void
    {
        $records = [$this->record('Legacy market', '/scripts', 'hidden', 'primary')];
        self::assertNotContains('Marketplace', array_column($this->resolve($records), 'label'));
        self::assertNotContains('Marketplace', array_column($this->resolve($records, true), 'label'));
    }

    public function test_marketplace_availability_overrides_promotion(): void
    {
        $records = [$this->record('Market', '/marketplace', 'all', 'primary')];
        self::assertNotContains('Marketplace', array_column($this->resolve($records, true, false), 'label'));
    }

    public function test_group_visibility_and_explicit_placement(): void
    {
        $records = [$this->record('Group', '#', 'user', 'auto', [$this->record('Custom', '/custom', 'all', 'primary')])];
        self::assertNotContains('Group', array_column($this->resolve($records), 'label'));
        $group = array_values(array_filter($this->resolve($records, true), fn ($item) => $item['label'] === 'Group'))[0];
        self::assertSame('primary', $group['children'][0]['placement']);
    }

    public function test_explicit_promotions_respect_workspace_and_order(): void
    {
        $records = [$this->record('Second', '/second', 'all', 'primary'), $this->record('First', '/first', 'all', 'primary')];
        $links = ['dashboard' => '/dashboard', 'bots' => '/bots', 'learn' => '/learn'];
        $labels = ['dashboard' => 'Dashboard', 'bots' => 'Trading Bots', 'learn' => 'Learn', 'learning' => 'Learning', 'product' => 'Product', 'additional' => 'Additional', 'more' => 'More'];
        $items = NavigationPresentation::organize($this->resolve($records, true), true, $links, [], [], $labels);
        self::assertSame(['Dashboard', 'Trading Bots', 'Second', 'First'], array_slice(array_column($items, 'label'), 0, 4));
    }

    public function test_valid_reorder_and_rejection_of_incomplete_tree(): void
    {
        self::assertSame([
            2 => ['parent_id' => null, 'order' => 1],
            1 => ['parent_id' => 2, 'order' => 1],
        ], MenuConfiguration::reorder([['id' => 2, 'children' => [['id' => 1]]]], [1, 2]));
        $this->expectException(\InvalidArgumentException::class);
        MenuConfiguration::reorder([['id' => 1]], [1, 2]);
    }

    public function test_unsafe_link_schemes_are_rejected(): void
    {
        self::assertTrue(MenuConfiguration::safeLink('/learn'));
        self::assertTrue(MenuConfiguration::safeLink('https://example.test/learn'));
        self::assertFalse(MenuConfiguration::safeLink('javascript:alert(1)'));
        self::assertFalse(MenuConfiguration::safeLink('//other.test'));
        self::assertFalse(MenuConfiguration::safeLink('/\\other.test'));
    }
}
