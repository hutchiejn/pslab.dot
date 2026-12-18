<?php

namespace Tests\Unit\System;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SystemOperationsArchitectureTest extends TestCase
{
    public function test_admin_operations_dashboard_uses_allowlisted_scheduler_recovery_and_stays_safe(): void
    {
        $routes = file_get_contents(base_path('routes/admin.php'));
        $sidebar = file_get_contents(resource_path('views/admin/includes/sidebar.blade.php'));
        $view = file_get_contents(resource_path('views/admin/system/operations.blade.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Admin/System/OperationsController.php'));
        $service = file_get_contents(app_path('Services/System/SystemOperationsMonitorService.php'));

        $this->assertNotEmpty(app('blade.compiler')->compileString($view));

        $this->assertStringContainsString(
            "Route::get('operations', 'OperationsController@index')->name('operations.index');",
            $routes
        );
        $this->assertStringContainsString(
            "Route::post('operations/{taskKey}/run', 'OperationsController@run')",
            $routes
        );
        $this->assertStringContainsString("->middleware('throttle:6,1')", $routes);
        $this->assertStringContainsString("route('admin.system.operations.index')", $sidebar);
        $this->assertStringContainsString('rerunScheduledTask($taskKey, $consoleKernel)', $controller);
        $this->assertStringContainsString('@csrf', $view);
        $this->assertStringContainsString("route('admin.system.operations.run', \$task->task_key)", $view);
        $this->assertStringContainsString('Run now', $view);

        foreach ([
            "'prices:collect'",
            "'bots:update-pnl'",
            "'bots:queue-scheduled-actions'",
            "'bots:queue-scale-in-protection'",
            "'bots:queue-sl-tp'",
        ] as $allowedCommand) {
            $this->assertStringContainsString($allowedCommand, $service);
        }

        foreach ([
            'Scheduler',
            'Recent Scheduler Runs',
            'Queue Health',
            'Recent Queue Executions',
            'Recent Failed Jobs',
            'Attention Required',
            'Monitored Tasks',
            'can run now',
            'review only',
            'Safe Recovery',
            'id="operations-scheduler"',
        ] as $section) {
            $this->assertStringContainsString($section, $view);
        }

        $this->assertStringContainsString('$rerunnableAttentionTasks', $view);
        $this->assertStringContainsString('$reviewOnlyAttentionTasks', $view);
        $this->assertLessThan(
            strpos($view, 'id="operations-scheduler"'),
            strpos($view, 'Attention Required')
        );

        foreach ([
            'queue:retry',
            'Artisan::call',
            'payload }}',
            'exception }}',
            'name="command"',
        ] as $unsafeControl) {
            $this->assertStringNotContainsString($unsafeControl, $view);
        }
    }

    public function test_monitoring_uses_central_queue_events_and_scheduler_hooks(): void
    {
        $provider = file_get_contents(app_path('Providers/EventServiceProvider.php'));
        $kernel = file_get_contents(app_path('Console/Kernel.php'));
        $service = file_get_contents(app_path('Services/System/SystemOperationsMonitorService.php'));

        foreach ([
            'JobProcessing::class',
            'JobProcessed::class',
            'JobExceptionOccurred::class',
            'JobFailed::class',
            'ScheduledTaskSkipped::class',
            'ScheduledTaskFailed::class',
        ] as $event) {
            $this->assertStringContainsString($event, $provider);
        }

        $this->assertStringContainsString(
            'attachScheduleMonitoring($schedule)',
            $kernel
        );
        $this->assertStringContainsString(
            "system:prune-operations",
            $kernel
        );
        $this->assertStringContainsString(
            '->onSuccess(',
            $service
        );
        $this->assertStringContainsString(
            '->onFailure(',
            $service
        );
        $this->assertStringContainsString(
            "private const KNOWN_DATABASE_QUEUES = ['default', 'bot-webhooks', 'bot-copy'];",
            $service
        );
        $this->assertStringContainsString(
            'System operations monitoring could not record an event.',
            $service
        );
    }

    public function test_operations_routes_are_admin_protected(): void
    {
        foreach (['admin.system.operations.index', 'admin.system.operations.run'] as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, $routeName);
            $middleware = $route->gatherMiddleware();

            $this->assertContains('admin', $middleware, $routeName);
            $this->assertContains('admin.2fa', $middleware, $routeName);
            $this->assertContains('demo', $middleware, $routeName);
        }

        $runRoute = Route::getRoutes()->getByName('admin.system.operations.run');
        $this->assertContains('throttle:6,1', $runRoute->gatherMiddleware());
        $this->assertContains('POST', $runRoute->methods());
    }
}
