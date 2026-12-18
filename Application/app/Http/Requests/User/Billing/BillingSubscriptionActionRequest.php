<?php

namespace App\Http\Requests\User\Billing;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class BillingSubscriptionActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $subscription = $user?->subscription;

        return !is_null($user)
            && !is_null($subscription)
            && Gate::forUser($user)->allows('manageBilling', $subscription);
    }

    public function rules(): array
    {
        return [
            'subscription_id' => ['prohibited'],
        ];
    }
}
