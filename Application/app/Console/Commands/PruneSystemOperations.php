<?php

namespace App\Console\Commands;

use App\Services\System\SystemOperationsMonitorService;
use Illuminate\Console\Command;

class PruneSystemOperations extends Command
{
    protected $signature = 'system:prune-operations {--days=7 : Retain this many days of queue execution history}';

    protected $description = 'Prune old system operations monitoring history';

    public function handle(SystemOperationsMonitorService $monitor): int
    {
        $deleted = $monitor->prune((int) $this->option('days'));

        $this->info("Pruned {$deleted} old system operation run(s).");

        return self::SUCCESS;
    }
}
