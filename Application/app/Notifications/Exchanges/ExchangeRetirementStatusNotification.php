<?php

namespace App\Notifications\Exchanges;

use App\Models\Exchange;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ExchangeRetirementStatusNotification extends Notification
{
    use Queueable;

    public function __construct(
        protected Exchange $exchange,
        protected array $context,
        protected string $templateAlias
    ) {
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        $template = mailTemplate($this->templateAlias);
        $deadline = $this->context['deadline_at'] ?? null;
        $daysRemaining = $this->context['countdown_days'] ?? null;

        return (new MailMessage)
            ->subject((string) $template->subject)
            ->markdown('vendor.emails.default', [
                'body' => (string) $template->body,
                'short_codes' => [
                    '{{username}}' => $notifiable->firstname ?: ($notifiable->name ?: $notifiable->email),
                    '{{exchange_name}}' => $this->exchange->name,
                    '{{retirement_state}}' => (string) ($this->context['state'] ?? 'active'),
                    '{{retirement_deadline}}' => $deadline instanceof Carbon
                        ? dateFormat($deadline, $notifiable)
                        : 'Not set',
                    '{{days_remaining}}' => is_int($daysRemaining)
                        ? (string) max(0, $daysRemaining)
                        : 'N/A',
                    '{{exchange_accounts_url}}' => route('user.exchange-accounts.index'),
                    '{{bots_url}}' => route('user.bots.index'),
                    '{{website_name}}' => settings('general')->site_name,
                ],
            ]);
    }

    public function toArray($notifiable)
    {
        return [];
    }
}

