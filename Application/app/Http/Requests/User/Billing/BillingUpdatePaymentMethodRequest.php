<?php

namespace App\Http\Requests\User\Billing;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class BillingUpdatePaymentMethodRequest extends FormRequest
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
            'setup_intent_id' => ['required', 'string', 'max:255', 'regex:/^seti_[A-Za-z0-9]+$/'],
            'customer_id' => ['prohibited'],
            'stripe_customer_id' => ['prohibited'],
            'payment_method_id' => ['prohibited'],
            'subscription_id' => ['prohibited'],
        ];
    }
}
