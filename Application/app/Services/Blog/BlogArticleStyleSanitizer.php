<?php

namespace App\Services\Blog;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

final class BlogArticleStyleSanitizer implements AttributeSanitizerInterface
{
    private const COLOR = '~\A(?:#[0-9a-f]{3,8}|[a-z]+|(?:rgba?|hsla?)\([\d.,% /+-]+\))\z~i';

    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): array
    {
        return ['style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $safe = [];
        foreach (explode(';', $value) as $declaration) {
            [$property, $setting] = array_map('trim', explode(':', $declaration, 2) + [1 => '']);
            $property = strtolower($property);
            $allowed = match ($property) {
                'color', 'background-color' => preg_match(self::COLOR, $setting),
                'text-align' => in_array($setting, ['left', 'right', 'center', 'justify', 'start', 'end'], true),
                'font-weight' => preg_match('~\A(?:normal|bold|[1-9]00)\z~', $setting),
                'font-style' => in_array($setting, ['normal', 'italic', 'oblique'], true),
                'text-decoration' => in_array($setting, ['none', 'underline', 'line-through'], true),
                'width' => preg_match('~\A(?:[1-9]\d{0,2}px|(?:[1-9]\d?|100)%)\z~', $setting),
                default => false,
            };

            if ($allowed) {
                $safe[] = $property.': '.$setting;
            }
        }

        return $safe ? implode('; ', $safe) : null;
    }
}
