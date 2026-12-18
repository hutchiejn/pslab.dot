<?php

namespace App\Console\Commands\Subscriptions;

use App\Models\Subscription;
use App\Services\ScriptAccessService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class RenewFreeSubscriptions extends Command
{
    protected $signature = 'subscriptions:renew-free';

    protected $description = 'Renewing the free subscriptions';

    protected $scriptAccessService;

    public function __construct(ScriptAccessService $scriptAccessService)
    {
        parent::__construct();
        $this->scriptAccessService = $scriptAccessService;
    }

    public function handle()
    {
        $subscriptions = Subscription::where('expiry_at', '<=', Carbon::now()->subHour())
            ->where('status', Subscription::STATUS_ACTIVE)
            ->free()
            ->get();
        if ($subscriptions->count() > 0) {
            foreach ($subscriptions as $subscription) {
                $expiry_at = addPlanInterval(Carbon::parse($subscription->expiry_at), (int) $subscription->plan->interval);
                $subscription->expiry_at = $expiry_at;
                $subscription->update();
                
                // Handle script access synchronization after renewal
                try {
                    $this->scriptAccessService->handleSubscriptionRenewal($subscription->user_id);
                    $this->info("Script access synchronized for user {$subscription->user_id} due to free subscription renewal");
                } catch (\Exception $e) {
                    $this->error("Failed to synchronize script access for user {$subscription->user_id}: " . $e->getMessage());
                }
            }
        }
    }
}
