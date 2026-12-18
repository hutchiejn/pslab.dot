<?php

namespace App\Console\Commands\Subscriptions;

use App\Services\SubscriptionBillingRecoveryReminderService;
use Illuminate\Console\Command;

class SubscriptionBillingRecoveryReminder extends Command
{
    protected $signature = 'subscriptions:billing-recovery-reminder';

    protected $description = 'Send repeat billing recovery reminders for Stripe subscriptions with failed auto-payments';

    public function __construct(protected SubscriptionBillingRecoveryReminderService $reminderService)
    {
        parent::__construct();
    }

    public function handle()
    {
        $sent = $this->reminderService->sendDueReminders();

        $this->info("Sent {$sent} billing recovery reminder(s).");

        return self::SUCCESS;
    }
}
