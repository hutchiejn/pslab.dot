<?php

namespace App\Notifications\Subscriptions;

use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionSuccessfulNotification extends Notification
{
    use Queueable;

    public Subscription $subscription;

    public function __construct(Subscription $subscription)
    {
        $this->subscription = $subscription;
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        $recipient = $this->subscription->user ?: $notifiable;

        return (new MailMessage)
            ->subject(mailTemplate('subscription_successful')->subject)
            ->markdown('vendor.emails.default', [
                'body' => mailTemplate('subscription_successful')->body,
                'short_codes' => [
                    '{{username}}' => $this->subscription->user->firstname,
                    '{{plan}}' => $this->subscription->plan->name,
                    '{{expiry_date}}' => dateFormat($this->subscription->expiry_at, $recipient),
                    '{{subscription_page_url}}' => route('user.settings.subscription'),
                    '{{website_name}}' => settings('general')->site_name,
                ],
            ]);
    }

    public function toArray($notifiable)
    {
        return [];
    }
}
