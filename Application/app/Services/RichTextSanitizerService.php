<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

class RichTextSanitizerService
{
    private const ALLOWED_TAGS = [
        'a',
        'blockquote',
        'br',
        'code',
        'div',
        'em',
        'h2',
        'h3',
        'h4',
        'hr',
        'i',
        'img',
        'li',
        'ol',
        'p',
        'pre',
        'span',
        'strong',
        'table',
        'tbody',
        'td',
        'th',
        'thead',
        'tr',
        'u',
        'ul',
    ];

    private const GLOBAL_ALLOWED_ATTRIBUTES = [
        'class',
        'title',
    ];

    private const TAG_ALLOWED_ATTRIBUTES = [
        'a' => ['href', 'target', 'rel'],
        'img' => ['src', 'alt', 'width', 'height', 'loading'],
        'td' => ['colspan', 'rowspan'],
        'th' => ['colspan', 'rowspan', 'scope'],
    ];

    private const URI_ATTRIBUTES = ['href', 'src'];

    public function sanitize(?string $html): string
    {
        $html = trim((string) $html);

        if ($html === '') {
            return '';
        }

        if (!class_exists(DOMDocument::class)) {
            return strip_tags($html, $this->allowedTagsForStripTags());
        }

        $previousUseErrors = libxml_use_internal_errors(true);

        try {
            $document = new DOMDocument('1.0', 'UTF-8');
            $document->loadHTML(
                '<!DOCTYPE html><html><body>' . $html . '</body></html>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
            );

            $body = $document->getElementsByTagName('body')->item(0);

            if (!$body) {
                return '';
            }

            $this->removeComments($document);
            $this->sanitizeChildNodes($body);

            $sanitizedHtml = '';
            foreach (iterator_to_array($body->childNodes) as $childNode) {
                $sanitizedHtml .= $document->saveHTML($childNode);
            }

            return trim($sanitizedHtml);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousUseErrors);
        }
    }

    private function sanitizeChildNodes(DOMNode $parentNode): void
    {
        foreach (iterator_to_array($parentNode->childNodes) as $childNode) {
            if ($childNode->nodeType === XML_COMMENT_NODE) {
                $parentNode->removeChild($childNode);
                continue;
            }

            if (!$childNode instanceof DOMElement) {
                continue;
            }

            $tagName = strtolower($childNode->tagName);

            if (!in_array($tagName, self::ALLOWED_TAGS, true)) {
                while ($childNode->firstChild) {
                    $parentNode->insertBefore($childNode->firstChild, $childNode);
                }

                $parentNode->removeChild($childNode);
                continue;
            }

            $this->sanitizeAttributes($childNode, $tagName);
            $this->sanitizeChildNodes($childNode);
        }
    }

    private function sanitizeAttributes(DOMElement $element, string $tagName): void
    {
        foreach (iterator_to_array($element->attributes ?? []) as $attribute) {
            $attributeName = strtolower($attribute->nodeName);
            $attributeValue = trim((string) $attribute->nodeValue);

            if (str_starts_with($attributeName, 'on')) {
                $element->removeAttributeNode($attribute);
                continue;
            }

            if (!$this->isAllowedAttribute($tagName, $attributeName)) {
                $element->removeAttributeNode($attribute);
                continue;
            }

            if (in_array($attributeName, self::URI_ATTRIBUTES, true) && !$this->isSafeUri($attributeValue)) {
                $element->removeAttributeNode($attribute);
                continue;
            }

            if ($attributeName === 'target' && !in_array($attributeValue, ['_blank', '_self', '_parent', '_top'], true)) {
                $element->removeAttributeNode($attribute);
                continue;
            }

            if ($attributeName === 'class') {
                $sanitizedClass = trim((string) preg_replace('/[^A-Za-z0-9\\s_:\\-]/', '', $attributeValue));
                if ($sanitizedClass === '') {
                    $element->removeAttributeNode($attribute);
                } else {
                    $element->setAttribute('class', $sanitizedClass);
                }
            }
        }

        if ($tagName === 'a' && $element->getAttribute('target') === '_blank') {
            $relTokens = preg_split('/\\s+/', strtolower($element->getAttribute('rel') ?: ''), -1, PREG_SPLIT_NO_EMPTY);
            $relTokens = array_values(array_unique(array_merge($relTokens, ['noopener', 'noreferrer'])));
            $element->setAttribute('rel', implode(' ', $relTokens));
        }

        if ($tagName === 'img' && !$element->hasAttribute('alt')) {
            $element->setAttribute('alt', '');
        }
    }

    private function isAllowedAttribute(string $tagName, string $attributeName): bool
    {
        if (in_array($attributeName, self::GLOBAL_ALLOWED_ATTRIBUTES, true)) {
            return true;
        }

        return in_array($attributeName, self::TAG_ALLOWED_ATTRIBUTES[$tagName] ?? [], true);
    }

    private function isSafeUri(string $value): bool
    {
        if ($value === '' || str_starts_with($value, '#') || str_starts_with($value, '/')) {
            return true;
        }

        $parts = parse_url($value);
        if ($parts === false) {
            return false;
        }

        $scheme = strtolower($parts['scheme'] ?? '');

        if ($scheme === '') {
            return !preg_match('/^\\s*javascript:/i', $value);
        }

        return in_array($scheme, ['http', 'https', 'mailto', 'tel'], true);
    }

    private function removeComments(DOMDocument $document): void
    {
        foreach ((new DOMXPath($document))->query('//comment()') ?? [] as $commentNode) {
            $commentNode->parentNode?->removeChild($commentNode);
        }
    }

    private function allowedTagsForStripTags(): string
    {
        return '<' . implode('><', self::ALLOWED_TAGS) . '>';
    }
}
