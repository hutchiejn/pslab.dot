<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;

class MailTemplateRenderer
{
    private const ROOT_ID = 'mail-template-root';

    private const ALLOWED_TAGS = [
        'a', 'b', 'blockquote', 'br', 'div', 'em', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'hr', 'i', 'img', 'li', 'ol', 'p', 'span', 'strong', 'table', 'tbody', 'td',
        'tfoot', 'th', 'thead', 'tr', 'u', 'ul',
    ];

    private const BLOCKED_TAGS = [
        'applet', 'base', 'button', 'embed', 'form', 'iframe', 'input', 'link', 'meta',
        'object', 'script', 'select', 'style', 'svg', 'textarea',
    ];

    private const GLOBAL_ATTRIBUTES = ['style', 'title'];

    private const TAG_ATTRIBUTES = [
        'a' => ['href', 'name', 'rel', 'target'],
        'div' => ['align'],
        'img' => ['alt', 'height', 'src', 'width'],
        'p' => ['align'],
        'table' => ['align', 'border', 'cellpadding', 'cellspacing', 'width'],
        'tbody' => [],
        'td' => ['align', 'colspan', 'height', 'rowspan', 'valign', 'width'],
        'tfoot' => [],
        'th' => ['align', 'colspan', 'height', 'rowspan', 'valign', 'width'],
        'thead' => [],
        'tr' => ['align', 'valign'],
    ];

    public static function render(?string $body, array $shortCodes = []): string
    {
        $withShortcodes = self::replaceShortcodes((string) $body, $shortCodes);

        return self::sanitizeHtml($withShortcodes);
    }

    private static function replaceShortcodes(string $body, array $shortCodes): string
    {
        if (empty($shortCodes)) {
            return $body;
        }

        $values = array_map(static function ($value): string {
            if (is_scalar($value) || $value === null) {
                return (string) $value;
            }

            return '';
        }, array_values($shortCodes));

        return str_replace(array_keys($shortCodes), $values, $body);
    }

    private static function sanitizeHtml(string $html): string
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<div id="' . self::ROOT_ID . '">' . $html . '</div>';

        $previousState = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previousState);

        $xpath = new DOMXPath($dom);
        $elements = [];
        foreach ($xpath->query('//*') as $node) {
            if ($node instanceof DOMElement) {
                $elements[] = $node;
            }
        }

        foreach ($elements as $element) {
            if (!$element->parentNode) {
                continue;
            }

            if ($element->getAttribute('id') === self::ROOT_ID) {
                continue;
            }

            $tagName = strtolower($element->tagName);

            if (in_array($tagName, self::BLOCKED_TAGS, true)) {
                $element->parentNode->removeChild($element);
                continue;
            }

            if (!in_array($tagName, self::ALLOWED_TAGS, true)) {
                self::unwrap($element);
                continue;
            }

            self::sanitizeAttributes($element, $tagName);
        }

        $root = $dom->getElementById(self::ROOT_ID);
        if (!$root) {
            return '';
        }

        return self::innerHtml($root);
    }

    private static function sanitizeAttributes(DOMElement $element, string $tagName): void
    {
        $allowedAttributes = array_unique(array_merge(
            self::GLOBAL_ATTRIBUTES,
            self::TAG_ATTRIBUTES[$tagName] ?? []
        ));

        $attributes = [];
        foreach ($element->attributes as $attribute) {
            $attributes[] = $attribute;
        }

        foreach ($attributes as $attribute) {
            $name = strtolower($attribute->nodeName);
            $value = $attribute->nodeValue;

            if (str_starts_with($name, 'on')) {
                $element->removeAttributeNode($attribute);
                continue;
            }

            if (!in_array($name, $allowedAttributes, true)) {
                $element->removeAttributeNode($attribute);
                continue;
            }

            if ($name === 'href' || $name === 'src') {
                if (!self::isSafeUrl($value)) {
                    $element->removeAttributeNode($attribute);
                }
                continue;
            }

            if ($name === 'style') {
                $cleanStyle = self::removeTextColorFromStyle($value);
                if ($cleanStyle === '') {
                    $element->removeAttribute('style');
                } else {
                    $element->setAttribute('style', $cleanStyle);
                }
                continue;
            }

            if ($tagName === 'a' && $name === 'target') {
                $target = strtolower(trim($value));
                if (!in_array($target, ['_blank', '_self', '_parent', '_top'], true)) {
                    $element->removeAttribute('target');
                }
            }
        }

        if ($tagName === 'a' && strtolower($element->getAttribute('target')) === '_blank') {
            $rel = strtolower(trim($element->getAttribute('rel')));
            $parts = preg_split('/\s+/', $rel, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach (['noopener', 'noreferrer'] as $required) {
                if (!in_array($required, $parts, true)) {
                    $parts[] = $required;
                }
            }
            $element->setAttribute('rel', implode(' ', $parts));
        }
    }

    private static function removeTextColorFromStyle(string $style): string
    {
        $declarations = preg_split('/\s*;\s*/', trim($style), -1, PREG_SPLIT_NO_EMPTY);
        if (!$declarations) {
            return '';
        }

        $clean = [];

        foreach ($declarations as $declaration) {
            $parts = explode(':', $declaration, 2);
            if (count($parts) !== 2) {
                continue;
            }

            $property = strtolower(trim($parts[0]));
            $value = trim($parts[1]);

            if ($property === '' || $value === '') {
                continue;
            }

            // Remove only text color declarations, keep background-color and others.
            if ($property === 'color') {
                continue;
            }

            if (str_contains(strtolower($value), 'expression(')) {
                continue;
            }

            $clean[] = $property . ': ' . $value;
        }

        return implode('; ', $clean);
    }

    private static function isSafeUrl(string $url): bool
    {
        $decoded = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($decoded === '') {
            return false;
        }

        if (preg_match('/^(#|\\/|\\.\\/|\\.\\.\\/|\\/\\/)/', $decoded)) {
            return true;
        }

        $scheme = parse_url($decoded, PHP_URL_SCHEME);
        if ($scheme === null) {
            return true;
        }

        return in_array(strtolower($scheme), ['http', 'https', 'mailto', 'tel'], true);
    }

    private static function unwrap(DOMElement $element): void
    {
        $parent = $element->parentNode;
        if (!$parent) {
            return;
        }

        while ($element->firstChild) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }

    private static function innerHtml(DOMElement $element): string
    {
        $html = '';
        foreach ($element->childNodes as $child) {
            $html .= $element->ownerDocument->saveHTML($child);
        }

        return $html;
    }
}
