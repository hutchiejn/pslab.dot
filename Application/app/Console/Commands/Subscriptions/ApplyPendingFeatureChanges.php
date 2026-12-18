<?php

namespace App\Console\Commands\Subscriptions;

use App\Services\PendingFeatureChangeService;
use Illuminate\Console\Command;

class ApplyPendingFeatureChanges extends Command
{
    protected $signature = 'subscriptions:apply-pending-feature-changes';

    protected $description = 'Apply scheduled plan feature removals once their enforcement date has passed';

    public function __construct(protected PendingFeatureChangeService $pendingFeatureChangeService)
    {
        parent::__construct();
    }

    public function handle()
    {
        $processed = $this->pendingFeatureChangeService->applyDueChanges();

        $this->info(sprintf('Applied pending feature changes for %d subscription(s).', $processed));
    }
}
