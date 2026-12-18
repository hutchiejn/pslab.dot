<?php

namespace App\Notifications\Tradingview;

use App\Models\TradingviewUsername;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TradingviewAccessStatusNotification extends Notification
{
    use Queueable;

    public TradingviewUsername $tradingviewUsername;

    public function __construct(TradingviewUsername $tradingviewUsername)
    {
        $this->tradingviewUsername = $tradingviewUsername;
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        return (new MailMessage)
            ->subject(mailTemplate('tradingview_access_status')->subject)
            ->markdown('vendor.emails.default', [
                'body' => mailTemplate('tradingview_access_status')->body,
                'short_codes' => [
                    '{{username}}' => $notifiable->firstname,
                    '{{tradingview_username}}' => $this->tradingviewUsername->username,
                    '{{status}}' => strtolower($this->tradingviewUsername->status_label),
                    '{{status_label}}' => $this->tradingviewUsername->status_label,
                    '{{access_page_url}}' => route('user.settings.access'),
                    '{{website_name}}' => settings('general')->site_name,
                ],
            ]);
    }

    public function toArray($notifiable)
    {
        return [];
    }
}
