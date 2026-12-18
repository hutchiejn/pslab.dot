<?php

namespace App\Notifications;

use App\Models\Bot;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BotCopyStarted extends Notification
{
    use Queueable;

    public function __construct(
        public Bot $childBot,
        public Bot $parentBot,
        public User $copier,
        public string $recipientType
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->recipientType === 'owner') {
            return $this->ownerMail();
        }

        return $this->copierMail();
    }

    protected function ownerMail(): MailMessage
    {
        return (new MailMessage)
            ->subject($this->copier->email . ' started copying your bot ' . $this->parentBot->name)
            ->greeting('Hello!')
            ->line($this->copier->email . ' has started copying your bot "' . $this->parentBot->name . '".')
            ->line('Symbol: ' . $this->parentBot->symbol)
            ->line('This bot now has ' . ($this->parentBot->copier_count ?? 1) . ' copier(s).')
            ->action('View Your Bot', route('user.bots.show', $this->parentBot));
    }

    protected function copierMail(): MailMessage
    {
        return (new MailMessage)
            ->subject('You\'re now copying ' . $this->parentBot->name)
            ->greeting('Hello!')
            ->line('You are now copying the trading bot "' . $this->parentBot->name . '".')
            ->line('Symbol: ' . $this->parentBot->symbol)
            ->line('Your child bot will automatically mirror the parent bot\'s actions.')
            ->action('View Your Bot', route('user.bots.show', $this->childBot));
    }
}
