<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class SalesNotificationSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'is_enabled' => ['required', 'in:0,1'],
            'name_format' => ['required', 'in:full,initial'],
            'position_vertical' => ['required', 'in:top,bottom'],
            'position_horizontal' => ['required', 'in:left,right'],
            'delay_seconds' => ['required', 'integer', 'min:1', 'max:300'],
            'display_seconds' => ['required', 'integer', 'min:1', 'max:300'],
            'limit_once_per_ip' => ['required', 'in:0,1'],
            'recent_subscriptions_base' => ['required', 'integer', 'min:1', 'max:1000000'],
            'mode' => ['required', 'in:manual,real'],
            'sound' => ['nullable', 'file', 'mimes:mp3,ogg,wav', 'max:5120'],
            'remove_sound' => ['nullable', 'boolean'],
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
