<?php

namespace App\Notifications\Subscriptions;

use App\Models\Plan;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BotPlanLimitsScheduledNotification extends Notification
{
    use Queueable;

    public function __construct(
        protected Plan $plan,
        protected Carbon $enforceAfter,
        protected bool $botSharingRemoved = false
    ) {
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        $template = mailTemplate($this->botSharingRemoved
            ? 'bot_sharing_removal_scheduled'
            : 'bot_plan_limits_scheduled');

        return (new MailMessage)
            ->subject((string) $template->subject)
            ->markdown('vendor.emails.default', [
                'body' => (string) $template->body,
                'short_codes' => [
                    '{{username}}' => $notifiable->firstname ?: ($notifiable->name ?: $notifiable->email),
                    '{{plan}}' => $this->plan->name,
                    '{{enforce_after}}' => dateFormat($this->enforceAfter, $notifiable),
                    '{{active_bot_limit}}' => $this->plan->getFormattedBotLimit(),
                    '{{initial_margin_limit}}' => $this->plan->getFormattedBotMarginLimit(),
                    '{{allowed_exchanges}}' => implode(', ', $this->plan->getAllowedExchangeLabels()),
                    '{{bots_page_url}}' => route('user.bots.index'),
                    '{{website_name}}' => settings('general')->site_name,
                ],
            ]);
    }

    public function toArray($notifiable)
    {
        return [];
    }
}
