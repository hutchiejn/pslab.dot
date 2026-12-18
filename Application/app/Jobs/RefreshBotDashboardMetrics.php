<?php

namespace App\Jobs;

use App\Services\TradingBots\UserBotDashboardMetricService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RefreshBotDashboardMetrics implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 180;
    public int $uniqueFor = 1800;

    public function __construct()
    {
        $this->onConnection('database');
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return 'user-bot-dashboard-metrics';
    }

    public function handle(UserBotDashboardMetricService $metrics): void
    {
        $metrics->refreshAll();
    }
}