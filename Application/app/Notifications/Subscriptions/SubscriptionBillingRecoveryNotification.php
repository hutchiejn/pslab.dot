<?php

namespace App\Notifications\Subscriptions;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionBillingRecoveryNotification extends Notification
{
    use Queueable;

    public $subscription;

    public function __construct($subscription, protected array $context = [])
    {
        $this->subscription = $subscription;
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        $template = mailTemplate('subscription_billing_recovery');

        return (new MailMessage)
            ->subject($template->subject)
            ->markdown('vendor.emails.default', [
                'body' => $template->body,
                'short_codes' => [
                    '{{username}}' => $this->subscription->user->firstname ?: $this->subscription->user->email,
                    '{{plan}}' => $this->subscription->plan->name,
                    '{{billing_status}}' => $this->context['billing_status'] ?? 'Billing recovery required',
                    '{{grace_end_date}}' => $this->context['grace_end_date'] ?? 'Not available',
                    '{{expiry_date}}' => $this->context['expiry_date'] ?? 'Not available',
                    '{{billing_url}}' => $this->context['billing_url'] ?? route('user.settings.billing'),
                    '{{website_name}}' => settings('general')->site_name,
                ],
            ]);
    }

    public function toArray($notifiable)
    {
        return [
            //
        ];
    }
}
