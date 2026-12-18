<?php

namespace App\Notifications\Subscriptions;

use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PendingFeatureChangesAppliedNotification extends Notification
{
    use Queueable;

    public function __construct(
        protected Subscription $subscription,
        protected array $appliedChanges
    ) {
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        $recipient = $this->subscription->user ?: $notifiable;
        $plan = $this->subscription->plan;
        $summary = $this->summarizeChanges();

        $template = mailTemplate('pending_feature_changes_applied');

        $fallbackSubject = 'Your plan has been updated';
        $fallbackBody = "Hi {{username}},\n\n"
            . "Your current billing period has ended, and the updated \"{{plan}}\" plan is now in effect.\n\n"
            . "Changes applied:\n{{summary}}\n\n"
            . "Review your subscription: {{subscription_url}}";

        return (new MailMessage)
            ->subject($template?->subject ?: $fallbackSubject)
            ->markdown('vendor.emails.default', [
                'body' => $template?->body ?: $fallbackBody,
                'short_codes' => [
                    '{{username}}' => $recipient->firstname ?? ($recipient->name ?? $recipient->email ?? 'there'),
                    '{{plan}}' => $plan?->name ?? 'your plan',
                    '{{summary}}' => $summary,
                    '{{subscription_url}}' => route('user.settings.subscription'),
                    '{{website_name}}' => settings('general')->site_name,
                ],
            ]);
    }

    protected function summarizeChanges(): string
    {
        $lines = [];

        foreach ($this->appliedChanges as $featureKey => $entries) {
            $count = is_countable($entries) ? count($entries) : (is_array($entries) ? count($entries) : 0);

            if ($count === 0) {
                continue;
            }

            $lines[] = sprintf('- %d %s removed', $count, str_replace('_', ' ', $featureKey));
        }

        return empty($lines)
            ? 'Updated plan perks are now active for your subscription.'
            : implode("\n", $lines);
    }

    public function toArray($notifiable)
    {
        return [];
    }
}
