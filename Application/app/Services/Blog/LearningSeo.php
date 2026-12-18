<?php

namespace App\Services\Blog;

/** Shared metadata rules for the learning hub and guide pages. */
final class LearningSeo
{
    public static function isManagedDiscoveryPath(string $url, array $clusters): bool
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        $segments = explode('/', $path);

        // These URLs have authoritative sitemap entries generated separately.
        // Never let manual menu links reintroduce filtered URLs, drafts or aliases.
        return ($segments[0] === 'blog' && parse_url($url, PHP_URL_QUERY) !== null)
            || $segments[0] === 'learn'
            || in_array($segments[0], $clusters, true)
            || (count($segments) >= 3 && $segments[0] === 'blog' && $segments[1] === 'articles');
    }

    public static function collection(string $name, string $url, array $items): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $name,
            'url' => $url,
            'mainEntity' => [
                '@type' => 'ItemList',
                'itemListElement' => array_map(
                    fn ($item, $index) => ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $item['name'], 'url' => $item['url']],
                    array_values($items), array_keys(array_values($items))
                ),
            ],
        ];
    }

    public static function article(string $title, string $url, ?string $description, ?string $language, ?string $image): array
    {
        // Imported timestamps and administrator IDs do not establish publication dates or authorship.
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $title,
            'url' => $url,
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $url],
            'description' => $description,
            'inLanguage' => $language,
            'image' => $image,
        ], fn ($value) => $value !== null && $value !== '');
    }

    public static function json(array $schema): string
    {
        // Safe for embedding in an HTML script element, even with editor-entered titles.
        return json_encode($schema, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
