<?php

namespace App\Helpers;

/**
 * SEO Helper for generating structured data and meta tags
 */
class SeoHelper
{
    /**
     * Generate Schema.org SoftwareApplication structured data
     *
     * @param array $data
     * @return string JSON-LD script tag
     */
    public static function softwareApplicationSchema(array $data): string
    {
        $schema = [
            "@context" => "https://schema.org",
            "@type" => "SoftwareApplication",
            "name" => $data['name'] ?? '',
            "applicationCategory" => $data['category'] ?? "FinanceApplication",
            "operatingSystem" => $data['os'] ?? "Web",
            "offers" => [
                "@type" => "Offer",
                "price" => $data['price'] ?? "0",
                "priceCurrency" => $data['currency'] ?? "USD"
            ],
            "description" => $data['description'] ?? '',
        ];

        // Optional fields
        if (!empty($data['features'])) {
            $schema['featureList'] = $data['features'];
        }

        if (!empty($data['screenshot'])) {
            $schema['screenshot'] = $data['screenshot'];
        }

        if (!empty($data['url'])) {
            $schema['url'] = $data['url'];
        }

        if (!empty($data['rating'])) {
            $schema['aggregateRating'] = [
                "@type" => "AggregateRating",
                "ratingValue" => $data['rating']['value'] ?? "4.8",
                "ratingCount" => $data['rating']['count'] ?? "100"
            ];
        }

        return '<script type="application/ld+json">' . json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . '</script>';
    }

    /**
     * Generate Schema.org WebPage with ItemList structured data
     *
     * @param array $data
     * @return string JSON-LD script tag
     */
    public static function webPageWithItemListSchema(array $data): string
    {
        $schema = [
            "@context" => "https://schema.org",
            "@type" => "WebPage",
            "name" => $data['name'] ?? '',
            "description" => $data['description'] ?? '',
            "url" => $data['url'] ?? url()->current(),
        ];

        if (!empty($data['items'])) {
            $itemListElements = [];
            foreach ($data['items'] as $index => $item) {
                $itemSchema = [
                    "@type" => "SoftwareApplication",
                    "position" => $index + 1,
                    "name" => $item['name'] ?? '',
                    "applicationCategory" => $item['category'] ?? "FinanceApplication",
                    "offers" => [
                        "@type" => "Offer",
                        "price" => $item['price'] ?? "0",
                        "priceCurrency" => $item['currency'] ?? "USD"
                    ],
                    "description" => $item['description'] ?? ''
                ];

                if (!empty($item['url'])) {
                    $itemSchema['url'] = $item['url'];
                }

                if (!empty($item['screenshot'])) {
                    $itemSchema['screenshot'] = $item['screenshot'];
                }

                $itemListElements[] = $itemSchema;
            }

            $schema['mainEntity'] = [
                "@type" => "ItemList",
                "itemListElement" => $itemListElements
            ];
        }

        return '<script type="application/ld+json">' . json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . '</script>';
    }

    /**
     * Generate Schema.org BreadcrumbList structured data
     *
     * @param array $breadcrumbs Array of ['name' => '', 'url' => '']
     * @return string JSON-LD script tag
     */
    public static function breadcrumbSchema(array $breadcrumbs): string
    {
        if (empty($breadcrumbs)) {
            return '';
        }

        $itemListElements = [];
        foreach ($breadcrumbs as $index => $breadcrumb) {
            $itemListElements[] = [
                "@type" => "ListItem",
                "position" => $index + 1,
                "name" => $breadcrumb['name'] ?? '',
                "item" => $breadcrumb['url'] ?? ''
            ];
        }

        $schema = [
            "@context" => "https://schema.org",
            "@type" => "BreadcrumbList",
            "itemListElement" => $itemListElements
        ];

        return '<script type="application/ld+json">' . json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . '</script>';
    }
}
