<?php

namespace Tests\Unit\System;

use App\Services\System\SystemOperationsMonitorService;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class SystemOperationsMonitorServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();

        Schema::dropIfExists('system_operation_runs');
        Schema::dropIfExists('system_scheduled_tasks');

        Schema::create('system_scheduled_tasks', function (Blueprint $table) {
            $table->id();
            $table->char('task_key', 64)->unique();
            $table->string('name');
            $table->text('command')->nullable();
            $table->string('expression', 100);
            $table->string('timezone', 100)->nullable();
            $table->string('last_status', 30)->nullable()->index();
            $table->timestamp('last_started_at')->nullable()->index();
            $table->timestamp('last_finished_at')->nullable();
            $table->timestamp('last_failed_at')->nullable();
            $table->timestamp('last_skipped_at')->nullable();
            $table->unsignedInteger('last_duration_ms')->nullable();
            $table->text('last_error_summary')->nullable();
            $table->timestamps();
        });

        Schema::create('system_operation_runs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30)->index();
            $table->string('operation_key', 191)->nullable()->index();
            $table->string('name');
            $table->string('connection', 100)->nullable()->index();
            $table->string('queue', 100)->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('bot_id')->nullable()->index();
            $table->string('context_label', 120)->nullable();
            $table->string('status', 30)->index();
            $table->unsignedSmallInteger('attempt')->default(0);
            $table->timestamp('started_at')->nullable()->index();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('error_summary')->nullable();
            $table->timestamps();
        });
    }

    public function test_dashboard_flags_missed_scheduler_and_delayed_queue_without_exposing_secret_text(): void
    {
        $now = now();

        DB::table('system_scheduled_tasks')->insert([
            [
                'task_key' => hash('sha256', 'healthy'),
                'name' => 'prices:collect',
                'command' => 'prices:collect',
                'expression' => '* * * * *',
                'timezone' => config('app.timezone'),
                'last_status' => 'success',
                'last_started_at' => $now->copy()->subSeconds(25),
                'last_finished_at' => $now->copy()->subSeconds(24),
                'last_failed_at' => null,
                'last_skipped_at' => null,
                'last_duration_ms' => 1000,
                'last_error_summary' => null,
                'created_at' => $now->copy()->subMinutes(10),
                'updated_at' => $now,
            ],
            [
                'task_key' => hash('sha256', 'missed'),
                'name' => 'bots:queue-scale-in-protection',
                'command' => 'bots:queue-scale-in-protection',
                'expression' => '* * * * *',
                'timezone' => config('app.timezone'),
                'last_status' => 'success',
                'last_started_at' => $now->copy()->subMinutes(5),
                'last_finished_at' => $now->copy()->subMinutes(5),
                'last_failed_at' => null,
                'last_skipped_at' => null,
                'last_duration_ms' => 500,
                'last_error_summary' => null,
                'created_at' => $now->copy()->subMinutes(10),
                'updated_at' => $now,
            ],
        ]);

        DB::table('jobs')->insert([
            'queue' => 'bot-webhooks',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\ReconcilePendingScaleIn']),
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => $now->timestamp - 180,
            'created_at' => $now->timestamp - 180,
        ]);

        DB::table('failed_jobs')->insert([
            'uuid' => 'failed-secret-test',
            'connection' => 'database',
            'queue' => 'bot-webhooks',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\ReconcilePendingScaleIn']),
            'exception' => "RuntimeException: Authorization: Bearer super-secret-token\nstack trace",
            'failed_at' => $now,
        ]);

        $dashboard = app(SystemOperationsMonitorService::class)->dashboard();

        $missed = $dashboard['scheduledTasks']
            ->firstWhere('name', 'bots:queue-scale-in-protection');
        $queue = $dashboard['queues']->firstWhere('queue', 'bot-webhooks');
        $failure = $dashboard['recentFailures']->first();

        $this->assertSame('missed', $missed->health);
        $this->assertSame('delayed', $queue->health);
        $this->assertSame(1, $queue->waiting);
        $this->assertSame(1, $queue->failed_24h);
        $this->assertStringContainsString('[redacted]', $failure->error_summary);
        $this->assertStringNotContainsString('super-secret-token', $failure->error_summary);
    }


    public function test_queue_lifecycle_records_only_sanitized_execution_metadata(): void
    {
        $job = \Mockery::mock(Job::class);
        $job->shouldReceive('payload')->andReturn([
            'uuid' => 'queue-monitor-job-1',
            'displayName' => 'App\\Jobs\\ReconcilePendingScaleIn',
            'data' => ['command' => 'secret serialized payload that must not be stored'],
        ]);
        $job->shouldReceive('getJobId')->andReturn('42');
        $job->shouldReceive('getQueue')->andReturn('bot-webhooks');
        $job->shouldReceive('resolveName')->andReturn('App\\Jobs\\ReconcilePendingScaleIn');
        $job->shouldReceive('attempts')->andReturn(1);

        $monitor = app(SystemOperationsMonitorService::class);
        $monitor->queueJobProcessing(new JobProcessing('database', $job));
        $monitor->tagCurrentQueueRun($job, 17, 29, 'Scale-In reconciliation');
        $monitor->queueJobProcessed(new JobProcessed('database', $job));

        $run = DB::table('system_operation_runs')
            ->where('operation_key', 'queue-monitor-job-1')
            ->first();

        $this->assertNotNull($run);
        $this->assertSame('queue', $run->kind);
        $this->assertSame('ReconcilePendingScaleIn', $run->name);
        $this->assertSame('database', $run->connection);
        $this->assertSame('bot-webhooks', $run->queue);
        $this->assertSame(17, (int) $run->user_id);
        $this->assertSame(29, (int) $run->bot_id);
        $this->assertSame('Scale-In reconciliation', $run->context_label);
        $this->assertSame('success', $run->status);

        $stored = json_encode((array) $run);
        $this->assertStringNotContainsString('secret serialized payload', $stored);
    }

    public function test_admin_rerun_executes_only_approved_attention_commands_and_records_manual_context(): void
    {
        $now = now();

        DB::table('system_scheduled_tasks')->insert([
            [
                'task_key' => hash('sha256', 'approved-rerun'),
                'name' => 'bots:queue-scale-in-protection',
                'command' => 'bots:queue-scale-in-protection',
                'expression' => '* * * * *',
                'timezone' => config('app.timezone'),
                'last_status' => 'failed',
                'last_started_at' => $now->copy()->subMinutes(2),
                'last_finished_at' => $now->copy()->subMinutes(2),
                'last_failed_at' => $now->copy()->subMinutes(2),
                'last_skipped_at' => null,
                'last_duration_ms' => 100,
                'last_error_summary' => 'Temporary recovery failure',
                'created_at' => $now->copy()->subMinutes(10),
                'updated_at' => $now,
            ],
            [
                'task_key' => hash('sha256', 'blocked-rerun'),
                'name' => 'transactions:unpaid-delete',
                'command' => 'transactions:unpaid-delete',
                'expression' => '7 * * * *',
                'timezone' => config('app.timezone'),
                'last_status' => 'failed',
                'last_started_at' => $now->copy()->subHour(),
                'last_finished_at' => $now->copy()->subHour(),
                'last_failed_at' => $now->copy()->subHour(),
                'last_skipped_at' => null,
                'last_duration_ms' => 100,
                'last_error_summary' => 'Deletion task failed',
                'created_at' => $now->copy()->subDay(),
                'updated_at' => $now,
            ],
        ]);

        $kernel = \Mockery::mock(ConsoleKernel::class);
        $kernel->shouldReceive('call')
            ->once()
            ->with(
                'bots:queue-scale-in-protection',
                [],
                \Mockery::type(BufferedOutput::class)
            )
            ->andReturn(0);

        $monitor = app(SystemOperationsMonitorService::class);
        $dashboard = $monitor->dashboard();

        $approved = $dashboard['scheduledTasks']->firstWhere('name', 'bots:queue-scale-in-protection');
        $blocked = $dashboard['scheduledTasks']->firstWhere('name', 'transactions:unpaid-delete');

        $this->assertTrue($approved->can_rerun);
        $this->assertFalse($blocked->can_rerun);
        $this->assertSame(1, $dashboard['summary']['scheduled_rerunnable']);

        $result = $monitor->rerunScheduledTask($approved->task_key, $kernel);

        $this->assertTrue($result['success']);
        $this->assertSame(
            'success',
            DB::table('system_scheduled_tasks')->where('task_key', $approved->task_key)->value('last_status')
        );

        $manualRun = DB::table('system_operation_runs')
            ->where('kind', 'scheduler')
            ->where('operation_key', $approved->task_key)
            ->latest('id')
            ->first();

        $this->assertNotNull($manualRun);
        $this->assertSame('success', $manualRun->status);
        $this->assertSame('Manual admin rerun', $manualRun->context_label);

        $blockedResult = $monitor->rerunScheduledTask($blocked->task_key, $kernel);

        $this->assertFalse($blockedResult['success']);
        $this->assertSame(
            'failed',
            DB::table('system_scheduled_tasks')->where('task_key', $blocked->task_key)->value('last_status')
        );
    }

    public function test_schedule_registration_and_status_updates_are_persistent_and_sanitized(): void
    {
        $schedule = app(Schedule::class);
        $schedule->command('system:prune-operations')->everyMinute();

        $monitor = app(SystemOperationsMonitorService::class);
        $monitor->attachScheduleMonitoring($schedule);

        $task = DB::table('system_scheduled_tasks')
            ->where('name', 'system:prune-operations')
            ->first();

        $this->assertNotNull($task);

        $definition = [
            'task_key' => $task->task_key,
            'name' => $task->name,
            'command' => $task->command,
            'expression' => $task->expression,
            'timezone' => $task->timezone,
        ];

        $monitor->scheduledStarted($definition);
        $this->assertSame(
            'running',
            DB::table('system_scheduled_tasks')->where('task_key', $task->task_key)->value('last_status')
        );

        $monitor->scheduledFailed(
            $task->task_key,
            'token=abcdef123 password=hunter2 remote scheduler failure'
        );

        $failed = DB::table('system_scheduled_tasks')
            ->where('task_key', $task->task_key)
            ->first();

        $this->assertSame('failed', $failed->last_status);
        $this->assertStringContainsString('token=[redacted]', $failed->last_error_summary);
        $this->assertStringContainsString('password=[redacted]', $failed->last_error_summary);
        $this->assertStringNotContainsString('abcdef123', $failed->last_error_summary);
        $this->assertStringNotContainsString('hunter2', $failed->last_error_summary);

        $run = DB::table('system_operation_runs')
            ->where('kind', 'scheduler')
            ->where('operation_key', $task->task_key)
            ->latest('id')
            ->first();

        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('token=[redacted]', $run->error_summary);
    }
}
