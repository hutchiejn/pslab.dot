<?php

namespace App\Services\Navigation;

/** Builds the shared menu without querying the database or making access decisions. */
final class PrimaryNavigation
{
    public static function resolve(
        iterable $records,
        bool $marketplaceAvailable,
        bool $includePublicExtras,
        string $marketplaceUrl,
        string $copyUrl,
        string $affiliateUrl,
        string $marketplaceLabel,
        string $copyLabel,
        string $affiliateLabel,
        bool $signedIn = false,
    ): array {
        $items = [];
        $marketplaceInserted = false;
        $marketplaceConfigured = false;
        $affiliatePresent = false;
        $copyPresent = false;
        // Materialize once to allow scanning even if a generator was supplied.
        $records = is_array($records) ? $records : iterator_to_array($records, false);

        foreach ($records as $record) {
            foreach ([$record, ...($record->children ?? [])] as $entry) {
                $marketplaceConfigured = $marketplaceConfigured || self::marketplaceLink((string) $entry->link, $marketplaceUrl);
                $affiliatePresent = $affiliatePresent || self::matches((string) $entry->link, $affiliateUrl)
                    || rtrim((string) $entry->link, '/') === '/affiliates';
                $copyPresent = $copyPresent || self::matches((string) $entry->link, $copyUrl)
                    || rtrim((string) $entry->link, '/') === '/copy-trading';
            }
        }

        if ($includePublicExtras && !$copyPresent) {
            $items[] = self::link($copyLabel, $copyUrl);
        }

        $resolveLink = static function (object $record, bool $group = false) use ($marketplaceAvailable, $marketplaceUrl, $marketplaceLabel, $signedIn, &$marketplaceInserted): ?array {
            $url = (string) $record->link;
            if (!MenuConfiguration::visible($record, $signedIn)) {
                return null;
            }
            // The old /scripts slot is a compatibility alias, regardless of language.
            $isMarketplace = self::marketplaceLink($url, $marketplaceUrl);
            if ($isMarketplace) {
                if (!$marketplaceAvailable || $marketplaceInserted) {
                    return null;
                }
                $marketplaceInserted = true;
                return self::withPlacement(self::link($marketplaceLabel, $marketplaceUrl), $record);
            }
            // Group placeholders are never rendered as links. Preserve safe children
            // of older groups that stored a non-link placeholder.
            if (!MenuConfiguration::safeLink($url)) {
                if (!$group) {
                    return null;
                }
                $url = '#';
            }
            return self::withPlacement(self::link((string) $record->name, $url), $record);
        };

        foreach ($records as $record) {
            if ($includePublicExtras && !$affiliatePresent && MenuConfiguration::visible($record, $signedIn) && strtolower(trim((string) $record->name)) === 'more') {
                $items[] = self::link($affiliateLabel, $affiliateUrl);
                $affiliatePresent = true;
            }
            $children = $record->children ?? [];
            $item = $resolveLink($record, count($children) > 0);
            if ($item === null) {
                continue;
            }
            // Marketplace is a single canonical link, not a CMS dropdown.
            if (self::matches($item['url'], $marketplaceUrl)) {
                $items[] = $item;
                continue;
            }
            $hadChildren = false;
            foreach ($children as $child) {
                $hadChildren = true;
                $resolved = $resolveLink($child);
                if ($resolved !== null) {
                    $item['children'][] = $resolved;
                }
            }
            // Do not turn a hidden-only dropdown into an unrelated parent link.
            if (!$hadChildren || $item['children'] !== []) {
                $items[] = $item;
            }
        }
        if ($marketplaceAvailable && !$marketplaceInserted && !$marketplaceConfigured) {
            $items[] = self::link($marketplaceLabel, $marketplaceUrl);
        }
        if ($includePublicExtras && !$affiliatePresent) {
            $items[] = self::link($affiliateLabel, $affiliateUrl);
        }
        return $items;
    }

    public static function hasDestination(iterable $records, string $url): bool
    {
        foreach ($records as $record) {
            foreach ([$record, ...($record->children ?? [])] as $entry) {
                if (self::matches((string) $entry->link, $url)) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function marketplaceLink(string $url, string $marketplaceUrl): bool
    {
        $pathOnly = preg_split('/[?#]/', $url, 2)[0];
        $legacyUrl = preg_replace('~/[^/]+$~', '/scripts', $marketplaceUrl);
        return self::matches($pathOnly, $marketplaceUrl) || self::matches($pathOnly, $legacyUrl)
            || in_array(rtrim($pathOnly, '/'), ['/scripts', '/marketplace'], true);
    }

    private static function withPlacement(array $item, object $record): array
    {
        $placement = $record->placement ?? 'auto';
        if (in_array($placement, ['primary', 'more'], true)) {
            $item['placement'] = $placement;
        }
        return $item;
    }

    public static function isCurrent(string $link, string $currentUrl): bool
    {
        return self::matches($link, $currentUrl);
    }

    private static function link(string $label, string $url): array
    {
        return ['label' => $label, 'url' => $url, 'children' => []];
    }

    private static function matches(string $link, string $canonical): bool
    {
        if ($link === '' || $canonical === '' || str_contains($link, '?') || str_contains($link, '#')) {
            return false;
        }
        if (str_starts_with($link, '/') && !str_starts_with($link, '//')) {
            $path = parse_url($canonical, PHP_URL_PATH) ?: '/';
            return rtrim($link, '/') === rtrim($path, '/');
        }
        return rtrim($link, '/') === rtrim($canonical, '/');
    }
}
