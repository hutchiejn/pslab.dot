<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class AssetMirrorConsistencyTest extends TestCase
{
    public function test_sales_notification_popup_omits_the_product_title(): void
    {
        foreach ([
            base_path('../assets/extra/js/sales-notification-popup.js'),
            public_path('assets/extra/js/sales-notification-popup.js'),
        ] as $path) {
            $script = file_get_contents($path);

            $this->assertStringNotContainsString('sales-notification-popup__product', $script);
            $this->assertStringNotContainsString('notification.product_name', $script);
            $this->assertStringContainsString('sales-notification-popup__headline', $script);
            $this->assertStringContainsString('sales-notification-popup__meta', $script);
            $this->assertStringContainsString('sales-notification-popup__viewers', $script);
        }
    }

    public function test_root_and_public_asset_trees_are_mirrored_for_source_assets(): void
    {
        $rootAssets = base_path('../assets');
        $publicAssets = public_path('assets');

        $excludedPaths = [
            'README.md',
        ];

        $excludedPrefixes = [
            'build/',
        ];

        $rootFiles = $this->assetFileMap($rootAssets, $excludedPaths, $excludedPrefixes);
        $publicFiles = $this->assetFileMap($publicAssets, $excludedPaths, $excludedPrefixes);
        $allRelativePaths = array_values(array_unique(array_merge(array_keys($rootFiles), array_keys($publicFiles))));
        sort($allRelativePaths);

        $mismatches = [];

        foreach ($allRelativePaths as $relativePath) {
            $rootFile = $rootFiles[$relativePath] ?? null;
            $publicFile = $publicFiles[$relativePath] ?? null;

            if (!$rootFile || !$publicFile) {
                $mismatches[] = $relativePath . ' (missing counterpart)';
                continue;
            }

            if (hash_file('sha256', $rootFile) !== hash_file('sha256', $publicFile)) {
                $mismatches[] = $relativePath . ' (content differs)';
            }
        }

        $this->assertSame([], $mismatches, 'Asset mirror mismatches:' . PHP_EOL . implode(PHP_EOL, $mismatches));
    }

    /**
     * @return array<string, string>
     */
    protected function assetFileMap(string $basePath, array $excludedPaths, array $excludedPrefixes): array
    {
        $files = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($basePath, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }

            $relativePath = str_replace('\\', '/', substr($file->getPathname(), strlen($basePath) + 1));

            if (in_array($relativePath, $excludedPaths, true)) {
                continue;
            }

            $isExcludedByPrefix = false;

            foreach ($excludedPrefixes as $prefix) {
                if (str_starts_with($relativePath, $prefix)) {
                    $isExcludedByPrefix = true;
                    break;
                }
            }

            if ($isExcludedByPrefix) {
                continue;
            }

            $files[$relativePath] = $file->getPathname();
        }

        ksort($files);

        return $files;
    }
}
