<?php

namespace App\Policies;

use App\Models\Subscription;
use App\Models\User;

class SubscriptionPolicy
{
    public function manageBilling(User $user, Subscription $subscription): bool
    {
        return (int) $subscription->user_id === (int) $user->id
            && (int) optional($user->subscription)->id === (int) $subscription->id
            && $subscription->isStripeManaged();
    }
}
