<?php

namespace App\Http\Requests\User\Billing;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class BillingSetupIntentRequest extends FormRequest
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
            'customer_id' => ['prohibited'],
            'stripe_customer_id' => ['prohibited'],
        ];
    }
}
