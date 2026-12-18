<?php

namespace App\Http\Requests\User;

use App\Services\Telegram\TelegramNotificationPreferences;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTelegramNotificationPreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $keys = app(TelegramNotificationPreferences::class)->keys();

        $rules = [
            'user_id' => ['prohibited'],
            'notifications_enabled' => ['required', 'boolean'],
            'preferences' => ['required', 'array:' . implode(',', $keys)],
        ];

        foreach ($keys as $key) {
            $rules['preferences.' . $key] = ['required', 'boolean'];
        }

        return $rules;
    }

    public function notificationPreferences(): array
    {
        $validated = $this->validated();

        return [
            'notifications_enabled' => $this->boolean('notifications_enabled'),
            'preferences' => collect($validated['preferences'])
                ->map(fn ($value) => filter_var($value, FILTER_VALIDATE_BOOL))
                ->all(),
        ];
    }
}
