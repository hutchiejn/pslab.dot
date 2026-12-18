<?php

namespace App\Notifications\Subscriptions;

use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

class BotPlanEnforcementAppliedNotification extends Notification
{
    use Queueable;

    public function __construct(
        protected Plan $plan,
        protected Collection $pausedBots,
        protected bool $stillBlockedByOpenPositions,
        protected Subscription $subscription
    ) {
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        $template = mailTemplate('bot_plan_enforcement_applied');

        return (new MailMessage)
            ->subject((string) $template->subject)
            ->markdown('vendor.emails.default', [
                'body' => (string) $template->body,
                'short_codes' => [
                    '{{username}}' => $notifiable->firstname ?: ($notifiable->name ?: $notifiable->email),
                    '{{plan}}' => $this->plan->name,
                    '{{active_bot_limit}}' => $this->plan->getFormattedBotLimit(),
                    '{{initial_margin_limit}}' => $this->plan->getFormattedBotMarginLimit(),
                    '{{allowed_exchanges}}' => implode(', ', $this->plan->getAllowedExchangeLabels()),
                    '{{paused_bots}}' => $this->formatPausedBots(),
                    '{{open_position_notice}}' => $this->stillBlockedByOpenPositions
                        ? 'Some active bots were kept running because they still have open positions. New bot create/resume actions will stay limited until those positions are closed or paused.'
                        : 'No active bots were blocked by open positions.',
                    '{{bots_page_url}}' => route('user.bots.index'),
                    '{{website_name}}' => settings('general')->site_name,
                ],
            ]);
    }

    protected function formatPausedBots(): string
    {
        if ($this->pausedBots->isEmpty()) {
            return 'No bots were auto-paused.';
        }

        return $this->pausedBots
            ->map(function ($bot) {
                $exchangeLabel = $bot->exchangeApiKey?->exchange?->displayLabel() ?? 'Unknown exchange';

                return e($bot->name) . ' (' . e($bot->symbol) . ' - ' . e($exchangeLabel) . ')';
            })
            ->implode('<br>');
    }

    public function toArray($notifiable)
    {
        return [];
    }
}
