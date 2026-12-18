<?php

namespace App\Console\Commands\Exchanges;

use App\Services\ExchangeRetirementNotificationService;
use Illuminate\Console\Command;

class ExchangeRetirementReminder extends Command
{
    protected $signature = 'exchanges:retirement-reminders';

    protected $description = 'Send countdown and retirement notices for exchanges in retirement mode.';

    public function __construct(protected ExchangeRetirementNotificationService $notificationService)
    {
        parent::__construct();
    }

    public function handle()
    {
        $sent = $this->notificationService->sendDueNotices();

        $this->info("Sent {$sent} exchange retirement notice(s).");

        return self::SUCCESS;
    }
}

