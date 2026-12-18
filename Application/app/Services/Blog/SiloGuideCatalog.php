<?php

namespace App\Services\Blog;

use RuntimeException;

/** Import definitions for the existing canonical guide URLs. */
class SiloGuideCatalog
{
    public function entries(): array
    {
        $reviews = json_decode(file_get_contents(database_path('seeders/data/silo-exchange-reviews.json')), true, 512, JSON_THROW_ON_ERROR);
        $entries = [];
        foreach (array_keys(config('guide-clusters', [])) as $cluster) {
            $guides = config($cluster, []);
            foreach ($guides as $slug => $guide) {
                $path = '/'.$cluster.'/'.$slug;
                $definition = isset($guide['view']) ? ($reviews[$slug] ?? throw new RuntimeException('Missing review content: '.$path)) : $guide;
                $parent = isset($guide['parent']) ? '/'.$cluster.'/'.$guide['parent'] : null;
                $entries[$path] = $this->entry($cluster, $slug, $definition, $parent);
                foreach ($guide['articles'] ?? [] as $childSlug => $child) {
                    $entries[$path.'/'.$childSlug] = $this->entry($cluster, $slug.'-'.$childSlug, $child, $path);
                }
            }
        }
        // Import parents before children, including legacy flat child URLs.
        foreach ($entries as $path => $entry) {
            if ($entry['parent'] && (!isset($entries[$entry['parent']]) || $entries[$entry['parent']]['parent'])) {
                throw new RuntimeException('Invalid guide hierarchy: '.$path);
            }
        }
        return array_filter($entries, fn ($entry) => !$entry['parent'])
            + array_filter($entries, fn ($entry) => (bool) $entry['parent']);
    }

    private function entry(string $cluster, string $slug, array $guide, ?string $parent): array
    {
        $html = $guide['html'] ?? '<p>'.e($guide['summary']).'</p>';
        if (!isset($guide['html'])) {
            foreach ($guide['sections'] as $section) {
                $html .= '<h2>'.e($section['heading']).'</h2><p>'.e($section['text']);
                if (isset($section['source'])) {
                    [$label, $href] = $section['source'];
                    if (!filter_var($href, FILTER_VALIDATE_URL) || !in_array(parse_url($href, PHP_URL_SCHEME), ['http', 'https'], true)) {
                        throw new RuntimeException('Invalid guide source URL.');
                    }
                    $html .= ' <a href="'.e($href).'">'.e($label).'</a>';
                }
                $html .= '</p>';
            }
        }
        if (trim($html) === '' || mb_strlen($guide['summary']) > 200) {
            throw new RuntimeException('Invalid guide content: '.$slug);
        }
        return [
            'cluster' => $cluster, 'slug' => $slug, 'parent' => $parent,
            'title' => $guide['title'], 'summary' => $guide['summary'], 'content' => $html,
        ];
    }

    /** Related links are topology, not duplicate article content. */
    public function relatedPaths(string $path): array
    {
        $parts = explode('/', ltrim($path, '/'));
        if (count($parts) < 2 || count($parts) > 3 || !array_key_exists($parts[0], config('guide-clusters', []))) {
            return [];
        }
        [$cluster, $slug] = $parts;
        $guides = config($cluster, []);
        $pillar = $guides[$slug] ?? [];
        $nested = isset($parts[2]);
        $guide = $nested ? ($pillar['articles'][$parts[2]] ?? []) : $pillar;
        $siblings = $nested ? ($pillar['articles'] ?? []) : $guides;
        $prefix = '/'.$cluster.'/'.($nested ? $slug.'/' : '');
        $paths = [];
        foreach ($guide['related'] ?? [] as $related) {
            if (isset($siblings[$related]) && $related !== ($guide['parent'] ?? null) && $prefix.$related !== $path) {
                $paths[] = $prefix.$related;
            }
        }
        return array_values(array_unique($paths));
    }
}
