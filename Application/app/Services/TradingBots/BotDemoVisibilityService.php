<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\User;
use App\Services\UserTimezoneService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

class BotDemoVisibilityService
{
    public function setFromMonth(User $user, ?string $month): void
    {
        if ($month !== null) {
            Validator::make(['from_month' => $month], [
                'from_month' => ['required', 'date_format:Y-m', 'regex:/\A[1-9]\d{3}-\d{2}\z/'],
            ])->validate();
        }

        $user->forceFill(['bot_demo_from_month' => $month])->save();
    }

    public function cutoff(User $user): ?CarbonImmutable
    {
        if (!$user->bot_demo_from_month) {
            return null;
        }

        $timezone = app(UserTimezoneService::class)->resolveForUser($user);

        return CarbonImmutable::parse($user->bot_demo_from_month . '-01', $timezone)->utc();
    }

    public function allowsBot(Bot $bot, ?CarbonImmutable $cutoff): bool
    {
        return $cutoff === null || ($bot->created_at && $bot->created_at->gte($cutoff));
    }
}
