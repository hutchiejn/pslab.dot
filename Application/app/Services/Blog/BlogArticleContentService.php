<?php

namespace App\Services\Blog;

use DOMXPath;
use Masterminds\HTML5;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class BlogArticleContentService
{
    public function render(?string $content): string
    {
        if ($content === null || trim($content) === '') {
            return '';
        }

        $content = preg_replace_callback(
            '~<p\b[^>]*>\h*```[a-z0-9_+-]*\h*(?:<br\s*/?>|\R)((?:[^<]|<br\s*/?>)*?)(?:<br\s*/?>|\R)\h*```\h*</p>~iu',
            function (array $matches): string {
                $code = html_entity_decode(preg_replace('~<br\s*/?>~i', "\n", $matches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $code = preg_replace_callback('/^[ \x{00A0}]+/mu', fn (array $indent) => str_replace("\u{00A0}", ' ', $indent[0]), $code);

                return '<pre tabindex="0"><code>'.$this->escape($code).'</code></pre>';
            },
            $content
        ) ?? $content;

        $config = (new HtmlSanitizerConfig())
            ->allowSafeElements()
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            ->withMaxInputLength(-1)
            ->dropElement('style')
            ->dropElement('form')
            ->allowElement('oembed', ['url'])
            ->allowElement('iframe', ['src', 'title', 'allowfullscreen'])
            ->allowAttribute('data-oembed-url', ['div'])
            ->allowAttribute('style', ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'span', 'li', 'blockquote', 'figure', 'img', 'table', 'th', 'td'])
            ->forceAttribute('pre', 'tabindex', '0')
            ->withAttributeSanitizer(new BlogArticleStyleSanitizer());

        $html = new HTML5(['disable_html_ns' => true]);
        $fragment = $html->loadHTMLFragment((new HtmlSanitizer($config))->sanitize($content));
        $document = $fragment->ownerDocument;
        $xpath = new DOMXPath($document);

        foreach ($xpath->query('.//iframe', $fragment) as $frame) {
            if (!$this->isSupportedFrame($frame->getAttribute('src'))) {
                $frame->parentNode->removeChild($frame);
                continue;
            }

            $frame->setAttribute('loading', 'lazy');
            $frame->setAttribute('title', $frame->getAttribute('title') ?: 'Embedded video');
            $wrapper = $document->createElement('div');
            $wrapper->setAttribute('class', 'ratio ratio-16x9 mb-3');
            $frame->parentNode->replaceChild($wrapper, $frame);
            $wrapper->appendChild($frame);
        }

        foreach ($xpath->query('.//oembed | .//div[@data-oembed-url]', $fragment) as $embed) {
            if ($embed->getElementsByTagName('iframe')->length) {
                $embed->removeAttribute('data-oembed-url');
                continue;
            }

            $url = $embed->getAttribute('data-oembed-url') ?: $embed->getAttribute('url');
            $preview = $html->loadHTMLFragment($this->buildEmbedHtml($url));
            $embed->parentNode->replaceChild($document->importNode($preview, true), $embed);
        }

        foreach ($xpath->query('.//table', $fragment) as $table) {
            $wrapper = $document->createElement('div');
            $wrapper->setAttribute('class', 'blog-table-scroll');
            $wrapper->setAttribute('tabindex', '0');
            $wrapper->setAttribute('role', 'region');
            $wrapper->setAttribute('aria-label', 'Scrollable table');
            $table->parentNode->replaceChild($wrapper, $table);
            $wrapper->appendChild($table);
        }

        return $html->saveHTML($fragment);
    }

    /** Build navigation from sanitized HTML without changing the stored article. */
    public function renderForReading(?string $content, bool $legacyExchangeAnchors = false): array
    {
        $html = new HTML5(['disable_html_ns' => true]);
        $fragment = $html->loadHTMLFragment($this->render($content));
        $xpath = new DOMXPath($fragment->ownerDocument);
        $usedIds = [];
        foreach ($xpath->query('.//*[@id]', $fragment) as $element) {
            $id = $element->getAttribute('id');
            $usedIds[$id] = ($usedIds[$id] ?? 0) + 1;
        }

        $legacy = $legacyExchangeAnchors ? [
            'Trading and withdrawal fees' => 'fees',
            'Features and supported cryptocurrencies' => 'markets',
            'How to deposit and withdraw crypto' => 'transfers',
            'Account security' => 'security',
            'Regional availability' => 'availability',
            'Using this exchange with Tradeless' => 'tradeless',
        ] : [];
        $sections = [];
        foreach ($xpath->query('.//h2 | .//h3 | .//h4', $fragment) as $heading) {
            $label = trim(preg_replace('/\s+/u', ' ', $heading->textContent) ?? $heading->textContent);
            if ($label === '') {
                continue;
            }
            $id = $heading->getAttribute('id');
            if ($id === '' || ($usedIds[$id] ?? 0) !== 1 || !preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/D', $id)) {
                $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($label)), '-');
                $base = $legacy[$label] ?? ('article-section-'.(substr($slug, 0, 64) ?: substr(hash('sha256', $label), 0, 12)));
                $id = $base;
                for ($suffix = 2; isset($usedIds[$id]); $suffix++) {
                    $id = $base.'-'.$suffix;
                }
                $heading->setAttribute('id', $id);
                $usedIds[$id] = 1;
            }
            $sections[] = ['id' => $id, 'label' => $label, 'level' => (int) substr($heading->tagName, 1)];
        }

        // Count visible text nodes separately so adjacent paragraphs do not merge words.
        $text = [];
        foreach ($xpath->query('.//text()[not(ancestor::pre) and not(ancestor::code)]', $fragment) as $node) {
            $text[] = $node->nodeValue;
        }
        $words = preg_match_all('/[\p{L}\p{N}]+/u', implode(' ', $text));

        return [
            'html' => $html->saveHTML($fragment),
            'sections' => $sections,
            'minutes' => max(1, (int) ceil($words / 200)),
        ];
    }

    public function buildEmbedHtml(string $url): string
    {
        $normalizedUrl = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if (!preg_match('~\Ahttps?://~i', $normalizedUrl) || !filter_var($normalizedUrl, FILTER_VALIDATE_URL)) {
            return $this->escape($normalizedUrl);
        }

        $youtubeEmbedUrl = $this->youtubeEmbedUrl($normalizedUrl);
        if ($youtubeEmbedUrl !== null) {
            $escapedUrl = $this->escape($youtubeEmbedUrl);

            return '<div class="ratio ratio-16x9 mb-3">'
                . '<iframe src="' . $escapedUrl . '" title="Embedded YouTube video" loading="lazy" '
                . 'allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" '
                . 'allowfullscreen></iframe>'
                . '</div>';
        }

        if ($this->isDirectMediaUrl($normalizedUrl, ['mp4', 'webm', 'ogg', 'mov', 'm4v'])) {
            $escapedUrl = $this->escape($normalizedUrl);

            return '<video class="w-100 rounded mb-3" controls playsinline preload="metadata">'
                . '<source src="' . $escapedUrl . '" />'
                . '</video>';
        }

        if ($this->isDirectMediaUrl($normalizedUrl, ['mp3', 'wav', 'ogg', 'm4a', 'aac'])) {
            $escapedUrl = $this->escape($normalizedUrl);

            return '<audio class="w-100 mb-3" controls preload="metadata">'
                . '<source src="' . $escapedUrl . '" />'
                . '</audio>';
        }

        $escapedUrl = $this->escape($normalizedUrl);

        return '<p><a href="'.$escapedUrl.'" target="_blank" rel="noopener noreferrer">'.$escapedUrl.'</a></p>';
    }

    private function isSupportedFrame(string $source): bool
    {
        $parts = parse_url($source);
        if (($parts['scheme'] ?? null) !== 'https' || isset($parts['user']) || ($parts['port'] ?? 443) !== 443) {
            return false;
        }

        return match (strtolower($parts['host'] ?? '')) {
            'www.youtube.com', 'www.youtube-nocookie.com' => preg_match('~\A/embed/[a-zA-Z0-9_-]+\z~', $parts['path'] ?? '') === 1,
            'player.vimeo.com' => preg_match('~\A/video/\d+\z~', $parts['path'] ?? '') === 1,
            default => false,
        };
    }

    private function youtubeEmbedUrl(string $url): ?string
    {
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host'])) {
            return null;
        }

        $host = strtolower($parts['host']);
        $path = trim($parts['path'] ?? '', '/');
        parse_str($parts['query'] ?? '', $query);

        $videoId = null;

        if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) {
            $videoId = $path !== '' ? explode('/', $path)[0] : null;
        } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true)) {
            if ($path === 'watch') {
                $videoId = $query['v'] ?? null;
            } elseif (str_starts_with($path, 'embed/')) {
                $videoId = substr($path, 6);
            } elseif (str_starts_with($path, 'shorts/')) {
                $videoId = substr($path, 7);
            }
        }

        if (!is_string($videoId) || $videoId === '') {
            return null;
        }

        $videoId = preg_replace('/[^A-Za-z0-9_-]/', '', $videoId);
        if ($videoId === '') {
            return null;
        }

        return 'https://www.youtube.com/embed/' . $videoId;
    }

    private function isDirectMediaUrl(string $url, array $extensions): bool
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $path = parse_url($url, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return false;
        }

        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $extensions, true);
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
