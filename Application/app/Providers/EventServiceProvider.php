<?php

namespace App\Providers;

use App\Events\BotActivityCreated;
use App\Events\BotPositionCloseFinalized;
use App\Listeners\CreateFreeSubscription;
use App\Listeners\RouteTelegramBotActivity;
use App\Services\System\SystemOperationsMonitorService;
use App\Services\TradingBots\SlTpIsolatedQueueWorkerGuard;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event listener mappings for the application.
     *
     * @var array
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
            CreateFreeSubscription::class,
        ],
        BotActivityCreated::class => [
            RouteTelegramBotActivity::class,
        ],
        BotPositionCloseFinalized::class => [
            RouteTelegramBotActivity::class,
        ],
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        $monitor = app(SystemOperationsMonitorService::class);

        // Register the fail-closed reservation gate ahead of monitoring and
        // before Laravel's queued-command deserialization/handler execution.
        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            app(SlTpIsolatedQueueWorkerGuard::class)->assertAuthorized($event);
        });

        Event::listen(JobProcessing::class, function (JobProcessing $event) use ($monitor) {
            $monitor->queueJobProcessing($event);
        });

        Event::listen(JobProcessed::class, function (JobProcessed $event) use ($monitor) {
            $monitor->queueJobProcessed($event);
        });

        Event::listen(JobExceptionOccurred::class, function (JobExceptionOccurred $event) use ($monitor) {
            $monitor->queueJobExceptionOccurred($event);
        });

        Event::listen(JobFailed::class, function (JobFailed $event) use ($monitor) {
            $monitor->queueJobFailed($event);
        });

        Event::listen(ScheduledTaskSkipped::class, function (ScheduledTaskSkipped $event) use ($monitor) {
            $monitor->scheduledTaskSkipped($event->task);
        });

        Event::listen(ScheduledTaskFailed::class, function (ScheduledTaskFailed $event) use ($monitor) {
            $monitor->scheduledTaskException($event->task, $event->exception);
        });
    }
}
