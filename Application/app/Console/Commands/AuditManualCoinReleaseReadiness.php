<?php

namespace App\Console\Commands;

use App\Services\TradingBots\BotManualCoinPhase5ReleaseReadinessService;
use Illuminate\Console\Command;

/** Operator-only, read-only CLI; never registers a web endpoint, queue or scheduled job. */
final class AuditManualCoinReleaseReadiness extends Command
{
    protected $signature = 'bots:audit-manual-coin-release {--json : Emit one sanitized JSON document}';

    protected $description = 'Fail-closed release audit for the unfinished Manual Multi-Coin DEMO and LIVE execution lifecycle.';

    public function handle(BotManualCoinPhase5ReleaseReadinessService $audit): int
    {
        $report = $audit->inspect();
        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        } else {
            $this->error('Manual Multi-Coin trading release: BLOCKED');
            $this->line('Database inspection: ' . $report['database_status']);
            foreach ($report['blocker_codes'] as $code) {
                $this->warn('BLOCKER: ' . $code);
            }
            if ($report['aggregate_counts'] !== []) {
                $this->table(['Read-only metric', 'Count'], array_map(
                    static fn (string $key, int $value): array => [$key, $value],
                    array_keys($report['aggregate_counts']),
                    array_values($report['aggregate_counts'])
                ));
            }
        }
        // An intentionally non-zero exit is a deployment *block*, not a test failure.
        return self::FAILURE;
    }
}
