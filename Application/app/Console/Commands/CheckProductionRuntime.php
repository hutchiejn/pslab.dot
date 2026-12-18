<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

final class CheckProductionRuntime extends Command
{
    // PSLAB_PHASE2_PRODUCTION_RUNTIME_CHECK_V1
    protected $signature = 'system:production-check
                            {--skip-cache-probe : Validate configuration without acquiring a real distributed cache lock}';

    protected $description = 'Fail closed when PineScriptLab production runtime settings are unsafe';

    public function handle(): int
    {
        $checks = [];
        $failures = [];

        $this->check(
            $checks,
            $failures,
            'APP_ENV',
            app()->environment('production'),
            (string) app()->environment(),
            'production'
        );

        $this->check(
            $checks,
            $failures,
            'APP_DEBUG',
            config('app.debug') === false,
            config('app.debug') ? 'true' : 'false',
            'false'
        );

        $appUrl = (string) config('app.url');
        $this->check(
            $checks,
            $failures,
            'APP_URL scheme',
            str_starts_with(strtolower($appUrl), 'https://'),
            $appUrl,
            'https://...'
        );

        $appKey = trim((string) config('app.key'));
        $this->check(
            $checks,
            $failures,
            'APP_KEY',
            $appKey !== '',
            $appKey === '' ? 'empty' : 'configured',
            'configured secret'
        );

        $cacheDriver = (string) config('cache.default');
        $this->check(
            $checks,
            $failures,
            'CACHE_DRIVER',
            $cacheDriver === 'redis',
            $cacheDriver,
            'redis (shared distributed locks)'
        );

        $queueConnection = (string) config('queue.default');
        $this->check(
            $checks,
            $failures,
            'QUEUE_CONNECTION',
            $queueConnection === 'database',
            $queueConnection,
            'database'
        );

        // The active queue set contains jobs with a 300-second timeout.
        // retry_after must remain safely above both job and worker timeouts.
        $databaseRetryAfter = (int) config('queue.connections.database.retry_after', 0);
        $this->check(
            $checks,
            $failures,
            'database retry_after',
            $databaseRetryAfter >= 360,
            (string) $databaseRetryAfter,
            '>= 360 seconds (recommended 420)'
        );

        $sessionDriver = (string) config('session.driver');
        $this->check(
            $checks,
            $failures,
            'SESSION_DRIVER',
            in_array($sessionDriver, ['redis', 'database'], true),
            $sessionDriver,
            'redis or database'
        );

        $this->check(
            $checks,
            $failures,
            'SESSION_SECURE_COOKIE',
            config('session.secure') === true,
            config('session.secure') === true ? 'true' : 'false/null',
            'true'
        );

        $logLevel = strtolower((string) config('logging.channels.single.level', 'debug'));
        $this->check(
            $checks,
            $failures,
            'LOG_LEVEL',
            $logLevel !== 'debug',
            $logLevel,
            'info/warning/error or stricter'
        );

        foreach ([
            base_path('deploy/supervisor/pscriptlab-worker.conf.example'),
            base_path('deploy/supervisor/pscriptlab-scheduler.conf.example'),
        ] as $deploymentFile) {
            $this->check(
                $checks,
                $failures,
                'deployment definition',
                is_file($deploymentFile),
                is_file($deploymentFile) ? basename($deploymentFile) : 'missing: '.basename($deploymentFile),
                'present'
            );
        }

        if (!$this->option('skip-cache-probe') && $cacheDriver === 'redis') {
            $probeKey = 'production-check:atomic-lock:'.Str::uuid()->toString();
            $lock = null;

            try {
                $lock = Cache::lock($probeKey, 10);
                $acquired = $lock->get();

                $this->check(
                    $checks,
                    $failures,
                    'Redis distributed lock probe',
                    $acquired,
                    $acquired ? 'acquired/released' : 'not acquired',
                    'acquired/released'
                );
            } catch (Throwable $e) {
                $this->check(
                    $checks,
                    $failures,
                    'Redis distributed lock probe',
                    false,
                    $e->getMessage(),
                    'working Redis cache/lock connection'
                );
            } finally {
                try {
                    $lock?->release();
                } catch (Throwable) {
                    // The failed release is reported by the connectivity check above
                    // when acquisition itself cannot complete safely.
                }
            }
        }

        $this->table(['Check', 'Actual', 'Required', 'Result'], $checks);

        if ($failures !== []) {
            $this->newLine();
            $this->error('Production runtime check FAILED. Do not deploy/start trading workers yet.');
            foreach ($failures as $failure) {
                $this->line(' - '.$failure);
            }

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Production runtime check: PASS');

        return self::SUCCESS;
    }

    private function check(
        array &$checks,
        array &$failures,
        string $name,
        bool $passed,
        string $actual,
        string $required
    ): void {
        $checks[] = [$name, $actual, $required, $passed ? 'PASS' : 'FAIL'];

        if (!$passed) {
            $failures[] = sprintf('%s: got "%s"; required %s.', $name, $actual, $required);
        }
    }
}