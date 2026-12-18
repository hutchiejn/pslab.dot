<?php

namespace App\Services;

use App\Models\Exchange;
use App\Models\User;
use App\Notifications\Exchanges\ExchangeRetirementStatusNotification;
use App\Services\Exchanges\ExchangeSettingsService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class ExchangeRetirementNotificationService
{
    public const TEMPLATE_COUNTDOWN = 'exchange_retirement_countdown';
    public const TEMPLATE_RETIRED = 'exchange_retirement_disabled';

    public function __construct(
        protected ExchangeSettingsService $exchangeSettings
    ) {
    }

    public function sendDueNotices(?Carbon $now = null): int
    {
        $effectiveNow = $now ? $now->copy() : now();

        // Always sync deadline transitions even when email delivery is disabled.
        $this->exchangeSettings->syncExpiredRetirementStates($effectiveNow);

        if (!$this->smtpEnabled()) {
            return 0;
        }

        $sent = 0;

        foreach ($this->dueExchangeNotices($effectiveNow) as $notice) {
            $exchange = $notice['exchange'];
            $context = $notice['context'];
            $templateAlias = $notice['template_alias'];
            $milestone = $notice['milestone'];

            if (!$this->templateEnabled($templateAlias)) {
                continue;
            }

            foreach ($this->recipientsForExchange($exchange) as $user) {
                if (!$this->claimDelivery($exchange, $user, $templateAlias, $milestone, $context, $effectiveNow)) {
                    continue;
                }

                $user->notify(new ExchangeRetirementStatusNotification($exchange, $context, $templateAlias));
                $sent++;
            }
        }

        return $sent;
    }

    protected function dueExchangeNotices(Carbon $now): Collection
    {
        return Exchange::query()
            ->withCount('apiKeys')
            ->whereHas('apiKeys')
            ->get()
            ->map(function (Exchange $exchange) use ($now) {
                $context = $this->exchangeSettings->retirementContext($exchange, $now);
                $state = (string) ($context['state'] ?? ExchangeSettingsService::RETIREMENT_STATE_ACTIVE);

                if ($state === ExchangeSettingsService::RETIREMENT_STATE_ACTIVE || !($context['email_enabled'] ?? true)) {
                    return null;
                }

                if ($state === ExchangeSettingsService::RETIREMENT_STATE_CREATION_BLOCKED) {
                    $days = $context['countdown_days'];
                    $noticeDays = $context['notice_days'] ?? [];

                    if (!is_int($days) || $days < 0 || !in_array($days, $noticeDays, true)) {
                        return null;
                    }

                    return [
                        'exchange' => $exchange,
                        'context' => $context,
                        'template_alias' => self::TEMPLATE_COUNTDOWN,
                        'milestone' => 'countdown_' . $days,
                    ];
                }

                if ($state === ExchangeSettingsService::RETIREMENT_STATE_RETIRED) {
                    return [
                        'exchange' => $exchange,
                        'context' => $context,
                        'template_alias' => self::TEMPLATE_RETIRED,
                        'milestone' => 'retired',
                    ];
                }

                return null;
            })
            ->filter()
            ->values();
    }

    protected function recipientsForExchange(Exchange $exchange): Collection
    {
        return User::query()
            ->whereHas('exchangeApiKeys', function ($query) use ($exchange) {
                $query->where('exchange_id', $exchange->id);
            })
            ->get();
    }

    protected function claimDelivery(
        Exchange $exchange,
        User $user,
        string $templateAlias,
        string $milestone,
        array $context,
        Carbon $now
    ): bool {
        $deadline = $context['deadline_at'] instanceof Carbon
            ? $context['deadline_at']->copy()->format('YmdHi')
            : 'none';

        $cacheKey = implode(':', [
            'exchange_retirement_notice',
            $exchange->id,
            $user->id,
            $templateAlias,
            $milestone,
            $deadline,
        ]);

        return Cache::add($cacheKey, $now->toDateTimeString(), now()->addDays(90));
    }

    protected function smtpEnabled(): bool
    {
        $smtp = settings('smtp');

        return $smtp && !empty($smtp->status);
    }

    protected function templateEnabled(string $alias): bool
    {
        return (bool) optional(mailTemplate($alias))->status;
    }
}
