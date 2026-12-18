<?php

namespace App\Console\Commands\Subscriptions;

use App\Services\SubscriptionLifecycleReminderService;
use Illuminate\Console\Command;

class SubscriptionExpiredReminder extends Command
{
    protected $signature = 'subscriptions:expired-reminder';

    protected $description = 'Send notifications to users whose subscriptions are expired';

    public function __construct(protected SubscriptionLifecycleReminderService $reminderService)
    {
        parent::__construct();
    }

    public function handle()
    {
        $sent = $this->reminderService->sendExpiredReminders();

        $this->info("Sent {$sent} expired reminder(s).");

        return self::SUCCESS;
    }
}
