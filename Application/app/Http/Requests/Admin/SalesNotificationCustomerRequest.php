<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class SalesNotificationCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'country_code' => ['required', 'string', 'size:2', Rule::exists('countries', 'code')],
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')],
            'subscribed_plan' => ['nullable', 'string', 'max:255'],
            'subscribed_price' => ['nullable', 'numeric', 'min:0'],
            'rating' => ['required', 'integer', 'between:1,5'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        foreach ($validator->errors()->all() as $error) {
            toastr()->error($error);
        }

        throw new HttpResponseException(
            redirect()->back()->withErrors($validator)->withInput()
        );
    }
}
