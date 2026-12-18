<?php

namespace Tests\Feature\Assets;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PublicSiteNameSettingsTest extends TestCase
{
    public function test_public_page_brand_copy_uses_the_general_site_name_setting(): void
    {
        $paths = array_merge(
            File::allFiles(resource_path('views/landing')),
            File::allFiles(resource_path('views/public-bots')),
            File::allFiles(resource_path('views/partials/pricing')),
            [
                new \SplFileInfo(resource_path('views/contact.blade.php')),
                new \SplFileInfo(resource_path('views/tools/tradingview-analyzer.blade.php')),
                new \SplFileInfo(resource_path('views/user/tutorials/tradingview.blade.php')),
            ]
        );
        $paths = array_filter($paths, fn (\SplFileInfo $path): bool => str_ends_with($path->getFilename(), '.blade.php'));
        $legacyBranding = [];

        foreach ($paths as $path) {
            $lines = file($path->getPathname(), FILE_IGNORE_NEW_LINES);

            foreach ($lines as $lineNumber => $line) {
                if (preg_match('/pine\s*script\s*lab/i', $line) && !str_contains($line, 'site_name')) {
                    $legacyBranding[] = $path->getPathname() . ':' . ($lineNumber + 1);
                }
            }
        }

        $this->assertNotEmpty($paths);
        $this->assertSame([], $legacyBranding, 'Public templates contain hard-coded legacy branding.');
    }

    public function test_both_public_faq_sets_are_normalized_by_the_shared_service(): void
    {
        $service = file_get_contents(app_path('Services/FaqContentService.php'));
        $controller = file_get_contents(app_path('Http/Controllers/LandingController.php'));
        $homepage = file_get_contents(resource_path('views/landing/partials/automation-home.blade.php'));

        $this->assertStringContainsString("settings('general')", $service);
        $this->assertStringContainsString("str_ireplace(['PineScriptLab', 'PineScript Lab']", $service);
        $this->assertStringContainsString('public function automationFaqs(): array', $service);
        $this->assertStringContainsString('$faqContentService->automationFaqs()', $controller);
        $this->assertStringNotContainsString("config('landing.automation_faqs'", $homepage);
    }

    public function test_faq_page_uses_the_same_automation_answers_as_the_homepage(): void
    {
        $faqs = [['question' => 'Can I use TradingView alerts?', 'answer' => 'Yes. Connect your bot webhook.']];
        $service = \Mockery::mock(\App\Services\FaqContentService::class);
        $service->shouldReceive('automationFaqs')->once()->andReturn($faqs);

        $view = app(\App\Http\Controllers\LandingController::class)->faqs($service);

        $this->assertSame('landing.pages.faq', $view->name());
        $this->assertSame($faqs, $view->getData()['faqs']);
    }
}
