<?php

namespace App\Services\TradingBots;

use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Models\BotScaleInExecution;
use App\Services\TradingBots\SlTpNoSubmissionRecoveryAudit;
use DomainException;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\DatabaseManager;

/**
 * Read-only, conservative inventory. This is NOT a trading or release authority.
 * It neither loads encrypted claim contents nor authorizes queue activation.
 */
final class SlTpIsolationDeploymentInventory
{
    public function __construct(
        private readonly SlTpExecutionIsolation $isolation,
        private readonly DatabaseManager $database,
        private readonly ConfigRepository $config
    ) {
    }

    public function inspect(): array
    {
        // This checks table presence and configured database drivers; it creates no run.
        $this->isolation->preflight();

        $queueConfig = $this->config->get('queue.connections.database');
        $cacheConfig = $this->config->get('cache.stores.database');
        if (!is_array($queueConfig) || !is_array($cacheConfig)) {
            throw new DomainException('The isolated queue or cache configuration is unavailable.');
        }

        $queue = $this->database->connection($queueConfig['connection'] ?? null);
        $cache = $this->database->connection($cacheConfig['connection'] ?? null);
        $app = $this->database->connection();
        $queueTable = (string) ($queueConfig['table'] ?? '');
        $cacheTable = (string) ($cacheConfig['table'] ?? '');

        foreach ([
            [$queue, $queueTable, ['queue', 'reserved_at']],
            [$cache, $cacheTable, ['key', 'expiration']],
            [$app, 'bot_order_executions', ['bot_id', 'bot_execution_target_id', 'status']],
            [$app, 'bot_scale_in_executions', ['bot_id', 'bot_execution_target_id', 'status']],
            [$app, 'bot_positions', ['bot_id', 'bot_execution_target_id', 'close_status']],
            [$app, SlTpNoSubmissionRecoveryAudit::TABLE, ['recovery_id', 'event_type', 'bot_id', 'target_id', 'position_id']],
        ] as [$connection, $table, $columns]) {
            if ($table === '' || !$connection->getSchemaBuilder()->hasTable($table)) {
                throw new DomainException('An isolated inventory table is unavailable: ' . $table);
            }
            foreach ($columns as $column) {
                if (!$connection->getSchemaBuilder()->hasColumn($table, $column)) {
                    throw new DomainException('An isolated inventory column is unavailable: ' . $table . '.' . $column);
                }
            }
        }

        $now = time();
        $queueRows = $queue->table($queueTable)
            ->where('queue', 'like', SlTpExecutionIsolation::QUEUE_PREFIX . '%');
        $jobCount = (clone $queueRows)->count();
        $reservedCount = (clone $queueRows)->whereNotNull('reserved_at')->count();

        // Leading wildcard deliberately locates stale entries left with an older
        // cache prefix, rather than silently reporting a clean inventory.
        $countCache = fn (string $prefix): int => $cache->table($cacheTable)
            ->where('key', 'like', '%' . $prefix . '%')->count();
        $countUnexpired = fn (string $prefix): int => $cache->table($cacheTable)
            ->where('key', 'like', '%' . $prefix . '%')
            ->where('expiration', '>', $now)->count();

        $claimCount = $countCache('sltp-isolation-position-claim:');
        $runCount = $countCache('sltp-isolation-run:');
        $unexpiredRuns = $countUnexpired('sltp-isolation-run:');
        $auditCount = $countCache('sltp-isolation-no-submission-recovery:');
        $auditEvents = $app->table(SlTpNoSubmissionRecoveryAudit::TABLE)
            ->where('bot_id', SlTpExecutionIsolation::BOT_ID)
            ->whereIn('target_id', array_keys($this->isolation->approvedTargets()))
            ->count();
        // A pre-release authorization without a matching completion event is
        // an operational ambiguity. Treat it as a deployment blocker.
        $unreconciledAudits = $app->table(SlTpNoSubmissionRecoveryAudit::TABLE . ' as approved')
            ->where('approved.event_type', SlTpNoSubmissionRecoveryAudit::RELEASE_AUTHORIZED)
            ->where('approved.bot_id', SlTpExecutionIsolation::BOT_ID)
            ->whereIn('approved.target_id', array_keys($this->isolation->approvedTargets()))
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from(SlTpNoSubmissionRecoveryAudit::TABLE . ' as completed')
                    ->whereColumn('completed.recovery_id', 'approved.recovery_id')
                    ->where('completed.event_type', SlTpNoSubmissionRecoveryAudit::CLAIM_RELEASED);
            })->count();

        $targets = array_keys($this->isolation->approvedTargets());
        $orderCount = $app->table('bot_order_executions')
            ->where('bot_id', SlTpExecutionIsolation::BOT_ID)
            ->whereIn('bot_execution_target_id', $targets)
            ->whereIn('status', [
                BotOrderExecution::STATUS_PREPARED,
                BotOrderExecution::STATUS_SUBMITTED,
                BotOrderExecution::STATUS_EXCHANGE_FULFILLED,
                BotOrderExecution::STATUS_UNKNOWN,
            ])->count();
        $scaleInCount = $app->table('bot_scale_in_executions')
            ->where('bot_id', SlTpExecutionIsolation::BOT_ID)
            ->whereIn('bot_execution_target_id', $targets)
            ->whereIn('status', [
                BotScaleInExecution::STATUS_PREPARED,
                BotScaleInExecution::STATUS_SUBMITTED,
                BotScaleInExecution::STATUS_UNKNOWN,
            ])->count();
        $pendingPositionCount = $app->table('bot_positions')
            ->where('bot_id', SlTpExecutionIsolation::BOT_ID)
            ->whereIn('bot_execution_target_id', $targets)
            ->whereIn('close_status', [
                BotPosition::CLOSE_STATUS_PENDING_SYNC,
                BotPosition::CLOSE_STATUS_SYNC_FAILED,
            ])->count();

        $counts = [
            'isolated_queue_rows' => $jobCount,
            'isolated_reserved_rows' => $reservedCount,
            'position_claim_cache_rows' => $claimCount,
            'run_cache_rows' => $runCount,
            'unexpired_run_cache_rows' => $unexpiredRuns,
            'recovery_audit_cache_rows' => $auditCount,
            'durable_recovery_audit_events' => $auditEvents,
            'unreconciled_recovery_authorizations' => $unreconciledAudits,
            'unresolved_close_executions' => $orderCount,
            'unresolved_scale_in_executions' => $scaleInCount,
            'pending_or_failed_close_positions' => $pendingPositionCount,
        ];

        $blockers = [];
        foreach ([
            'isolated_queue_rows',
            'position_claim_cache_rows',
            'unexpired_run_cache_rows',
            'unresolved_close_executions',
            'unresolved_scale_in_executions',
            'pending_or_failed_close_positions',
            'unreconciled_recovery_authorizations',
        ] as $field) {
            if ($counts[$field] > 0) {
                $blockers[] = $field;
            }
        }

        return [
            'bot_id' => SlTpExecutionIsolation::BOT_ID,
            'target_ids' => $targets,
            'counts' => $counts,
            'inventory_clear' => $blockers === [],
            'blockers' => $blockers,
            'recovery_audit_storage' => 'append_only_application_database_table',
            'worker_processes_checked' => false,
            'exchange_state_checked' => false,
            'deployment_authorized' => false,
        ];
    }
}
