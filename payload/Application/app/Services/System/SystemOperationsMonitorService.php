<?php

namespace App\Services\System;

use App\Models\BotPosition;
use App\Models\BotScaleInExecution;
use App\Models\BotScheduledAction;
use App\Models\BotWebhookEvent;
use Carbon\Carbon;
use Cron\CronExpression;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

class SystemOperationsMonitorService
{
    private const KNOWN_DATABASE_QUEUES = ['default', 'bot-webhooks', 'bot-copy'];

    /**
     * Only commands whose repeated manual execution is part of the existing
     * minute-level recovery/maintenance design may be launched from the admin UI.
     *
     * Reminder, deletion, billing, and arbitrary stored commands stay excluded.
     */
    private const ADMIN_RERUNNABLE_COMMANDS = [
        'prices:collect',
        'bots:update-pnl',
        'bots:queue-scheduled-actions',
        'bots:queue-scale-in-protection',
        'bots:queue-sl-tp',
    ];

    private const ADMIN_RERUNNABLE_HEALTH = ['failed', 'missed'];

    private const SCHEDULE_GRACE_SECONDS = 90;

    private ?bool $scheduledTasksTableReady = null;

    private ?bool $operationRunsTableReady = null;

    public function attachScheduleMonitoring(Schedule $schedule): void
    {
        $this->safely(function () use ($schedule) {
            if (! $this->scheduledTasksTableReady()) {
                return;
            }

            $definitions = collect($schedule->events())
                ->map(fn ($task) => $this->scheduleDefinition($task))
                ->values();

            $this->syncScheduleDefinitions($definitions);

            foreach ($schedule->events() as $task) {
                $definition = $this->scheduleDefinition($task);

                $task->before(function () use ($definition) {
                    $this->scheduledStarted($definition);
                });

                $task->onSuccess(function () use ($definition) {
                    $this->scheduledSucceeded($definition['task_key']);
                });

                $task->onFailure(function () use ($definition) {
                    $this->scheduledFailed(
                        $definition['task_key'],
                        'The scheduled task returned a non-zero exit code.'
                    );
                });
            }
        });
    }

    public function scheduledTaskSkipped(object $task): void
    {
        $this->safely(function () use ($task) {
            if (! $this->scheduledTasksTableReady()) {
                return;
            }

            $definition = $this->scheduleDefinition($task);
            $this->ensureScheduleDefinition($definition);

            $now = now();

            DB::table('system_scheduled_tasks')
                ->where('task_key', $definition['task_key'])
                ->update([
                    'last_status' => 'skipped',
                    'last_skipped_at' => $now,
                    'updated_at' => $now,
                ]);

            $this->recordSchedulerRun(
                $definition,
                'skipped',
                null,
                $now,
                $now
            );
        });
    }

    public function scheduledTaskException(object $task, Throwable $exception): void
    {
        $this->safely(function () use ($task, $exception) {
            if (! $this->scheduledTasksTableReady()) {
                return;
            }

            $definition = $this->scheduleDefinition($task);
            $this->ensureScheduleDefinition($definition);
            $this->scheduledFailed($definition['task_key'], $exception->getMessage());
        });
    }

    public function scheduledStarted(array $definition): void
    {
        $this->safely(function () use ($definition) {
            if (! $this->scheduledTasksTableReady()) {
                return;
            }

            $this->ensureScheduleDefinition($definition);

            $startedAt = now();

            DB::table('system_scheduled_tasks')
                ->where('task_key', $definition['task_key'])
                ->update([
                    'last_status' => 'running',
                    'last_started_at' => $startedAt,
                    'last_error_summary' => null,
                    'updated_at' => $startedAt,
                ]);

            $this->recordSchedulerRun(
                $definition,
                'running',
                null,
                $startedAt,
                null
            );
        });
    }

    public function scheduledSucceeded(string $taskKey): void
    {
        $this->completeScheduledTask($taskKey, 'success');
    }

    public function scheduledFailed(string $taskKey, ?string $message = null): void
    {
        $this->completeScheduledTask($taskKey, 'failed', $message);
    }

    public function queueJobProcessing(JobProcessing $event): void
    {
        $this->safely(function () use ($event) {
            if (! $this->operationRunsTableReady()) {
                return;
            }

            $identity = $this->queueJobIdentity($event->connectionName, $event->job);
            $now = now();

            DB::table('system_operation_runs')->insert([
                'kind' => 'queue',
                'operation_key' => $identity['operation_key'],
                'name' => $identity['name'],
                'connection' => $identity['connection'],
                'queue' => $identity['queue'],
                'status' => 'running',
                'attempt' => $identity['attempt'],
                'started_at' => $now,
                'finished_at' => null,
                'duration_ms' => null,
                'error_summary' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    public function queueJobProcessed(JobProcessed $event): void
    {
        $this->finishQueueRun($event->connectionName, $event->job, 'success');
    }

    public function queueJobExceptionOccurred(JobExceptionOccurred $event): void
    {
        $this->finishQueueRun(
            $event->connectionName,
            $event->job,
            'retrying',
            $event->exception->getMessage()
        );
    }

    public function queueJobFailed(JobFailed $event): void
    {
        $this->finishQueueRun(
            $event->connectionName,
            $event->job,
            'failed',
            $event->exception->getMessage()
        );
    }

    public function dashboard(): array
    {
        $scheduledTasks = $this->scheduledTaskSnapshot()
            ->map(function ($task) {
                $task->can_rerun = $this->canAdminRerunScheduledTask($task);

                return $task;
            });
        $attentionTasks = $scheduledTasks
            ->whereIn('health', ['failed', 'missed', 'invalid'])
            ->sortBy(function ($task) {
                return match ((string) $task->health) {
                    'failed' => 0,
                    'missed' => 1,
                    'invalid' => 2,
                    default => 3,
                };
            })
            ->values();
        $queues = $this->queueSnapshot();
        $recentSchedulerRuns = $this->recentOperationRuns('scheduler', 30);
        $recentRuns = $this->recentOperationRuns('queue', 30);
        $recentFailures = $this->recentFailedJobs();

        return [
            'scheduledTasks' => $scheduledTasks,
            'attentionTasks' => $attentionTasks,
            'queues' => $queues,
            'recentSchedulerRuns' => $recentSchedulerRuns,
            'recentRuns' => $recentRuns,
            'recentFailures' => $recentFailures,
            'summary' => [
                'scheduled_total' => $scheduledTasks->count(),
                'scheduled_attention' => $scheduledTasks
                    ->whereIn('health', ['failed', 'missed', 'invalid'])
                    ->count(),
                'scheduled_rerunnable' => $scheduledTasks->where('can_rerun', true)->count(),
                'queue_waiting' => $queues->sum('waiting'),
                'queue_processing' => $queues->sum('processing'),
                'queue_failed_24h' => $queues->sum('failed_24h'),
                'queue_delayed' => $queues->where('health', 'delayed')->count(),
            ],
            'monitorReady' => $this->scheduledTasksTableReady()
                && $this->operationRunsTableReady(),
        ];
    }

    public function rerunScheduledTask(string $taskKey, ConsoleKernel $consoleKernel): array
    {
        $taskKey = strtolower(trim($taskKey));

        if (! preg_match('/^[a-f0-9]{64}$/', $taskKey)) {
            return $this->rerunResult(false, 'The selected scheduler task is invalid.');
        }

        $task = $this->scheduledTaskSnapshot()
            ->first(fn ($candidate) => hash_equals((string) $candidate->task_key, $taskKey));

        if (! $task) {
            return $this->rerunResult(false, 'The selected scheduler task is no longer available.');
        }

        if (! $this->canAdminRerunScheduledTask($task)) {
            return $this->rerunResult(
                false,
                'This task is not eligible for browser recovery in its current state.'
            );
        }

        $command = trim((string) $task->command);
        $lock = Cache::lock('system-operations:admin-rerun:' . $taskKey, 600);

        if (! $lock->get()) {
            return $this->rerunResult(false, 'A manual rerun for this task is already in progress.');
        }

        try {
            $freshTask = $this->scheduledTaskSnapshot()
                ->first(fn ($candidate) => hash_equals((string) $candidate->task_key, $taskKey));

            if (! $freshTask || ! $this->canAdminRerunScheduledTask($freshTask)) {
                return $this->rerunResult(
                    false,
                    'The task state changed before recovery started. Refresh Operations and review the latest status.'
                );
            }

            $definition = [
                'task_key' => (string) $freshTask->task_key,
                'name' => (string) $freshTask->name,
                'command' => (string) $freshTask->command,
                'expression' => (string) $freshTask->expression,
                'timezone' => (string) ($freshTask->timezone ?: config('app.timezone')),
            ];

            $this->scheduledStarted($definition);
            $this->tagLatestSchedulerRunContext($taskKey, 'Manual admin rerun');

            $output = new BufferedOutput();

            try {
                $exitCode = (int) $consoleKernel->call($command, [], $output);
            } catch (Throwable $exception) {
                $this->scheduledFailed($taskKey, $exception->getMessage());

                return $this->rerunResult(
                    false,
                    'The command failed during the manual rerun. Review the refreshed Operations history.'
                );
            }

            if ($exitCode !== 0) {
                $summary = trim($output->fetch());

                $this->scheduledFailed(
                    $taskKey,
                    $summary !== ''
                        ? $summary
                        : "The manual rerun returned exit code {$exitCode}."
                );

                return $this->rerunResult(
                    false,
                    'The command returned an error. Review the refreshed Operations history.'
                );
            }

            $this->scheduledSucceeded($taskKey);

            return $this->rerunResult(
                true,
                'The recovery command completed successfully.'
            );
        } finally {
            $lock->release();
        }
    }

    private function canAdminRerunScheduledTask(object $task): bool
    {
        return in_array((string) $task->health, self::ADMIN_RERUNNABLE_HEALTH, true)
            && in_array(trim((string) $task->command), self::ADMIN_RERUNNABLE_COMMANDS, true);
    }

    private function rerunResult(bool $success, string $message): array
    {
        return [
            'success' => $success,
            'message' => $message,
        ];
    }

    private function tagLatestSchedulerRunContext(string $taskKey, string $label): void
    {
        if (! $this->operationRunsTableReady()
            || ! Schema::hasColumn('system_operation_runs', 'context_label')) {
            return;
        }

        $runId = DB::table('system_operation_runs')
            ->where('kind', 'scheduler')
            ->where('operation_key', $taskKey)
            ->where('status', 'running')
            ->latest('id')
            ->value('id');

        if (! $runId) {
            return;
        }

        DB::table('system_operation_runs')
            ->where('id', $runId)
            ->update([
                'context_label' => Str::limit($label, 120, ''),
                'updated_at' => now(),
            ]);
    }

    public function prune(int $days = 7): int
    {
        $days = max(1, min($days, 90));

        if (! $this->operationRunsTableReady()) {
            return 0;
        }

        return DB::table('system_operation_runs')
            ->where('created_at', '<', now()->subDays($days))
            ->delete();
    }

    public function tagCurrentQueueRun(?object $job, ?int $userId, ?int $botId, string $label): void
    {
        $this->safely(function () use ($job, $userId, $botId, $label) {
            if (! $job
                || ! $this->operationRunsTableReady()
                || ! Schema::hasColumn('system_operation_runs', 'user_id')
                || ! Schema::hasColumn('system_operation_runs', 'bot_id')) {
                return;
            }

            $operationKey = $this->queueJobOperationKey($job);

            if (! $operationKey) {
                return;
            }

            $run = DB::table('system_operation_runs')
                ->where('kind', 'queue')
                ->where('operation_key', $operationKey)
                ->where('status', 'running')
                ->latest('id')
                ->first();

            if (! $run) {
                return;
            }

            DB::table('system_operation_runs')
                ->where('id', $run->id)
                ->update([
                    'user_id' => $userId && $userId > 0 ? $userId : null,
                    'bot_id' => $botId && $botId > 0 ? $botId : null,
                    'context_label' => Str::limit(trim($label), 120, ''),
                    'updated_at' => now(),
                ]);
        });
    }

    public function userDashboard(int $userId, ?int $botId = null, ?\Carbon\CarbonInterface $cutoff = null): array
    {
        $userId = max(0, $userId);
        $botLookup = $this->userBotLookup($userId, $cutoff);

        if ($botId !== null && ! $botLookup->has($botId)) {
            $botId = null;
        }

        $systemChecks = $this->userSystemChecks();
        $queueServices = $this->userQueueServices();
        $operations = $this->userBotOperations($userId, $botLookup, $botId, $cutoff);
        $recentRuns = $this->userQueueRuns($userId, $botLookup, $botId, $cutoff);

        return [
            'systemChecks' => $systemChecks,
            'queueServices' => $queueServices,
            'operations' => $operations,
            'recentRuns' => $recentRuns,
            'summary' => [
                'bots' => $botId ? 1 : $botLookup->count(),
                'attention' => $operations->whereIn('health', ['attention', 'failed'])->count(),
                'processing' => $operations->where('health', 'processing')->count(),
                'system_attention' => $systemChecks
                    ->whereIn('health', ['failed', 'missed', 'invalid'])
                    ->count()
                    + $queueServices->where('health', 'delayed')->count(),
            ],
            'monitorReady' => $this->scheduledTasksTableReady()
                && $this->operationRunsTableReady(),
        ];
    }

    private function userBotLookup(int $userId, ?\Carbon\CarbonInterface $cutoff): Collection
    {
        if ($userId <= 0 || ! Schema::hasTable('bots')) {
            return collect();
        }

        $query = DB::table('bots')
            ->leftJoin('exchange_api_keys', 'exchange_api_keys.id', '=', 'bots.exchange_api_key_id')
            ->leftJoin('exchanges', 'exchanges.id', '=', 'exchange_api_keys.exchange_id')
            ->where('bots.user_id', $userId)
            ->when($cutoff, fn ($query) => $query->where('bots.created_at', '>=', $cutoff))
            ->orderBy('bots.name')
            ->get([
                'bots.id',
                'bots.hash',
                'bots.name',
                'bots.symbol',
                'exchanges.name as exchange_name',
                'exchanges.driver as exchange_driver',
                'exchanges.market_type as market_type',
            ]);

        return $query->map(function ($bot) {
            $bot->display_name = trim((string) $bot->name) !== ''
                ? (string) $bot->name
                : (string) $bot->symbol;
            $bot->exchange_label = trim((string) ($bot->exchange_name ?? '')) !== ''
                ? (string) $bot->exchange_name
                : 'Exchange';

            return $bot;
        })->keyBy(fn ($bot) => (int) $bot->id);
    }

    private function userSystemChecks(): Collection
    {
        $labels = [
            'prices:collect' => 'Market price updates',
            'bots:update-pnl' => 'Position P&L updates',
            'bots:queue-scheduled-actions' => 'Scheduled actions',
            'bots:queue-scale-in-protection' => 'Scale-In recovery',
            'bots:queue-sl-tp' => 'SL/TP evaluation',
        ];

        return $this->scheduledTaskSnapshot()
            ->filter(function ($task) use ($labels) {
                foreach (array_keys($labels) as $command) {
                    if (str_starts_with((string) $task->name, $command)) {
                        return true;
                    }
                }

                return false;
            })
            ->map(function ($task) use ($labels) {
                $command = collect(array_keys($labels))
                    ->first(fn (string $candidate) => str_starts_with((string) $task->name, $candidate));

                return (object) [
                    'label' => $labels[$command] ?? 'Trading service',
                    'health' => (string) $task->health,
                    'last_finished_at' => $task->last_finished_at
                        ? Carbon::parse($task->last_finished_at)
                        : null,
                    'next_due_at' => $task->next_due_at,
                ];
            })
            ->values();
    }

    private function userQueueServices(): Collection
    {
        $labels = [
            'bot-webhooks' => 'Trading & recovery jobs',
            'bot-copy' => 'Copy trading jobs',
            'default' => 'Background jobs',
        ];

        return $this->queueSnapshot()
            ->filter(fn ($queue) => isset($labels[$queue->queue]))
            ->map(fn ($queue) => (object) [
                'label' => $labels[$queue->queue],
                'health' => $queue->health,
                'last_job_status' => $queue->last_job_status,
                'last_job_finished_at' => $queue->last_job_finished_at,
            ])
            ->values();
    }

    private function userQueueRuns(int $userId, Collection $botLookup, ?int $botId, ?\Carbon\CarbonInterface $cutoff): Collection
    {
        if ($userId <= 0
            || ! $this->operationRunsTableReady()
            || ! Schema::hasColumn('system_operation_runs', 'user_id')
            || ! Schema::hasColumn('system_operation_runs', 'bot_id')) {
            return collect();
        }

        return DB::table('system_operation_runs')
            ->where('kind', 'queue')
            ->where('user_id', $userId)
            ->when($botId, fn ($query) => $query->where('bot_id', $botId))
            ->when($cutoff, fn ($query) => $query->whereIn('bot_id', $botLookup->keys()->all())->where('created_at', '>=', $cutoff))
            ->latest('id')
            ->limit(30)
            ->get([
                'bot_id',
                'name',
                'context_label',
                'queue',
                'status',
                'attempt',
                'started_at',
                'finished_at',
                'duration_ms',
                'created_at',
            ])
            ->map(function ($run) use ($botLookup) {
                $run->bot = $run->bot_id ? $botLookup->get((int) $run->bot_id) : null;
                $run->label = $this->friendlyQueueRunLabel($run->context_label, $run->name);
                $run->queue_label = match ((string) $run->queue) {
                    'bot-webhooks' => 'Trading & recovery',
                    'bot-copy' => 'Copy trading',
                    default => 'Background',
                };
                $run->health = match ((string) $run->status) {
                    'success' => 'healthy',
                    'running', 'retrying' => 'processing',
                    'failed' => 'failed',
                    default => 'attention',
                };
                $run->started_at = $run->started_at ? Carbon::parse($run->started_at) : null;
                $run->finished_at = $run->finished_at ? Carbon::parse($run->finished_at) : null;
                $run->message = $run->status === 'failed'
                    ? 'This background operation could not complete. Check the bot activity or try again after the service recovers.'
                    : null;

                return $run;
            });
    }

    private function userBotOperations(int $userId, Collection $botLookup, ?int $botId, ?\Carbon\CarbonInterface $cutoff): Collection
    {
        if ($userId <= 0 || $botLookup->isEmpty()) {
            return collect();
        }

        $botIds = $botId ? collect([$botId]) : $botLookup->keys();
        $operations = collect();

        if (Schema::hasTable('bot_scale_in_executions')) {
            DB::table('bot_scale_in_executions')
                ->whereIn('bot_id', $botIds->all())
                ->when($cutoff, fn ($query) => $query->where('updated_at', '>=', $cutoff))
                ->where(function ($query) {
                    $query->whereIn('status', [
                        BotScaleInExecution::STATUS_PREPARED,
                        BotScaleInExecution::STATUS_SUBMITTED,
                        BotScaleInExecution::STATUS_UNKNOWN,
                        BotScaleInExecution::STATUS_FAILED,
                    ])->orWhere('protection_status', BotScaleInExecution::PROTECTION_DEGRADED)
                        ->orWhere('updated_at', '>=', now()->subDay());
                })
                ->latest('updated_at')
                ->limit(30)
                ->get([
                    'bot_id',
                    'status',
                    'protection_status',
                    'status_message',
                    'submitted_at',
                    'filled_at',
                    'updated_at',
                ])
                ->each(function ($execution) use ($operations, $botLookup) {
                    $status = (string) $execution->status;
                    $protection = (string) ($execution->protection_status ?? '');
                    $health = match (true) {
                        $status === BotScaleInExecution::STATUS_FAILED => 'failed',
                        $status === BotScaleInExecution::STATUS_UNKNOWN,
                        $status === BotScaleInExecution::STATUS_SUBMITTED,
                        $status === BotScaleInExecution::STATUS_PREPARED,
                        $protection === BotScaleInExecution::PROTECTION_DEGRADED => 'processing',
                        default => 'healthy',
                    };
                    $label = $protection === BotScaleInExecution::PROTECTION_DEGRADED
                        ? 'Scale-In protection recovery'
                        : 'Scale-In';
                    $displayStatus = match (true) {
                        $protection === BotScaleInExecution::PROTECTION_DEGRADED => 'Recovering protection',
                        $status === BotScaleInExecution::STATUS_PREPARED => 'Preparing',
                        $status === BotScaleInExecution::STATUS_SUBMITTED => 'Awaiting exchange confirmation',
                        $status === BotScaleInExecution::STATUS_UNKNOWN => 'Reconciling with exchange',
                        $status === BotScaleInExecution::STATUS_FAILED => 'Failed',
                        default => 'Completed',
                    };

                    $operations->push((object) [
                        'bot' => $botLookup->get((int) $execution->bot_id),
                        'label' => $label,
                        'status' => $displayStatus,
                        'health' => $health,
                        'message' => $status === BotScaleInExecution::STATUS_FAILED
                            ? $this->userSafeOperationMessage($execution->status_message, 'The Scale-In could not be completed.')
                            : null,
                        'occurred_at' => Carbon::parse($execution->updated_at),
                    ]);
                });
        }

        if (Schema::hasTable('bot_scheduled_actions')) {
            DB::table('bot_scheduled_actions')
                ->whereIn('bot_id', $botIds->all())
                ->when($cutoff, fn ($query) => $query->where('updated_at', '>=', $cutoff))
                ->where(function ($query) {
                    $query->whereIn('status', [
                        BotScheduledAction::STATUS_PENDING,
                        BotScheduledAction::STATUS_EXECUTING,
                        BotScheduledAction::STATUS_FAILED,
                    ])->orWhere('updated_at', '>=', now()->subDay());
                })
                ->latest('updated_at')
                ->limit(30)
                ->get(['bot_id', 'action', 'status', 'failure_message', 'scheduled_at', 'updated_at'])
                ->each(function ($action) use ($operations, $botLookup) {
                    $status = (string) $action->status;
                    $operations->push((object) [
                        'bot' => $botLookup->get((int) $action->bot_id),
                        'label' => ucfirst((string) $action->action) . ' scheduled action',
                        'status' => match ($status) {
                            BotScheduledAction::STATUS_PENDING => 'Waiting for trigger',
                            BotScheduledAction::STATUS_EXECUTING => 'Executing',
                            BotScheduledAction::STATUS_EXECUTED => 'Completed',
                            BotScheduledAction::STATUS_FAILED => 'Failed',
                            BotScheduledAction::STATUS_SKIPPED => 'Skipped',
                            BotScheduledAction::STATUS_CANCELLED => 'Cancelled',
                            default => ucfirst($status),
                        },
                        'health' => match ($status) {
                            BotScheduledAction::STATUS_FAILED => 'failed',
                            BotScheduledAction::STATUS_PENDING,
                            BotScheduledAction::STATUS_EXECUTING => 'processing',
                            default => 'healthy',
                        },
                        'message' => $status === BotScheduledAction::STATUS_FAILED
                            ? $this->userSafeOperationMessage($action->failure_message, 'The scheduled action could not be completed.')
                            : null,
                        'occurred_at' => Carbon::parse($action->updated_at),
                    ]);
                });
        }

        if (Schema::hasTable('bot_webhook_events')) {
            DB::table('bot_webhook_events')
                ->whereIn('bot_id', $botIds->all())
                ->when($cutoff, fn ($query) => $query->where('updated_at', '>=', $cutoff))
                ->where(function ($query) {
                    $query->whereIn('status', [
                        BotWebhookEvent::STATUS_PENDING,
                        BotWebhookEvent::STATUS_PROCESSING,
                        BotWebhookEvent::STATUS_FAILED,
                    ])->orWhere('updated_at', '>=', now()->subHours(12));
                })
                ->latest('updated_at')
                ->limit(30)
                ->get(['bot_id', 'action', 'status', 'status_message', 'updated_at'])
                ->each(function ($event) use ($operations, $botLookup) {
                    $status = (string) $event->status;
                    $operations->push((object) [
                        'bot' => $botLookup->get((int) $event->bot_id),
                        'label' => 'Webhook ' . (trim((string) $event->action) !== '' ? strtolower((string) $event->action) : 'processing'),
                        'status' => match ($status) {
                            BotWebhookEvent::STATUS_PENDING => 'Waiting',
                            BotWebhookEvent::STATUS_PROCESSING => 'Processing',
                            BotWebhookEvent::STATUS_SUCCESS => 'Completed',
                            BotWebhookEvent::STATUS_FAILED => 'Failed',
                            BotWebhookEvent::STATUS_IGNORED => 'Ignored',
                            default => ucfirst($status),
                        },
                        'health' => match ($status) {
                            BotWebhookEvent::STATUS_FAILED => 'failed',
                            BotWebhookEvent::STATUS_PENDING,
                            BotWebhookEvent::STATUS_PROCESSING => 'processing',
                            default => 'healthy',
                        },
                        'message' => $status === BotWebhookEvent::STATUS_FAILED
                            ? $this->userSafeOperationMessage($event->status_message, 'The webhook action could not be completed.')
                            : null,
                        'occurred_at' => Carbon::parse($event->updated_at),
                    ]);
                });
        }

        if (Schema::hasTable('bot_positions')) {
            DB::table('bot_positions')
                ->whereIn('bot_id', $botIds->all())
                ->whereIn('close_status', [
                    BotPosition::CLOSE_STATUS_PENDING_SYNC,
                    BotPosition::CLOSE_STATUS_SYNC_FAILED,
                ])
                ->latest('updated_at')
                ->limit(20)
                ->get(['bot_id', 'close_status', 'close_sync_error', 'updated_at'])
                ->each(function ($position) use ($operations, $botLookup) {
                    $failed = $position->close_status === BotPosition::CLOSE_STATUS_SYNC_FAILED;
                    $operations->push((object) [
                        'bot' => $botLookup->get((int) $position->bot_id),
                        'label' => 'Position close synchronization',
                        'status' => $failed ? 'Failed' : 'Reconciling with exchange',
                        'health' => $failed ? 'failed' : 'processing',
                        'message' => $failed
                            ? $this->userSafeOperationMessage($position->close_sync_error, 'The close confirmation could not be synchronized yet.')
                            : null,
                        'occurred_at' => Carbon::parse($position->updated_at),
                    ]);
                });
        }

        return $operations
            ->filter(fn ($operation) => $operation->bot !== null)
            ->sortByDesc(fn ($operation) => $operation->occurred_at?->getTimestamp() ?? 0)
            ->take(40)
            ->values();
    }

    private function friendlyQueueRunLabel(?string $contextLabel, ?string $jobName): string
    {
        $contextLabel = trim((string) $contextLabel);

        if ($contextLabel !== '') {
            return $contextLabel;
        }

        return match ((string) $jobName) {
            'ReconcilePendingScaleIn' => 'Scale-In reconciliation',
            'ReconcileScaleInProtection' => 'Scale-In protection recovery',
            'ExecuteBotScheduledAction' => 'Scheduled action',
            'ProcessBotWebhookEvent' => 'Webhook processing',
            'SyncClosedBotPosition' => 'Position close synchronization',
            'EvaluateChildBotSlTp' => 'Copy bot SL/TP evaluation',
            'ExecuteChildBotAction' => 'Copy trading execution',
            'PropagateParentAction' => 'Copy trading dispatch',
            default => 'Background bot operation',
        };
    }

    private function userSafeOperationMessage(?string $message, string $fallback): string
    {
        $sanitized = $this->sanitizeErrorSummary($message);

        if (! $sanitized) {
            return $fallback;
        }

        $sanitized = preg_replace('/\b(?:client|exchange|order)[-_ ]?id\b\s*[:=]\s*[^\s,;]+/i', 'order reference=[hidden]', $sanitized);

        return Str::limit($sanitized ?: $fallback, 180, '…');
    }

    private function queueJobOperationKey(object $job): ?string
    {
        $payload = method_exists($job, 'payload') ? (array) $job->payload() : [];
        $uuid = trim((string) ($payload['uuid'] ?? ''));

        if ($uuid !== '') {
            return $uuid;
        }

        $jobId = method_exists($job, 'getJobId') ? trim((string) $job->getJobId()) : '';

        return $jobId !== '' ? $jobId : null;
    }

    public function sanitizeErrorSummary(?string $message): ?string
    {
        if ($message === null || trim($message) === '') {
            return null;
        }

        $summary = preg_split('/\R/', $message, 2)[0] ?? $message;

        return $this->redactSensitiveText($summary, 300);
    }

    private function syncScheduleDefinitions(Collection $definitions): void
    {
        if ($definitions->isEmpty()) {
            return;
        }

        $signature = hash('sha256', $definitions
            ->sortBy('task_key')
            ->map(fn (array $definition) => [
                $definition['task_key'],
                $definition['name'],
                $definition['expression'],
                $definition['timezone'],
            ])
            ->values()
            ->toJson());

        $cacheKey = 'system-operations:schedule-definitions:v1';

        if (Cache::get($cacheKey) === $signature) {
            return;
        }

        $now = now();

        foreach ($definitions as $definition) {
            $existing = DB::table('system_scheduled_tasks')
                ->where('task_key', $definition['task_key'])
                ->exists();

            if ($existing) {
                DB::table('system_scheduled_tasks')
                    ->where('task_key', $definition['task_key'])
                    ->update([
                        'name' => $definition['name'],
                        'command' => $definition['command'],
                        'expression' => $definition['expression'],
                        'timezone' => $definition['timezone'],
                        'updated_at' => $now,
                    ]);

                continue;
            }

            DB::table('system_scheduled_tasks')->insert([
                'task_key' => $definition['task_key'],
                'name' => $definition['name'],
                'command' => $definition['command'],
                'expression' => $definition['expression'],
                'timezone' => $definition['timezone'],
                'last_status' => null,
                'last_started_at' => null,
                'last_finished_at' => null,
                'last_failed_at' => null,
                'last_skipped_at' => null,
                'last_duration_ms' => null,
                'last_error_summary' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Cache::put($cacheKey, $signature, now()->addDay());
    }

    private function ensureScheduleDefinition(array $definition): void
    {
        $exists = DB::table('system_scheduled_tasks')
            ->where('task_key', $definition['task_key'])
            ->exists();

        if ($exists) {
            return;
        }

        $now = now();

        DB::table('system_scheduled_tasks')->insert([
            'task_key' => $definition['task_key'],
            'name' => $definition['name'],
            'command' => $definition['command'],
            'expression' => $definition['expression'],
            'timezone' => $definition['timezone'],
            'last_status' => null,
            'last_started_at' => null,
            'last_finished_at' => null,
            'last_failed_at' => null,
            'last_skipped_at' => null,
            'last_duration_ms' => null,
            'last_error_summary' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function completeScheduledTask(string $taskKey, string $status, ?string $message = null): void
    {
        $this->safely(function () use ($taskKey, $status, $message) {
            if (! $this->scheduledTasksTableReady()) {
                return;
            }

            $task = DB::table('system_scheduled_tasks')
                ->where('task_key', $taskKey)
                ->first();

            if (! $task) {
                return;
            }

            $finishedAt = now();
            $startedAt = $task->last_started_at ? Carbon::parse($task->last_started_at) : null;
            $durationMs = $startedAt
                ? max(0, (int) $startedAt->diffInMilliseconds($finishedAt, true))
                : null;

            $updates = [
                'last_status' => $status,
                'last_finished_at' => $finishedAt,
                'last_duration_ms' => $durationMs,
                'updated_at' => $finishedAt,
            ];

            if ($status === 'failed') {
                $updates['last_failed_at'] = $finishedAt;
                $updates['last_error_summary'] = $this->sanitizeErrorSummary($message);
            } else {
                $updates['last_error_summary'] = null;
            }

            DB::table('system_scheduled_tasks')
                ->where('task_key', $taskKey)
                ->update($updates);

            if (Schema::hasTable('system_operation_runs')) {
                $run = DB::table('system_operation_runs')
                    ->where('kind', 'scheduler')
                    ->where('operation_key', $taskKey)
                    ->where('status', 'running')
                    ->latest('id')
                    ->first();

                if ($run) {
                    DB::table('system_operation_runs')
                        ->where('id', $run->id)
                        ->update([
                            'status' => $status,
                            'finished_at' => $finishedAt,
                            'duration_ms' => $durationMs,
                            'error_summary' => $status === 'failed'
                                ? $this->sanitizeErrorSummary($message)
                                : null,
                            'updated_at' => $finishedAt,
                        ]);
                } else {
                    $this->recordSchedulerRun(
                        [
                            'task_key' => $taskKey,
                            'name' => $task->name,
                        ],
                        $status,
                        $status === 'failed' ? $message : null,
                        null,
                        $finishedAt
                    );
                }
            }
        });
    }

    private function recordSchedulerRun(
        array $definition,
        string $status,
        ?string $message,
        ?Carbon $startedAt,
        ?Carbon $finishedAt
    ): void {
        if (! $this->operationRunsTableReady()) {
            return;
        }

        $durationMs = $startedAt && $finishedAt
            ? max(0, (int) $startedAt->diffInMilliseconds($finishedAt, true))
            : null;
        $now = $finishedAt ?: $startedAt ?: now();

        DB::table('system_operation_runs')->insert([
            'kind' => 'scheduler',
            'operation_key' => $definition['task_key'],
            'name' => Str::limit((string) $definition['name'], 255, ''),
            'connection' => null,
            'queue' => null,
            'status' => $status,
            'attempt' => 0,
            'started_at' => $startedAt,
            'finished_at' => $finishedAt,
            'duration_ms' => $durationMs,
            'error_summary' => $this->sanitizeErrorSummary($message),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function finishQueueRun(
        string $connectionName,
        object $job,
        string $status,
        ?string $message = null
    ): void {
        $this->safely(function () use ($connectionName, $job, $status, $message) {
            if (! $this->operationRunsTableReady()) {
                return;
            }

            $identity = $this->queueJobIdentity($connectionName, $job);
            $finishedAt = now();

            $run = DB::table('system_operation_runs')
                ->where('kind', 'queue')
                ->where('operation_key', $identity['operation_key'])
                ->whereIn('status', ['running', 'retrying'])
                ->latest('id')
                ->first();

            if ($run) {
                $startedAt = $run->started_at ? Carbon::parse($run->started_at) : null;

                DB::table('system_operation_runs')
                    ->where('id', $run->id)
                    ->update([
                        'status' => $status,
                        'finished_at' => $finishedAt,
                        'duration_ms' => $startedAt
                            ? max(0, (int) $startedAt->diffInMilliseconds($finishedAt, true))
                            : null,
                        'error_summary' => $this->sanitizeErrorSummary($message),
                        'updated_at' => $finishedAt,
                    ]);

                return;
            }

            DB::table('system_operation_runs')->insert([
                'kind' => 'queue',
                'operation_key' => $identity['operation_key'],
                'name' => $identity['name'],
                'connection' => $identity['connection'],
                'queue' => $identity['queue'],
                'status' => $status,
                'attempt' => $identity['attempt'],
                'started_at' => null,
                'finished_at' => $finishedAt,
                'duration_ms' => null,
                'error_summary' => $this->sanitizeErrorSummary($message),
                'created_at' => $finishedAt,
                'updated_at' => $finishedAt,
            ]);
        });
    }

    private function queueJobIdentity(string $connectionName, object $job): array
    {
        $payload = method_exists($job, 'payload') ? (array) $job->payload() : [];
        $uuid = $payload['uuid'] ?? null;
        $jobId = method_exists($job, 'getJobId') ? $job->getJobId() : null;
        $queue = method_exists($job, 'getQueue') ? $job->getQueue() : null;
        $name = method_exists($job, 'resolveName')
            ? $job->resolveName()
            : ($payload['displayName'] ?? $payload['job'] ?? get_class($job));

        $operationKey = (string) ($this->queueJobOperationKey($job) ?: hash(
            'sha256',
            $connectionName . '|' . $queue . '|' . $name . '|' . microtime(true)
        ));

        return [
            'operation_key' => $operationKey,
            'name' => Str::limit(class_basename((string) $name), 255, ''),
            'connection' => Str::limit($connectionName, 100, ''),
            'queue' => Str::limit((string) ($queue ?: 'default'), 100, ''),
            'attempt' => method_exists($job, 'attempts') ? max(0, (int) $job->attempts()) : 0,
        ];
    }

    private function scheduleDefinition(object $task): array
    {
        $expression = method_exists($task, 'getExpression')
            ? $task->getExpression()
            : (property_exists($task, 'expression') ? (string) $task->expression : '* * * * *');

        $summary = method_exists($task, 'getSummaryForDisplay')
            ? $task->getSummaryForDisplay()
            : get_class($task);

        $command = property_exists($task, 'command') && is_string($task->command)
            ? $this->normalizeScheduledCommand($task->command)
            : null;

        $name = $command ?: Str::of((string) $summary)->replace(["\r", "\n"], ' ')->squish()->toString();
        $timezone = property_exists($task, 'timezone') && $task->timezone
            ? (string) $task->timezone
            : (string) config('app.timezone');

        return [
            'task_key' => hash('sha256', $name . '|' . $expression . '|' . $timezone),
            'name' => Str::limit($name, 255, ''),
            'command' => $command ? Str::limit($command, 1000, '') : null,
            'expression' => Str::limit((string) $expression, 100, ''),
            'timezone' => Str::limit($timezone, 100, ''),
        ];
    }

    private function normalizeScheduledCommand(string $command): string
    {
        $normalized = preg_replace('/\s+>.*$/', '', $command) ?: $command;

        if (preg_match('/\bartisan(?:["\'])?\s+(.+)$/', $normalized, $matches)) {
            return $this->redactSensitiveText(
                trim($matches[1], " \t\n\r\0\x0B'\""),
                1000
            );
        }

        return $this->redactSensitiveText($normalized, 1000);
    }

    private function scheduledTaskSnapshot(): Collection
    {
        if (! $this->scheduledTasksTableReady()) {
            return collect();
        }

        return DB::table('system_scheduled_tasks')
            ->orderBy('name')
            ->get()
            ->map(function ($task) {
                $timezone = $task->timezone ?: config('app.timezone');
                $now = Carbon::now($timezone);
                $createdAt = Carbon::parse($task->created_at, $timezone);
                $lastObservedAt = collect([
                    $task->last_started_at,
                    $task->last_finished_at,
                    $task->last_failed_at,
                    $task->last_skipped_at,
                ])
                    ->filter()
                    ->map(fn ($value) => Carbon::parse($value, $timezone))
                    ->sortDesc()
                    ->first();

                $health = $task->last_status ?: 'never';
                $nextDueAt = null;
                $previousDueAt = null;

                try {
                    $cron = new CronExpression($task->expression);
                    $nextDueAt = Carbon::instance(
                        $cron->getNextRunDate($now, 0, false, $timezone)
                    );
                    $missedCutoff = $now->copy()->subSeconds(self::SCHEDULE_GRACE_SECONDS);
                    $previousDueAt = Carbon::instance(
                        $cron->getPreviousRunDate($missedCutoff, 0, true, $timezone)
                    );
                } catch (Throwable $e) {
                    $health = 'invalid';
                }

                if ($health === 'running') {
                    // Keep the active invocation visible; do not classify it as missed.
                } elseif ($previousDueAt
                    && $createdAt->lte($previousDueAt)
                    && (! $lastObservedAt || $lastObservedAt->lt($previousDueAt))) {
                    $health = 'missed';
                } elseif ($health === 'success') {
                    $health = 'healthy';
                }

                $task->health = $health;
                $task->next_due_at = $nextDueAt;
                $task->previous_due_at = $previousDueAt;

                return $task;
            });
    }

    private function queueSnapshot(): Collection
    {
        $queueNames = collect(self::KNOWN_DATABASE_QUEUES);
        $pendingByQueue = collect();
        $failedByQueue = collect();
        $lastRunsByQueue = collect();

        if (Schema::hasTable('jobs')) {
            $pendingByQueue = DB::table('jobs')
                ->selectRaw('queue, COUNT(*) AS total')
                ->selectRaw('SUM(CASE WHEN reserved_at IS NULL THEN 1 ELSE 0 END) AS waiting')
                ->selectRaw('SUM(CASE WHEN reserved_at IS NOT NULL THEN 1 ELSE 0 END) AS processing')
                ->selectRaw('MIN(CASE WHEN reserved_at IS NULL THEN created_at ELSE NULL END) AS oldest_waiting_at')
                ->groupBy('queue')
                ->get()
                ->keyBy('queue');

            $queueNames = $queueNames->merge($pendingByQueue->keys());
        }

        if (Schema::hasTable('failed_jobs')) {
            $failedByQueue = DB::table('failed_jobs')
                ->selectRaw('queue, COUNT(*) AS total_failed')
                ->selectRaw('SUM(CASE WHEN failed_at >= ? THEN 1 ELSE 0 END) AS failed_24h', [now()->subDay()])
                ->groupBy('queue')
                ->get()
                ->keyBy('queue');

            $queueNames = $queueNames->merge($failedByQueue->keys());
        }

        if (Schema::hasTable('system_operation_runs')) {
            $lastRunsByQueue = DB::table('system_operation_runs')
                ->where('kind', 'queue')
                ->whereNotNull('queue')
                ->orderByDesc('id')
                ->get()
                ->unique('queue')
                ->keyBy('queue');

            $queueNames = $queueNames->merge($lastRunsByQueue->keys());
        }

        return $queueNames
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->map(function (string $queue) use ($pendingByQueue, $failedByQueue, $lastRunsByQueue) {
                $pending = $pendingByQueue->get($queue);
                $failed = $failedByQueue->get($queue);
                $lastRun = $lastRunsByQueue->get($queue);

                $waiting = (int) ($pending->waiting ?? 0);
                $processing = (int) ($pending->processing ?? 0);
                $oldestWaitingAt = isset($pending->oldest_waiting_at) && $pending->oldest_waiting_at
                    ? Carbon::createFromTimestamp((int) $pending->oldest_waiting_at, date_default_timezone_get())
                    : null;
                $oldestWaitingSeconds = $oldestWaitingAt
                    ? max(0, (int) $oldestWaitingAt->diffInSeconds(now(), true))
                    : 0;

                $health = 'idle';

                if ($waiting > 0 && $oldestWaitingSeconds > 120) {
                    $health = 'delayed';
                } elseif ($processing > 0) {
                    $health = 'processing';
                } elseif ($waiting > 0) {
                    $health = 'waiting';
                }

                return (object) [
                    'queue' => $queue,
                    'waiting' => $waiting,
                    'processing' => $processing,
                    'failed_total' => (int) ($failed->total_failed ?? 0),
                    'failed_24h' => (int) ($failed->failed_24h ?? 0),
                    'oldest_waiting_at' => $oldestWaitingAt,
                    'oldest_waiting_seconds' => $oldestWaitingSeconds,
                    'health' => $health,
                    'last_job_status' => $lastRun->status ?? null,
                    'last_job_finished_at' => isset($lastRun->finished_at) && $lastRun->finished_at
                        ? Carbon::parse($lastRun->finished_at)
                        : null,
                ];
            });
    }

    private function recentOperationRuns(string $kind, int $limit): Collection
    {
        if (! $this->operationRunsTableReady()) {
            return collect();
        }

        return DB::table('system_operation_runs')
            ->where('kind', $kind)
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(function ($run) {
                $run->started_at = $run->started_at ? Carbon::parse($run->started_at) : null;
                $run->finished_at = $run->finished_at ? Carbon::parse($run->finished_at) : null;

                return $run;
            });
    }

    private function recentFailedJobs(): Collection
    {
        if (! Schema::hasTable('failed_jobs')) {
            return collect();
        }

        return DB::table('failed_jobs')
            ->latest('failed_at')
            ->limit(20)
            ->get(['id', 'uuid', 'connection', 'queue', 'payload', 'exception', 'failed_at'])
            ->map(function ($failedJob) {
                $payload = json_decode($failedJob->payload, true);
                $payload = is_array($payload) ? $payload : [];
                $failedJob->name = class_basename(
                    (string) ($payload['displayName'] ?? $payload['job'] ?? 'Queued job')
                );
                $failedJob->error_summary = $this->sanitizeErrorSummary($failedJob->exception);
                $failedJob->failed_at = $failedJob->failed_at
                    ? Carbon::parse($failedJob->failed_at)
                    : null;
                unset($failedJob->payload, $failedJob->exception);

                return $failedJob;
            });
    }

    private function redactSensitiveText(string $text, int $limit): string
    {
        $text = preg_replace('/Bearer\s+[A-Za-z0-9._~+\/=-]+/i', 'Bearer [redacted]', $text);
        $text = preg_replace(
            '/\b(authorization|api[-_ ]?key|secret|token|password)\b\s*[:=]\s*([^\s,;]+)/i',
            '$1=[redacted]',
            $text
        );

        return Str::limit(Str::squish((string) $text), $limit, '');
    }

    private function scheduledTasksTableReady(): bool
    {
        return $this->scheduledTasksTableReady ??= Schema::hasTable('system_scheduled_tasks');
    }

    private function operationRunsTableReady(): bool
    {
        return $this->operationRunsTableReady ??= Schema::hasTable('system_operation_runs');
    }

    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $exception) {
            Log::warning('System operations monitoring could not record an event.', [
                'error' => $this->sanitizeErrorSummary($exception->getMessage()),
            ]);
        }
    }
}
