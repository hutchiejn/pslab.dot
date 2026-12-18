<?php

namespace App\Console\Commands\Subscriptions;

use App\Services\TradingBots\BotPlanPolicyEnforcementService;
use Illuminate\Console\Command;

class EnforceBotPlanLimits extends Command
{
    protected $signature = 'subscriptions:enforce-bot-plan-limits';

    protected $description = 'Apply billing-cycle bot plan enforcement and auto-pause excess flat bots';

    public function __construct(protected BotPlanPolicyEnforcementService $enforcementService)
    {
        parent::__construct();
    }

    public function handle()
    {
        $this->enforcementService->enforceDueSubscriptions();

        $this->info('Bot plan limits enforcement completed.');
    }
}
