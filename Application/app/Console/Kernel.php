<?php

namespace App\Console;

use App\Jobs\RefreshBotDashboardMetrics;
use App\Services\System\SystemOperationsMonitorService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->useCache('database');
        // ─── Per-minute bot processing (sequential, single-server) ───
        // Collect one price per unique market first; downstream P&L/SLTP/scheduled-action work reuses that cache.
        $schedule->command('prices:collect')->everyMinute()->withoutOverlapping(120)->onOneServer();
        $schedule->command('bots:update-pnl')->everyMinute()->withoutOverlapping(120)->onOneServer();
        $schedule->command('bots:queue-scheduled-actions')->everyMinute()->withoutOverlapping(120)->onOneServer();
        $schedule->command('bots:queue-scale-in-protection')->everyMinute()->withoutOverlapping(120)->onOneServer();
        $schedule->command('bots:queue-sl-tp')->everyMinute()->withoutOverlapping(120)->onOneServer();

        // ─── 5-minute staggered subscription / maintenance group ───
        $schedule->command('subscriptions:billing-recovery-reminder')->cron('0-59/5 * * * *')->withoutOverlapping(300);
        $schedule->command('subscriptions:renew-free')               ->cron('1-59/5 * * * *')->withoutOverlapping(300);
        $schedule->command('subscriptions:enforce-bot-plan-limits')   ->cron('1-59/5 * * * *')->withoutOverlapping(600)->onOneServer();
        $schedule->command('subscriptions:expiring-reminder')         ->cron('2-59/5 * * * *')->withoutOverlapping(300);
        $schedule->command('subscriptions:expired-reminder')          ->cron('3-59/5 * * * *')->withoutOverlapping(300);
        $schedule->command('subscriptions:apply-pending-feature-changes')->cron('3-59/5 * * * *')->withoutOverlapping(600)->onOneServer();
        $schedule->command('subscriptions:stripe-overdue-sync')       ->cron('4-59/5 * * * *')->withoutOverlapping(300)->onOneServer();
        $schedule->command('images:delete-expired')                   ->cron('0-59/5 * * * *')->withoutOverlapping(600);

        // ─── Hourly (spread across the hour) ───
        // 30-minute cached dashboard metrics
        // Queued background work; reads application DB only and never calls exchanges.
        $schedule->job(new RefreshBotDashboardMetrics(), 'default', 'database')
            ->everyThirtyMinutes()
            ->withoutOverlapping(1800)
            ->onOneServer();
        $schedule->command('transactions:unpaid-delete')             ->hourlyAt(7)->withoutOverlapping(600);
        $schedule->command('subscriptions:expired-delete')           ->hourlyAt(17)->withoutOverlapping(3600)->onOneServer()->runInBackground();
        $schedule->command('bots:enforce-copier-subscriptions')      ->hourlyAt(27)->withoutOverlapping(3600)->onOneServer()->runInBackground();

        // ─── Daily ───
        $schedule->command('app:sitemap-generate')                   ->dailyAt('03:00')->withoutOverlapping(7200)->onOneServer()->runInBackground();
        $schedule->command('exchanges:retirement-reminders')         ->dailyAt('09:00')->withoutOverlapping(3600)->onOneServer();
        $schedule->command('system:prune-operations')                ->dailyAt('03:20')->withoutOverlapping(600)->onOneServer();

        // Central monitoring hooks are attached after the complete schedule is defined.
        app(SystemOperationsMonitorService::class)->attachScheduleMonitoring($schedule);
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
