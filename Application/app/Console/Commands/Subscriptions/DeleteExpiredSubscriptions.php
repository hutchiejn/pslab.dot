<?php

namespace App\Console\Commands\Subscriptions;

use App\Models\Subscription;
use App\Notifications\Subscriptions\SubscriptionDeletedNotification;
use App\Services\ScriptAccessService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class DeleteExpiredSubscriptions extends Command
{
    protected $signature = 'subscriptions:expired-delete';

    protected $description = 'Delete expired subscriptions';

    protected $scriptAccessService;

    public function __construct(ScriptAccessService $scriptAccessService)
    {
        parent::__construct();
        $this->scriptAccessService = $scriptAccessService;
    }

    public function handle()
    {
        $days = (int) settings('subscription')->delete_expired;
        $subscriptions = Subscription::whereNull('stripe_subscription_id')
            ->where([['expiry_at', '<', Carbon::now()->subDays($days)], ['status', Subscription::STATUS_ACTIVE]])
            ->notFree()
            ->get();
        if ($subscriptions->count() > 0) {
            foreach ($subscriptions as $subscription) {
                $userId = $subscription->user_id;
                
                // Handle script access synchronization before deleting subscription
                try {
                    $this->scriptAccessService->handleSubscriptionExpirationForSubscription($subscription);
                    $this->info("Script access synchronized for user {$userId} due to subscription expiration");
                } catch (\Exception $e) {
                    $this->error("Failed to synchronize script access for user {$userId}: " . $e->getMessage());
                }
                
                if ($subscription->user->generated_images->count() > 0) {
                    foreach ($subscription->user->generated_images as $generatedImage) {
                        $handler = $generatedImage->storageProvider->handler;
                        $delete = $handler::delete($generatedImage->path);
                        $generatedImage->delete();
                    }
                }
                $subscription->user->notify(new SubscriptionDeletedNotification($subscription));
                $subscription->delete();
            }
        }
    }
}
