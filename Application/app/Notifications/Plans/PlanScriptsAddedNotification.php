<?php

namespace App\Notifications\Plans;

use App\Models\Plan;
use App\Models\Script;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

class PlanScriptsAddedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public Plan $plan;
    public Collection $scripts;

    public function __construct(Plan $plan, Collection $scripts)
    {
        $this->plan = $plan;
        $this->scripts = $scripts->values();
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        $username = $notifiable->firstname ?: ($notifiable->name ?: $notifiable->email);
        $scriptCount = $this->scripts->count();
        $primaryScript = $this->scripts->first();
        $scriptLabel = strtolower($primaryScript?->type ?: 'script');
        $subject = $scriptCount === 1
            ? 'New ' . $scriptLabel . ' added to your ' . $this->plan->name . ' plan'
            : $scriptCount . ' new scripts added to your ' . $this->plan->name . ' plan';

        $scriptList = $this->scripts
            ->map(function (Script $script) {
                $scriptType = $script->type ? ' (' . e(ucfirst((string) $script->type)) . ')' : '';

                return '<li>'
                    . '<a href="' . e(route('scripts.show', $script->slug)) . '">'
                    . e($script->name)
                    . '</a>'
                    . $scriptType
                    . '</li>';
            })
            ->implode('');

        $body = '<p>Hello ' . e((string) $username) . ',</p>';
        $body .= '<p>We just added '
            . ($scriptCount === 1 ? 'a new ' . e($scriptLabel) : e((string) $scriptCount) . ' new scripts')
            . ' to your <strong>' . e($this->plan->name) . '</strong> plan on '
            . e((string) settings('general')->site_name) . '.</p>';
        $body .= '<p>You can review them here:</p>';
        $body .= '<ul>' . $scriptList . '</ul>';
        $body .= '<p>You can also view your subscription details here: <a href="'
            . e(route('user.settings.subscription'))
            . '">'
            . e(route('user.settings.subscription'))
            . '</a></p>';

        return (new MailMessage)
            ->subject($subject)
            ->markdown('vendor.emails.default', [
                'body' => $body,
                'short_codes' => [],
            ]);
    }

    public function toArray($notifiable)
    {
        return [];
    }
}
