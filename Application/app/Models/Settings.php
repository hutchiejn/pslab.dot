<?php

namespace App\Models;

use App\Methods\UnicodeModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class Settings extends UnicodeModel
{
    use HasFactory;

    protected const CACHE_KEY = 'settings.cached.values';

    protected static ?bool $settingsTableExists = null;

    public $timestamps = false;

    protected $casts = [
        'value' => 'json',
    ];

    protected function getValueAttribute($value)
    {
        // Handle double-encoded JSON
        $decoded = json_decode($value, true);
        
        // If the first decode returns a string, try decoding again
        if (is_string($decoded)) {
            $secondDecode = json_decode($decoded, true);
            if (json_last_error() === JSON_ERROR_NONE && $secondDecode !== null) {
                return (object) $secondDecode;
            }
        }
        
        // If first decode returns an array/object, convert to object
        if (is_array($decoded)) {
            return (object) $decoded;
        }
        
        // Return as object if already decoded properly
        if (is_object($decoded)) {
            return $decoded;
        }
        
        // Fallback to original value
        return $value;
    }

    protected static function booted()
    {
        static::saved(function () {
            static::flushCache();
        });

        static::deleted(function () {
            static::flushCache();
        });
    }

    public static function tableExists(): bool
    {
        if (static::$settingsTableExists !== null) {
            return static::$settingsTableExists;
        }

        try {
            return static::$settingsTableExists = Schema::hasTable('settings');
        } catch (\Throwable $e) {
            return static::$settingsTableExists = false;
        }
    }

    public static function allAsArray(): array
    {
        if (!static::tableExists()) {
            return static::mergeDefaultSettings([]);
        }

        try {
            return Cache::rememberForever(static::CACHE_KEY, function () {
                return static::mergeDefaultSettings(static::fetchSettingsArray());
            });
        } catch (\Throwable $e) {
            return static::mergeDefaultSettings(static::fetchSettingsArray());
        }
    }

    public static function allAsObject(): object
    {
        return (object) static::allAsArray();
    }

    public static function selectSettings($key)
    {
        try {
            $settings = static::allAsArray();

            if (array_key_exists($key, $settings)) {
                return $settings[$key];
            }

            return false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function updateSettings($key, $data, bool $allowNewKeys = false)
    {
        $setting = Settings::where('key', $key)->first();
        if ($setting) {
            $settings = (array) $setting->value;
            foreach ($data as $dataKey => $dataValue) {
                if ($allowNewKeys || array_key_exists($dataKey, $settings)) {
                    $settings[$dataKey] = $dataValue;
                }
            }
            $setting->value = $settings;
            return $setting->save();
        }
        return false;
    }

    public static function flushCache(): void
    {
        try {
            Cache::forget(static::CACHE_KEY);
        } catch (\Throwable $e) {
            // Ignore cache store failures; DB remains source of truth.
        }
    }

    protected static function fetchSettingsArray(): array
    {
        try {
            return static::query()
                ->get(['key', 'value'])
                ->mapWithKeys(function (self $setting) {
                    return [$setting->key => $setting->value];
                })
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    protected static function mergeDefaultSettings(array $settings): array
    {
        foreach (static::defaultSettings() as $key => $defaultValue) {
            if (!array_key_exists($key, $settings) || $settings[$key] === null || $settings[$key] === false) {
                $settings[$key] = static::toObjectRecursive($defaultValue);
                continue;
            }

            $currentValue = static::toArrayRecursive($settings[$key]);
            if (is_array($currentValue)) {
                $settings[$key] = static::toObjectRecursive(array_replace_recursive($defaultValue, $currentValue));
            }
        }

        return $settings;
    }

    protected static function defaultSettings(): array
    {
        return [
            'general' => [
                'site_name' => config('app.name', 'Tradeless'),
                'site_url' => config('app.url', ''),
                'contact_email' => '',
                'terms_of_service_link' => '',
                'date_format' => '0',
                'timezone' => config('app.timezone', 'UTC'),
                'two_factor_trust_days' => '15',
            ],
            'media' => [
                'dark_logo' => 'images/logo-dark.png',
                'light_logo' => 'images/logo-light.png',
                'favicon' => 'images/favicon.ico',
                'social_image' => 'images/social.png',
            ],
            'colors' => [
                'primary_color' => '#6f42c1',
                'secondary_color' => '#8b5cf6',
            ],
            'smtp' => [
                'mailer' => 'smtp',
                'host' => null,
                'port' => null,
                'username' => null,
                'password' => null,
                'encryption' => 'tls',
                'from_email' => null,
                'from_name' => null,
                'status' => 0,
            ],
            'telegram' => [
                'configured' => 0,
                'enabled' => 0,
                'bot_token' => null,
                'bot_username' => '',
                'webhook_secret' => null,
                'pairing_ttl_minutes' => 10,
            ],
            'actions' => [
                'registration_status' => true,
                'gdpr_cookie_status' => false,
                'blog_status' => false,
                'features_page' => false,
                'faqs_status' => false,
                'language_menu_status' => false,
                'email_verification_status' => false,
                'force_ssl_status' => false,
                'contact_page' => false,
                'language_type' => false,
                'marketplace_status' => true,
            ],
            'popup' => [
                'body' => '',
                'status' => 0,
            ],
            'currency' => [
                'code' => 'USD',
                'symbol' => '$',
                'position' => '1',
            ],
            'subscription' => [
                'about_to_expire_reminder' => '3',
                'expired_reminder' => '3',
                'tradingview_expired_delay_days' => '0',
                'delete_expired' => '7',
                'stripe_grace_period' => '7',
                'billing_recovery_reminder_enabled' => 1,
                'billing_recovery_reminder_interval_days' => '7',
            ],
            'theme' => [
                'mode_default' => 'auto',
                'mode_switcher' => 1,
            ],
            'watermark' => [
                'position' => 'bottom-right',
                'width' => '120',
                'height' => '30',
                'add_to' => '3',
                'status' => 0,
                'logo' => '',
            ],
            'image' => [
                'original' => [
                    'webp_convert' => '0',
                ],
                'thumbnail' => [
                    'status' => 1,
                    'width' => '320',
                    'height' => '320',
                    'webp_convert' => '1',
                ],
            ],
            'limits' => [
                'home_page_images' => '32',
                'explore_page_images' => '32',
            ],
            'cronjob' => [
                'key' => '',
                'last_execution' => '',
            ],
            'maintenance' => [
                'status' => 0,
                'title' => 'Under Maintenance',
                'body' => '',
            ],
            'tradingview_tester' => [
                'enabled' => 0,
                'custom_url' => '',
                'tool_only_mode' => 0,
            ],
            'affiliate' => [
                'default_commission_percentage' => '20',
                'commission_duration_model' => 'recurring_forever',
                'referral_cookie_duration_days' => '60',
                'minimum_payout_request_amount' => '50',
                'allowed_payout_methods' => [
                    'paypal',
                    'gcash',
                    'bank_transfer',
                    'wise',
                    'crypto',
                ],
            ],
        ];
    }

    protected static function toArrayRecursive($value)
    {
        if (is_object($value)) {
            $value = (array) $value;
        }

        if (!is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $nestedValue) {
            $value[$key] = static::toArrayRecursive($nestedValue);
        }

        return $value;
    }

    protected static function toObjectRecursive($value)
    {
        if (!is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $nestedValue) {
            $value[$key] = static::toObjectRecursive($nestedValue);
        }

        return (object) $value;
    }

    public const WATERMARK_POSITIONS = [
        'top-left' => 'Top Left',
        'top' => 'Top',
        'top-right' => 'Top Right',
        'left' => 'Left',
        'center' => 'Center',
        'right' => 'Right',
        'bottom-left' => 'Bottom Left',
        'bottom' => 'Bottom',
        'bottom-right' => 'Bottom Right',
    ];
}
