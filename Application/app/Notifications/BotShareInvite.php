<?php

namespace App\Notifications;

use App\Models\BotShare;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BotShareInvite extends Notification
{
    use Queueable;

    public function __construct(
        public BotShare $share,
        public string $recipientEmail
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $bot = $this->share->parentBot;
        $url = route('copy-trade.show', ['shareCode' => $this->share->share_code]);

        return (new MailMessage)
            ->subject('You\'ve been invited to copy ' . $bot->name)
            ->greeting('Hello!')
            ->line('You have been invited to copy the trading bot "' . $bot->name . '".')
            ->line('Symbol: ' . $bot->symbol)
            ->line('Strategy: ' . ucfirst((string) $bot->bot_type))
            ->action('View Copy Trading Invite', $url)
            ->line('This invite link will expire according to the owner\'s settings.')
            ->line('If you did not expect this invite, no action is needed.');
    }
}
