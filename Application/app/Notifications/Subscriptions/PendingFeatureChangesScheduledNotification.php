<?php

namespace App\Notifications\Subscriptions;

use App\Models\Plan;
use App\Models\Subscription;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PendingFeatureChangesScheduledNotification extends Notification
{
    use Queueable;

    public function __construct(
        protected Subscription $subscription,
        protected Plan $plan,
        protected array $pendingChanges,
        protected Carbon $applyAt
    ) {
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        $recipient = $this->subscription->user ?: $notifiable;
        $summary = $this->summarizeChanges();

        $template = mailTemplate('pending_feature_changes_scheduled');

        $fallbackSubject = 'Your plan will change starting ' . dateFormat($this->applyAt, $recipient);
        $fallbackBody = "Hi {{username}},\n\n"
            . "We've updated the \"{{plan}}\" plan. The features you currently use will stay active until {{apply_at}}, then the updated plan will take over. No action is needed before then.\n\n"
            . "Affected items:\n{{summary}}\n\n"
            . "Open your subscription to review the changes: {{subscription_url}}";

        return (new MailMessage)
            ->subject($template?->subject ?: $fallbackSubject)
            ->markdown('vendor.emails.default', [
                'body' => $template?->body ?: $fallbackBody,
                'short_codes' => [
                    '{{username}}' => $recipient->firstname ?? ($recipient->name ?? $recipient->email ?? 'there'),
                    '{{plan}}' => $this->plan->name,
                    '{{apply_at}}' => dateFormat($this->applyAt, $recipient),
                    '{{summary}}' => $summary,
                    '{{subscription_url}}' => route('user.settings.subscription'),
                    '{{website_name}}' => settings('general')->site_name,
                ],
            ]);
    }

    protected function summarizeChanges(): string
    {
        $lines = [];

        foreach ($this->pendingChanges as $featureKey => $entries) {
            $count = is_countable($entries) ? count($entries) : (is_array($entries) ? count($entries) : 0);

            if ($count === 0) {
                continue;
            }

            $lines[] = sprintf('- %d %s will be removed on the next renewal', $count, str_replace('_', ' ', $featureKey));
        }

        return empty($lines)
            ? 'A few small plan benefits will change at the end of this billing period.'
            : implode("\n", $lines);
    }

    public function toArray($notifiable)
    {
        return [];
    }
}
