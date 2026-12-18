<?php

namespace App\Console\Commands;

use App\Services\TradingBots\SlTpIsolationDeploymentInventory;
use Illuminate\Console\Command;
use Throwable;

/** A read-only inventory; never authorizes or performs worker activation. */
final class InspectSlTpIsolationDeployment extends Command
{
    protected $signature = 'sl-tp:isolation-inventory {--json : Print summary counts as JSON}';

    protected $description = 'Read-only inventory of isolated TESTNET queue, claims and unresolved executions';

    public function handle(SlTpIsolationDeploymentInventory $inventory): int
    {
        try {
            $report = $inventory->inspect();
        } catch (Throwable $exception) {
            // Fail closed, with no underlying payloads or sensitive DB details.
            $this->error('Isolation inventory could not be verified. Keep workers stopped.');
            return self::FAILURE;
        }

        if ((bool) $this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->table(['Inventory check', 'Rows'], array_map(
                fn (string $field, int $value): array => [$field, (string) $value],
                array_keys($report['counts']),
                array_values($report['counts'])
            ));
            $this->line($report['inventory_clear']
                ? 'No immediate database inventory blockers found.'
                : 'Inventory blockers: ' . implode(', ', $report['blockers']));
            $this->warn('Read-only snapshot; concurrent writes are possible. No workers or exchanges were queried.');
            $this->warn('A clean inventory is NOT deployment authorization. Durable recovery events are database-persisted, not tamper-proof against database administrators.');
        }

        return $report['inventory_clear'] ? self::SUCCESS : self::FAILURE;
    }
}
