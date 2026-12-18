<?php
$path = __DIR__ . '/app/Services/StripeBillingService.php';
$c = file_get_contents($path);
$orig = $c;

$eol = (strpos($c, "\r\n") !== false) ? "\r\n" : "\n";

// 1) import
if (strpos($c, 'use App\\Services\\PendingFeatureChangeService;') === false) {
    $c = str_replace(
        'use App\\Models\\User;' . $eol,
        'use App\\Models\\User;' . $eol . 'use App\\Services\\PendingFeatureChangeService;' . $eol,
        $c
    );
}

// 2) call site
$callAnchor = '        $this->enforceBotPlanLimitsAfterStripeSync($localSubscription, $planChanged, $stripeLifecycleNow);' . $eol;
if (strpos($c, 'enforcePendingFeatureChangesAfterStripeSync($localSubscription') === false) {
    $c = str_replace(
        $callAnchor,
        $callAnchor . '        $this->enforcePendingFeatureChangesAfterStripeSync($localSubscription, $stripeLifecycleNow);' . $eol,
        $c
    );
}

// 3) new method before shouldResetLifecycleReminderFlags
$methodAnchor = '    protected function shouldResetLifecycleReminderFlags(Subscription $subscription): bool';
$methodLines = [
    '    protected function enforcePendingFeatureChangesAfterStripeSync(',
    '        Subscription $subscription,',
    '        Carbon $stripeLifecycleNow',
    '    ): void',
    '    {',
    '        if (!$subscription->isActive()) {',
    '            return;',
    '        }',
    '',
    '        if (!$subscription->hasPendingFeatureChanges()) {',
    '            return;',
    '        }',
    '',
    '        $applyAt = $subscription->pending_feature_changes_apply_at;',
    '',
    '        if (!$applyAt instanceof Carbon || $stripeLifecycleNow->lessThan($applyAt)) {',
    '            return;',
    '        }',
    '',
    '        try {',
    '            app(PendingFeatureChangeService::class)->applyForSubscription(',
    "                \$subscription->fresh(['plan', 'user']) ?? \$subscription->loadMissing(['plan', 'user'])",
    '            );',
    '        } catch (\\Throwable $e) {',
    "            Log::warning('Failed to apply pending feature changes after Stripe subscription sync.', [",
    "                'subscription_id' => \$subscription->id,",
    "                'user_id' => \$subscription->user_id,",
    "                'error' => \$e->getMessage(),",
    '            ]);',
    '        }',
    '    }',
    '',
    '',
];
$newMethod = implode($eol, $methodLines);
if (strpos($c, 'protected function enforcePendingFeatureChangesAfterStripeSync') === false) {
    $c = str_replace($methodAnchor, $newMethod . $methodAnchor, $c);
}

if ($c !== $orig) {
    file_put_contents($path, $c);
    echo 'PATCHED' . PHP_EOL;
} else {
    echo 'NO_CHANGE' . PHP_EOL;
}
echo 'eol=' . ($eol === "\r\n" ? 'CRLF' : 'LF') . PHP_EOL;
echo 'import=' . (strpos($c, 'use App\\Services\\PendingFeatureChangeService;') !== false ? 'Y' : 'N') . PHP_EOL;
echo 'call=' . (strpos($c, 'enforcePendingFeatureChangesAfterStripeSync($localSubscription') !== false ? 'Y' : 'N') . PHP_EOL;
echo 'method=' . (strpos($c, 'protected function enforcePendingFeatureChangesAfterStripeSync') !== false ? 'Y' : 'N') . PHP_EOL;
