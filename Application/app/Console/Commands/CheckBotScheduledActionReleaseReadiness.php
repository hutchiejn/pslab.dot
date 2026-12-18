<?php

namespace App\Console\Commands;

use App\Models\BotScheduledAction;
use App\Services\TradingBots\BotScheduledActionExchangeCompatibilityService;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class CheckBotScheduledActionReleaseReadiness extends Command
{
    public const PHASE_MARKER = 'SCHEDULED_ACTION_PHASE6_V2';

    private const REQUIRED_COLUMNS = [
        'id',
        'bot_id',
        'bot_position_id',
        'action',
        'position_type',
        'trigger_type',
        'reference_price',
        'percentage',
        'target_price',
        'price_condition',
        'scheduled_at',
        'user_timezone',
        'sl_tp_config',
        'status',
        'attempt_count',
        'triggered_at',
        'queued_at',
        'last_attempt_at',
        'executed_at',
        'cancelled_at',
        'failure_message',
        'execution_result',
        'created_at',
        'updated_at',
    ];

    protected $signature = 'bots:scheduled-actions-release-check
        {--stale-minutes=10 : Runtime age threshold used by release health checks}
        {--due-grace-minutes=2 : Grace period for overdue untriggered datetime actions}';

    protected $description = 'Run the Scheduled Actions Phase 6 release-readiness gate';

    public function handle(BotScheduledActionExchangeCompatibilityService $compatibility): int
    {
        $staleMinutes = max(1, (int) $this->option('stale-minutes'));
        $dueGraceMinutes = max(1, (int) $this->option('due-grace-minutes'));
        $checks = [];

        $checks[] = $this->check(
            'schema_table',
            Schema::hasTable('bot_scheduled_actions'),
            'bot_scheduled_actions table exists.'
        );

        $missingColumns = $this->missingColumns();
        $checks[] = $this->check(
            'schema_columns',
            $missingColumns === [],
            $missingColumns === []
                ? 'All required Scheduled Actions columns are present.'
                : 'Missing columns: ' . implode(', ', $missingColumns)
        );

        $checks[] = $this->check(
            'position_sl_tp_schema',
            Schema::hasTable('bot_positions') && Schema::hasColumn('bot_positions', 'sl_tp_config'),
            'bot_positions.sl_tp_config exists for durable position-specific protection.'
        );

        $checks[] = $this->check(
            'application_timezone_utc',
            strtoupper((string) config('app.timezone')) === 'UTC',
            'Application timezone must remain UTC; browser/user IANA timezone is stored separately.'
        );

        $checks[] = $this->check(
            'all_registered_exchanges',
            $compatibility->allExchangesSupported(),
            'All 10 registered Spot/Futures drivers satisfy the shared Scheduled Actions contract.'
        );

        $checks[] = $this->check(
            'execution_copy_architecture',
            $compatibility->architectureReady(),
            'Scheduled execution and copier propagation remain on the shared order-execution architecture.'
        );

        $checks[] = $this->check(
            'scheduler_wiring',
            $this->schedulerSourceReady(),
            'Kernel schedules bots:queue-scheduled-actions every minute with overlap and single-server protection.'
        );

        $checks[] = $this->check(
            'scheduler_only_execution',
            $this->directSchedulerSourceReady(),
            'Scheduled Actions execute synchronously from Laravel Scheduler without a dedicated Scheduled Action queue worker.'
        );

        $checks[] = $this->check(
            'atomic_execution_claim',
            $this->executionClaimSourceReady(),
            'Execution uses a row lock and pending/triggered guard before switching to executing.'
        );

        $checks[] = $this->check(
            'browser_timezone_contract',
            $this->browserTimezoneSourceReady(),
            'datetime-local is paired with a validated browser IANA timezone before UTC storage.'
        );

        if (Schema::hasTable('bot_scheduled_actions')) {
            $checks[] = $this->check(
                'no_stale_executing',
                $this->staleExecutingCount($staleMinutes) === 0,
                'No executing action is older than the stale threshold.'
            );

            $checks[] = $this->check(
                'no_stale_triggered_pending',
                $this->staleTriggeredPendingCount($staleMinutes) === 0,
                'No triggered pending action is stranded beyond the stale threshold.'
            );

            $checks[] = $this->check(
                'no_overdue_untriggered_datetime',
                $this->overdueUntriggeredDatetimeCount($dueGraceMinutes) === 0,
                'No datetime action is past due beyond the scheduler grace period without being triggered.'
            );

            $checks[] = $this->check(
                'pending_datetime_timezones_valid',
                $this->invalidPendingTimezoneCount() === 0,
                'Every pending datetime action carries a valid stored IANA timezone.'
            );
        }

        $dbTimezone = $this->databaseTimezoneObservation();
        if ($dbTimezone !== null) {
            $checks[] = [
                'key' => 'database_session_timezone',
                'status' => $dbTimezone['status'],
                'detail' => $dbTimezone['detail'],
                'blocking' => false,
            ];
        }

        $this->table(
            ['Check', 'Status', 'Detail'],
            array_map(fn (array $check) => [
                $check['key'],
                $check['status'],
                $check['detail'],
            ], $checks)
        );

        $blockingFailures = array_filter(
            $checks,
            fn (array $check) => ($check['blocking'] ?? true) && $check['status'] !== 'PASS'
        );

        if ($blockingFailures !== []) {
            $this->error('Scheduled Actions Phase 6 release gate: BLOCKED');

            return self::FAILURE;
        }

        $this->info('Scheduled Actions Phase 6 release gate: PASS');

        return self::SUCCESS;
    }

    private function missingColumns(): array
    {
        if (!Schema::hasTable('bot_scheduled_actions')) {
            return self::REQUIRED_COLUMNS;
        }

        return array_values(array_filter(
            self::REQUIRED_COLUMNS,
            fn (string $column) => !Schema::hasColumn('bot_scheduled_actions', $column)
        ));
    }

    private function schedulerSourceReady(): bool
    {
        $path = app_path('Console/Kernel.php');
        $source = is_file($path) ? (string) file_get_contents($path) : '';

        return preg_match(
            "/command\('bots:queue-scheduled-actions'\)\s*->everyMinute\(\)\s*->withoutOverlapping\(120\)\s*->onOneServer\(\)/s",
            $source
        ) === 1;
    }

    private function directSchedulerSourceReady(): bool
    {
        $path = app_path('Console/Commands/QueueBotScheduledActions.php');
        $source = is_file($path) ? (string) file_get_contents($path) : '';

        return str_contains($source, 'executableActionIds()')
            && str_contains($source, 'BotScheduledActionExecutionService')
            && str_contains($source, 'executionService->execute($actionId)')
            && !str_contains($source, 'ExecuteBotScheduledAction::dispatch(');
    }

    private function executionClaimSourceReady(): bool
    {
        $path = app_path('Services/TradingBots/BotScheduledActionExecutionService.php');
        $source = is_file($path) ? (string) file_get_contents($path) : '';

        return str_contains($source, 'lockForUpdate()')
            && str_contains($source, 'STATUS_PENDING')
            && str_contains($source, '!$scheduledAction->triggered_at')
            && str_contains($source, 'STATUS_EXECUTING')
            && str_contains($source, 'attempt_count');
    }

    private function browserTimezoneSourceReady(): bool
    {
        $servicePath = app_path('Services/TradingBots/BotScheduledActionService.php');
        $controllerPath = app_path('Http/Controllers/User/BotController.php');
        $service = is_file($servicePath) ? (string) file_get_contents($servicePath) : '';
        $controller = is_file($controllerPath) ? (string) file_get_contents($controllerPath) : '';

        return str_contains($service, 'resolveScheduleTimezone(')
            && str_contains($service, 'DateTimeZone::listIdentifiers()')
            && str_contains($service, '->utc()')
            && str_contains($controller, "'scheduled_timezone' => ['nullable', 'timezone']");
    }

    private function staleExecutingCount(int $minutes): int
    {
        return BotScheduledAction::query()
            ->where('status', BotScheduledAction::STATUS_EXECUTING)
            ->where(function ($query) use ($minutes) {
                $query->whereNull('last_attempt_at')
                    ->orWhere('last_attempt_at', '<=', now()->subMinutes($minutes));
            })
            ->count();
    }

    private function staleTriggeredPendingCount(int $minutes): int
    {
        $cutoff = now()->subMinutes($minutes);

        return BotScheduledAction::query()
            ->pending()
            ->whereNotNull('triggered_at')
            ->where(function ($query) use ($cutoff) {
                $query->where(function ($neverAttempted) use ($cutoff) {
                    $neverAttempted->whereNull('last_attempt_at')
                        ->where('triggered_at', '<=', $cutoff);
                })->orWhere('last_attempt_at', '<=', $cutoff);
            })
            ->count();
    }

    private function overdueUntriggeredDatetimeCount(int $graceMinutes): int
    {
        return BotScheduledAction::query()
            ->pending()
            ->where('trigger_type', BotScheduledAction::TRIGGER_DATETIME)
            ->whereNull('triggered_at')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now()->subMinutes($graceMinutes))
            ->count();
    }

    private function invalidPendingTimezoneCount(): int
    {
        $valid = array_fill_keys(DateTimeZone::listIdentifiers(), true);
        $valid['UTC'] = true;

        return BotScheduledAction::query()
            ->pending()
            ->where('trigger_type', BotScheduledAction::TRIGGER_DATETIME)
            ->get(['user_timezone'])
            ->filter(function (BotScheduledAction $action) use ($valid) {
                $timezone = trim((string) $action->user_timezone);

                return $timezone === '' || !isset($valid[$timezone]);
            })
            ->count();
    }

    private function databaseTimezoneObservation(): ?array
    {
        $driver = DB::connection()->getDriverName();

        if (!in_array($driver, ['mysql', 'mariadb'], true)) {
            return null;
        }

        try {
            $row = DB::selectOne(
                'SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()) AS offset_seconds'
            );
            $offset = (int) ($row->offset_seconds ?? 0);

            return [
                'status' => $offset === 0 ? 'PASS' : 'WARN',
                'detail' => $offset === 0
                    ? 'Database session NOW() matches UTC_TIMESTAMP().'
                    : "Database session NOW() differs from UTC by {$offset} second(s). This is non-blocking because Scheduled Actions bind Laravel UTC timestamps, but release operations should keep the timezone strategy documented and consistent.",
            ];
        } catch (Throwable $e) {
            return [
                'status' => 'WARN',
                'detail' => 'Database timezone observation could not be completed: ' . $e->getMessage(),
            ];
        }
    }

    private function check(string $key, bool $ready, string $detail): array
    {
        return [
            'key' => $key,
            'status' => $ready ? 'PASS' : 'FAIL',
            'detail' => $detail,
            'blocking' => true,
        ];
    }
}
