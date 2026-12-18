<?php

namespace App\Console\Commands\Subscriptions;

use App\Services\SubscriptionLifecycleReminderService;
use Illuminate\Console\Command;

class SubscriptionAboutToExpiredReminder extends Command
{
    protected $signature = 'subscriptions:expiring-reminder';

    protected $description = 'Send notifications to users whose subscriptions are about to expire';

    public function __construct(protected SubscriptionLifecycleReminderService $reminderService)
    {
        parent::__construct();
    }

    public function handle()
    {
        $sent = $this->reminderService->sendAboutToExpireReminders();

        $this->info("Sent {$sent} expiring reminder(s).");

        return self::SUCCESS;
    }
}
