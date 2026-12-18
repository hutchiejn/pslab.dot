<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class ThemeLogoAssetTest extends TestCase
{
    public function test_uploaded_theme_logos_are_used_across_shared_site_surfaces(): void
    {
        $settings = file_get_contents(resource_path('views/admin/settings/general.blade.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Admin/Settings/GeneralController.php'));
        $brand = file_get_contents(resource_path('views/includes/brand.blade.php'));
        $userNavbar = file_get_contents(resource_path('views/includes/navigation/shared.blade.php'));
        $about = file_get_contents(resource_path('views/landing/pages/about.blade.php'));

        $this->assertStringContainsString("name=\"media[dark_logo]\"", $settings);
        $this->assertStringContainsString("name=\"media[light_logo]\"", $settings);
        $this->assertStringContainsString("admin_lang('Light Theme Logo')", $settings);
        $this->assertStringContainsString("admin_lang('Dark Theme Logo')", $settings);
        $this->assertStringContainsString("'media.dark_logo' => 'nullable|mimes:png,jpg,jpeg,svg'", $controller);
        $this->assertStringContainsString("'media.light_logo' => 'nullable|mimes:png,jpg,jpeg,svg'", $controller);
        $this->assertStringContainsString("fileUpload(\$request->file('media.dark_logo')", $controller);
        $this->assertStringContainsString("fileUpload(\$request->file('media.light_logo')", $controller);

        $this->assertStringContainsString('media.dark_logo', $brand);
        $this->assertStringContainsString('media.light_logo', $brand);
        $this->assertStringContainsString("@include('includes.brand')", $userNavbar);
        $this->assertStringNotContainsString('logo psl-brand', $userNavbar);
        $this->assertStringContainsString('$settings->media->dark_logo', $about);
        $this->assertStringContainsString('$settings->media->light_logo', $about);

        foreach ([$brand, $about] as $view) {
            $this->assertStringContainsString('logo-dark', $view);
            $this->assertStringContainsString('logo-light', $view);
        }

        foreach ([base_path('../assets/extra/css/custom.css'), public_path('assets/extra/css/custom.css')] as $path) {
            $css = file_get_contents($path);

            $this->assertStringContainsString('html[data-theme="light"] .logo-dark', $css);
            $this->assertStringContainsString('html[data-theme="dark"] .logo-light', $css);
            $this->assertStringContainsString('html[data-theme="light"] .logo-light', $css);
            $this->assertStringContainsString('html[data-theme="dark"] .logo-dark', $css);
        }
    }
}
