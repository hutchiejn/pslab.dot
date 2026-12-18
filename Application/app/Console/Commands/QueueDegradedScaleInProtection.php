<?php

namespace App\Console\Commands;

use App\Jobs\ReconcileScaleInProtection;
use App\Jobs\ReconcilePendingScaleIn;
use App\Models\BotScaleInExecution;
use Illuminate\Console\Command;

class QueueDegradedScaleInProtection extends Command
{
    protected $signature = 'bots:queue-scale-in-protection {--limit=500 : Maximum executions of each recovery type to queue per run}';
    protected $description = 'Queue unresolved Scale-In order and degraded SL/TP protection reconciliation';

    public function handle(): int
    {
        $limit = max(1, min(5000, (int) $this->option('limit')));
        $pendingExecutionIds = BotScaleInExecution::query()
            ->whereIn('status', [
                BotScaleInExecution::STATUS_PREPARED,
                BotScaleInExecution::STATUS_SUBMITTED,
                BotScaleInExecution::STATUS_UNKNOWN,
            ])
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');
        $protectionExecutionIds = BotScaleInExecution::query()
            ->where('status', BotScaleInExecution::STATUS_FILLED)
            ->where('protection_status', BotScaleInExecution::PROTECTION_DEGRADED)
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        foreach ($pendingExecutionIds as $executionId) {
            ReconcilePendingScaleIn::dispatch((int) $executionId)
                ->onConnection('database')
                ->onQueue('bot-webhooks');
        }

        foreach ($protectionExecutionIds as $executionId) {
            ReconcileScaleInProtection::dispatch((int) $executionId)
                ->onConnection('database')
                ->onQueue('bot-webhooks');
        }

        $this->info(
            "Selected {$pendingExecutionIds->count()} unresolved Scale-In order(s) and "
            . "{$protectionExecutionIds->count()} degraded protection execution(s) for unique reconciliation."
        );

        return self::SUCCESS;
    }
}
