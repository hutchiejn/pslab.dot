<?php

namespace Tests\Unit\System;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class UserOperationsArchitectureTest extends TestCase
{
    public function test_user_operations_page_is_owned_read_only_and_does_not_render_sensitive_queue_fields(): void
    {
        $routes = file_get_contents(base_path('routes/web.php'));
        $menu = file_get_contents(resource_path('views/global/user-menu.blade.php'));
        $view = file_get_contents(resource_path('views/user/operations/index.blade.php'));
        $controller = file_get_contents(app_path('Http/Controllers/User/OperationsController.php'));

        $this->assertNotEmpty(app('blade.compiler')->compileString($view));

        $this->assertStringContainsString(
            "Route::get('operations', 'OperationsController@index')->name('operations.index');",
            $routes
        );
        $this->assertStringContainsString("route('user.operations.index')", $menu);
        $this->assertStringContainsString("->where('user_id', \$userId)", $controller);
        $this->assertStringContainsString('This page is read-only', $view);
        $this->assertStringContainsString("route('user.bots.show', \$operation->bot->hash)", $view);
        $this->assertStringContainsString('bot-metric', $view);
        $this->assertStringContainsString('bot-badge-active', $view);
        $this->assertStringContainsString('bot-badge-error', $view);
        $this->assertStringContainsString('bot-callout-warning', $view);
        $this->assertStringContainsString('Bots in Scope', $view);
        $this->assertStringContainsString('In Progress', $view);
        $this->assertStringContainsString('Needs Attention', $view);
        $this->assertStringContainsString('Recent Activity', $view);
        $this->assertStringContainsString('Updated {{ $refreshedAt->diffForHumans() }}', $view);
        $this->assertStringNotContainsString('alert alert-warning', $view);
        $this->assertStringNotContainsString('bot-badge-success', $view);
        $this->assertStringNotContainsString('bot-badge-danger', $view);
        $this->assertLessThan(
            strpos($view, '<h6 class="bot-panel-title mb-1">System Checks</h6>'),
            strpos($view, '<h6 class="bot-panel-title mb-0">Your Bot Operations</h6>')
        );
        $this->assertLessThan(
            strpos($view, 'View scope'),
            strpos($view, 'Updated {{ $refreshedAt->diffForHumans() }}')
        );

        foreach ([
            'queue:retry',
            'Artisan::call',
            'payload }}',
            'exception }}',
            'client_order_id',
            'exchange_order_id',
            'API Key',
        ] as $unsafeOutput) {
            $this->assertStringNotContainsString($unsafeOutput, $view);
        }
    }


    public function test_user_operations_route_keeps_the_existing_authenticated_user_middleware(): void
    {
        $route = Route::getRoutes()->getByName('user.operations.index');

        $this->assertNotNull($route);
        $middleware = $route->gatherMiddleware();

        foreach (['auth', 'oauth.complete', 'verified', '2fa.verify'] as $required) {
            $this->assertContains($required, $middleware);
        }
    }

    public function test_user_visible_bot_jobs_tag_the_existing_central_queue_run(): void
    {
        foreach ([
            'ReconcilePendingScaleIn.php',
            'ReconcileScaleInProtection.php',
            'ExecuteBotScheduledAction.php',
            'ProcessBotWebhookEvent.php',
            'SyncClosedBotPosition.php',
            'EvaluateChildBotSlTp.php',
            'ExecuteChildBotAction.php',
            'PropagateParentAction.php',
        ] as $job) {
            $source = file_get_contents(app_path('Jobs/' . $job));
            $this->assertStringContainsString('tagCurrentQueueRun(', $source, $job);
        }
    }

    public function test_user_operations_context_is_optional_and_does_not_replace_phase_one_queue_events(): void
    {
        $service = file_get_contents(app_path('Services/System/SystemOperationsMonitorService.php'));
        $provider = file_get_contents(app_path('Providers/EventServiceProvider.php'));

        $this->assertStringContainsString('public function tagCurrentQueueRun(', $service);
        $this->assertStringContainsString('public function userDashboard(', $service);
        $this->assertStringContainsString('JobProcessing::class', $provider);
        $this->assertStringContainsString('JobProcessed::class', $provider);
        $this->assertStringContainsString('JobFailed::class', $provider);
    }
}
