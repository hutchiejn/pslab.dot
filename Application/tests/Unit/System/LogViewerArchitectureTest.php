<?php

namespace Tests\Unit\System;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class LogViewerArchitectureTest extends TestCase
{
    public function test_log_viewer_routes_keep_the_admin_security_boundary(): void
    {
        foreach (['admin.system.logs.index', 'admin.system.logs.download', 'admin.system.logs.clear'] as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, $routeName);
            $this->assertContains('admin', $route->gatherMiddleware(), $routeName);
            $this->assertContains('admin.2fa', $route->gatherMiddleware(), $routeName);
            $this->assertContains('demo', $route->gatherMiddleware(), $routeName);
        }

        $this->assertContains('throttle:3,1', Route::getRoutes()->getByName('admin.system.logs.clear')->gatherMiddleware());
    }

    public function test_sidebar_and_view_expose_the_expected_log_management_controls(): void
    {
        $sidebar = file_get_contents(resource_path('views/admin/includes/sidebar.blade.php'));
        $view = file_get_contents(resource_path('views/admin/system/logs.blade.php'));

        $this->assertStringContainsString("route('admin.system.logs.index')", $sidebar);
        $this->assertStringContainsString("route('admin.system.logs.download'", $view);
        $this->assertStringContainsString("route('admin.system.logs.clear')", $view);
        $this->assertStringContainsString('data-log-search', $view);
    }
}
