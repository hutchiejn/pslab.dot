<?php

namespace App\Console\Commands;

use App\Services\TradingBots\SlTpExecutionIsolation;
use App\Services\TradingBots\SlTpIsolatedCloseRecoveryAssessment;
use DomainException;
use Illuminate\Console\Command;
use Throwable;

class ManageSlTpIsolationRun extends Command
{
    protected $signature = 'sl-tp:isolation-run
        {action : preflight, start, status, stop, queue-check, or recovery-check}
        {--run= : Existing isolated run identifier}
        {--execution= : Existing durable execution ID for read-only recovery-check}';

    protected $description = 'Manage the fixed-scope TESTNET SL/TP isolation run lifecycle';

    public function handle(SlTpExecutionIsolation $isolation): int
    {
        $action = strtolower(trim((string) $this->argument('action')));
        $runId = $this->option('run');

        if (!in_array($action, ['preflight', 'start', 'status', 'stop', 'queue-check', 'recovery-check'], true)) {
            $this->error('Unknown action. Use preflight, start, status, stop, queue-check, or recovery-check.');

            return self::FAILURE;
        }

        if (in_array($action, ['preflight', 'start'], true) && $runId !== null) {
            $this->error("The {$action} action does not accept --run.");

            return self::FAILURE;
        }

        if (!in_array($action, ['preflight', 'start'], true) && (!is_string($runId) || $runId === '')) {
            $this->error("The {$action} action requires --run.");

            return self::FAILURE;
        }

        $executionId = $this->option('execution');
        if ($action === 'recovery-check') {
            if (!is_string($executionId) || !ctype_digit($executionId)
                || (int) $executionId <= 0 || (string) (int) $executionId !== $executionId) {
                $this->error('The recovery-check action requires a positive integer --execution.');

                return self::FAILURE;
            }
        } elseif ($executionId !== null) {
            $this->error('Only recovery-check accepts --execution.');

            return self::FAILURE;
        }

        try {
            return match ($action) {
                'preflight' => $this->preflight($isolation),
                'start' => $this->start($isolation),
                'status' => $this->status($isolation, $runId),
                'stop' => $this->stop($isolation, $runId),
                'queue-check' => $this->queueCheck($isolation, $runId),
                'recovery-check' => $this->recoveryCheck($runId, (int) $executionId),
            };
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (Throwable) {
            $this->error('The isolated SL/TP run operation failed closed.');

            return self::FAILURE;
        }
    }

    private function preflight(SlTpExecutionIsolation $isolation): int
    {
        $result = $isolation->preflight();

        $this->table(['Check', 'Result'], [
            ['Bot', (string) $result['bot_id']],
            ['Targets', implode(', ', array_keys($result['approved_targets']))],
            ['Cache', $result['cache_store'] . ':' . $result['cache_table']],
            ['Cache locks', $result['cache_lock_table']],
            ['Queue', $result['queue_connection'] . ':' . $result['queue_table']],
        ]);
        $this->info('Isolated SL/TP run preflight passed without creating a run.');

        return self::SUCCESS;
    }

    private function start(SlTpExecutionIsolation $isolation): int
    {
        $record = $isolation->startRun();

        $this->table(['Run', 'Queue', 'State', 'Evaluation expires', 'Run expires'], [[
            $record['run_id'],
            $record['queue'],
            $record['state'],
            $this->formatTimestamp($record['evaluation_expires_at']),
            $this->formatTimestamp($record['expires_at']),
        ]]);
        $this->info('Isolated SL/TP run created. No jobs were dispatched and no exchange was contacted.');

        return self::SUCCESS;
    }

    private function status(
        SlTpExecutionIsolation $isolation,
        string $runId
    ): int {
        $record = $isolation->runStatus($runId);

        $this->table(['Run', 'Queue', 'State', 'Submitted closes', 'Run expires'], [[
            $record['run_id'],
            $record['queue'],
            $record['state'],
            (string) count($record['submitted_closes']),
            $this->formatTimestamp($record['expires_at']),
        ]]);

        return self::SUCCESS;
    }

    private function stop(
        SlTpExecutionIsolation $isolation,
        string $runId
    ): int {
        $record = $isolation->stopRun($runId);

        $this->info($record['state'] === SlTpExecutionIsolation::STATE_DRAINING
            ? 'Run is draining. New evaluations and closes are blocked; recorded close recovery may continue.'
            : 'Run was revoked. No further execution is authorized.');

        return self::SUCCESS;
    }

    private function queueCheck(
        SlTpExecutionIsolation $isolation,
        string $runId
    ): int {
        $inspection = $isolation->inspectQueue($runId);
        $rows = array_map(fn (array $job): array => [
            $job['id'],
            $job['job_class'],
            $job['attempts'],
            $job['reservation_state'],
            $this->formatTimestamp($job['available_at']),
            $job['reserved_at'] === null ? '-' : $this->formatTimestamp($job['reserved_at']),
        ], $inspection['jobs']);

        $this->table(
            ['ID', 'Job class', 'Attempts', 'Reservation', 'Available at', 'Reserved at'],
            $rows
        );
        $this->warn(
            'Inspection was read-only. It cannot prevent another process from inserting or reserving a job concurrently.'
        );

        return self::SUCCESS;
    }

    /** Diagnostic only: does not issue authorization, query exchanges or update positions. */
    private function recoveryCheck(string $runId, int $executionId): int
    {
        $report = app(SlTpIsolatedCloseRecoveryAssessment::class)->inspect($runId, $executionId);
        $this->table(['Evidence', 'Value'], array_map(
            fn (string $key, mixed $value): array => [
                $key,
                is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value,
            ],
            array_keys($report),
            array_values($report)
        ));
        $this->warn('Read-only evidence only. No order, recovery, reconciliation, or cleanup is authorized.');

        return self::SUCCESS;
    }

    private function formatTimestamp(int $timestamp): string
    {
        return date(DATE_ATOM, $timestamp);
    }
}
