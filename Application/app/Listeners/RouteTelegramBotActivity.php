<?php

namespace App\Listeners;

use App\Events\BotActivityCreated;
use App\Events\BotPositionCloseFinalized;
use App\Services\Telegram\TelegramNotificationRouter;
use Illuminate\Support\Facades\Log;
use Throwable;

class RouteTelegramBotActivity
{
    public function __construct(private TelegramNotificationRouter $router)
    {
    }

    public function handle(BotActivityCreated|BotPositionCloseFinalized $event): void
    {
        try {
            if ($event instanceof BotActivityCreated) {
                $this->router->routeActivity($event->activityId);

                return;
            }

            $this->router->routeFinalizedClose($event->positionId);
        } catch (Throwable) {
            Log::warning('Telegram notification queue routing failed after bot activity persistence.', [
                'event' => class_basename($event),
            ]);
        }
    }
}