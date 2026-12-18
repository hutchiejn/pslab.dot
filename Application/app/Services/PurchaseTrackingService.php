<?php

namespace App\Services;

use App\Models\Transaction;

class PurchaseTrackingService
{
    public function trialPayload(Transaction $transaction): ?array
    {
        if (!$transaction->isPaid() || (float) $transaction->total !== 0.0
            || $transaction->trial_days <= 0 || !$transaction->stripe_invoice_id) {
            return null;
        }

        $subscription = $transaction->user?->subscription;
        if (!$subscription || !$subscription->isActive() || $subscription->stripe_status !== 'trialing'
            || (int) $subscription->plan_id !== (int) $transaction->plan_id
            || $subscription->latest_invoice_id !== $transaction->stripe_invoice_id) {
            return null;
        }

        $currency = strtoupper((string) (settings('currency')->code ?? ''));
        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            return null;
        }

        return [
            'transaction_id' => 'pslab-trial-' . $transaction->checkout_id,
            'currency' => $currency,
            'value' => 0.0,
        ];
    }

    public function payload(Transaction $transaction): ?array
    {
        // Trial setup can precede its zero-value invoice; it is not a paid purchase.
        if (!$transaction->isPaid() || $transaction->total <= 0
            || ($transaction->trial_days > 0 && !$transaction->stripe_invoice_id)) {
            return null;
        }

        $currency = strtoupper((string) (settings('currency')->code ?? ''));
        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            return null;
        }

        return [
            'transaction_id' => 'pslab-' . $transaction->checkout_id,
            'currency' => $currency,
            'value' => round((float) $transaction->price, 2),
            'tax' => round((float) $transaction->tax, 2),
            'total' => round((float) $transaction->total, 2),
            'items' => [[
                'item_id' => (string) $transaction->plan_id,
                'item_name' => $transaction->plan->name,
                'price' => round((float) $transaction->price, 2),
                'quantity' => 1,
            ]],
        ];
    }
}
