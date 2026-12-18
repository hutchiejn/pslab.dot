<?php

namespace App\Services\Navigation;

/** Presentation only: receives already-authorized links from PrimaryNavigation. */
final class NavigationPresentation
{
    public static function organize(array $items, bool $signedIn, array $links, array $tools, array $topics, array $labels, bool $learnConfigured = false): array
    {
        $known = [];
        $extra = [];
        $promoted = [];
        $forcedMore = [];
        $handled = [];
        $keys = ['dashboard', 'bots', 'copy', 'marketplace', 'tools', 'learn', 'pricing', 'blog', 'affiliate'];
        $keyFor = static function (array $item) use ($keys, $links): ?string {
            foreach ($keys as $key) {
                if (isset($links[$key]) && PrimaryNavigation::isCurrent($item['url'], $links[$key])) {
                    return $key;
                }
            }
            return null;
        };
        foreach ($items as $item) {
            $remaining = [];
            foreach ($item['children'] ?: [$item] as $child) {
                $key = $keyFor($child);
                if (in_array($key, ['dashboard', 'bots'], true)) {
                    // Workspace links are always supplied by the authenticated shell.
                    continue;
                }
                // Group containers control visibility; individual leaf records control placement.
                $placement = $child['placement'] ?? 'auto';
                if ($key !== null && isset($handled[$key])) {
                    continue;
                }
                if ($placement !== 'auto') {
                    if ($key !== null) {
                        $handled[$key] = true;
                        unset($known[$key]);
                    }
                    // Long custom labels stay reachable without expanding the desktop bar.
                    $labelWidth = function_exists('mb_strwidth') ? mb_strwidth($child['label'], 'UTF-8') : strlen($child['label']);
                    if ($placement === 'primary' && $labelWidth <= 20) {
                        $promoted[] = $child;
                        if (in_array($key, ['tools', 'learn'], true)) {
                            $known[$key] = $child;
                        }
                    } else {
                        $groupLabel = $item['children'] ? $item['label'] : $labels['additional'];
                        $forcedMore[$groupLabel][] = $child;
                    }
                } elseif ($key !== null) {
                    $known[$key] ??= $child;
                } else {
                    $remaining[] = $child;
                }
            }
            if ($remaining !== []) {
                // Keep custom CMS group labels and every unresolved destination.
                $extra[] = ['label' => $item['children'] ? $item['label'] : $labels['additional'], 'items' => $remaining];
            }
        }
        $link = static fn (string $key): array => ['label' => $labels[$key], 'url' => $links[$key], 'children' => []];
        $out = [];
        if ($signedIn) {
            $out[] = $link('dashboard');
            $out[] = $link('bots');
        }
        $workspaceCount = count($out);
        if (!$signedIn && isset($known['copy'])) {
            $out[] = $known['copy'];
            unset($known['copy']);
        }
        if (isset($known['marketplace'])) {
            $out[] = $known['marketplace'];
            unset($known['marketplace']);
        }
        if (isset($known['tools'])) {
            $groups = [];
            foreach ($tools as $tool) {
                $groups[$tool['group']][] = ['label' => $tool['name'], 'url' => $tool['url'], 'children' => [], 'icon' => $tool['icon'] ?? 'calculator'];
            }
            $item = $known['tools'];
            $item['kind'] = 'tools';
            $item['groups'] = array_map(static fn ($label, $items) => ['label' => $label, 'items' => $items], array_keys($groups), array_values($groups));
            $item['footer'] = ['label' => $labels['allTools'], 'url' => $item['url']];
            $out[] = $item;
            unset($known['tools']);
        }
        if (isset($known['learn']) || (!isset($handled['learn']) && !$learnConfigured)) {
            $learn = $known['learn'] ?? $link('learn');
            $learn['kind'] = 'learn';
            $learning = [$link('learn'), ...$topics];
            if (isset($known['blog'])) {
                $learning[] = $known['blog'];
                unset($known['blog']);
            }
            $learn['groups'] = [['label' => $labels['learning'], 'items' => $learning]];
            $out[] = $learn;
            unset($known['learn']);
        }
        if (!$signedIn && isset($known['pricing'])) {
            $out[] = $known['pricing'];
            unset($known['pricing']);
        }
        if ($known !== []) {
            array_unshift($extra, ['label' => $labels['product'], 'items' => array_values($known)]);
        }
        if ($promoted !== []) {
            // Explicit links follow CMS tree order, after fixed workspace links.
            // Reserve the sixth slot for More to keep the desktop navigation compact.
            $automatic = array_slice($out, $workspaceCount);
            foreach ($promoted as &$item) {
                foreach ($automatic as $index => $candidate) {
                    if ($candidate['url'] === $item['url']) {
                        $item = $candidate;
                        unset($automatic[$index]);
                        break;
                    }
                }
            }
            unset($item);
            $out = array_merge(array_slice($out, 0, $workspaceCount), $promoted, array_values($automatic));
            foreach (array_splice($out, 5) as $overflow) {
                if (isset($overflow['groups'])) {
                    foreach ($overflow['groups'] as $group) {
                        $extra[] = $group;
                    }
                    if (isset($overflow['footer'])) {
                        $forcedMore[$labels['additional']][] = $overflow['footer'];
                    }
                } else {
                    $forcedMore[$labels['additional']][] = $overflow;
                }
            }
        }
        if ($forcedMore !== []) {
            foreach (array_reverse($forcedMore, true) as $label => $itemsInGroup) {
                array_unshift($extra, ['label' => $label, 'items' => $itemsInGroup]);
            }
        }
        if ($extra !== []) {
            // Merge repeated group headings without losing custom links.
            $groups = [];
            foreach ($extra as $group) {
                $groups[$group['label']] = array_merge($groups[$group['label']] ?? [], $group['items']);
            }
            $out[] = ['label' => $labels['more'], 'url' => '', 'children' => [], 'kind' => 'more',
                'groups' => array_map(static fn ($label, $items) => ['label' => $label, 'items' => $items], array_keys($groups), array_values($groups))];
        }
        return $out;
    }

    public static function active(string $link, string $current): bool
    {
        if (PrimaryNavigation::isCurrent($link, $current)) {
            return true;
        }
        if ($link === '' || str_contains($link, '?') || str_contains($link, '#') || str_starts_with($link, '//')) {
            return false;
        }
        $host = parse_url($link, PHP_URL_HOST);
        if ($host !== null) {
            $origin = static function (string $url): array {
                $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
                return [$scheme, strtolower((string) parse_url($url, PHP_URL_HOST)),
                    parse_url($url, PHP_URL_PORT) ?? ($scheme === 'https' ? 443 : 80)];
            };
            if ($origin($link) !== $origin($current)) {
                return false;
            }
        }
        $path = rtrim((string) parse_url($link, PHP_URL_PATH), '/');
        return $path !== '' && str_starts_with((string) parse_url($current, PHP_URL_PATH), $path . '/');
    }
}
