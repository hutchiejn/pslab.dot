<?php

namespace App\Services;

use App\Models\Settings;
use App\Models\User;

class AffiliateSettingsService
{
    public const COMMISSION_MODEL_FIRST_WEEK = 'first_1_week';
    public const COMMISSION_MODEL_FIRST_MONTH = 'first_month_only';
    public const COMMISSION_MODEL_FIRST_THREE_MONTHS = 'first_3_months';
    public const COMMISSION_MODEL_FIRST_YEAR = 'first_1_year';
    public const COMMISSION_MODEL_RECURRING = 'recurring_forever';

    public const PAYOUT_METHOD_PAYPAL = 'paypal';
    public const PAYOUT_METHOD_GCASH = 'gcash';
    public const PAYOUT_METHOD_BANK_TRANSFER = 'bank_transfer';
    public const PAYOUT_METHOD_WISE = 'wise';
    public const PAYOUT_METHOD_CRYPTO = 'crypto';

    public function defaults(): array
    {
        return [
            'default_commission_percentage' => 20.0,
            'commission_duration_model' => self::COMMISSION_MODEL_RECURRING,
            'referral_cookie_duration_days' => 60,
            'minimum_payout_request_amount' => 50.0,
            'allowed_payout_methods' => [
                self::PAYOUT_METHOD_PAYPAL,
                self::PAYOUT_METHOD_GCASH,
                self::PAYOUT_METHOD_BANK_TRANSFER,
                self::PAYOUT_METHOD_WISE,
                self::PAYOUT_METHOD_CRYPTO,
            ],
        ];
    }

    public function all(): array
    {
        $defaults = $this->defaults();
        $settingsArray = $this->rawAffiliateSettings();

        return [
            'default_commission_percentage' => $this->normalizePercentage(
                $settingsArray['default_commission_percentage'] ?? $defaults['default_commission_percentage']
            ),
            'commission_duration_model' => $this->normalizeDurationModel(
                $settingsArray['commission_duration_model'] ?? $defaults['commission_duration_model']
            ),
            'referral_cookie_duration_days' => $this->normalizeCookieDurationDays(
                $settingsArray['referral_cookie_duration_days'] ?? $defaults['referral_cookie_duration_days']
            ),
            'minimum_payout_request_amount' => $this->normalizeMinimumPayoutAmount(
                $settingsArray['minimum_payout_request_amount'] ?? $defaults['minimum_payout_request_amount']
            ),
            'allowed_payout_methods' => $this->normalizeAllowedPayoutMethods(
                $settingsArray['allowed_payout_methods'] ?? $defaults['allowed_payout_methods']
            ),
        ];
    }

    protected function rawAffiliateSettings(): array
    {
        try {
            $rawValue = Settings::query()->where('key', 'affiliate')->value('value');

            if (is_array($rawValue)) {
                return $rawValue;
            }

            if (is_object($rawValue)) {
                return (array) $rawValue;
            }

            if (is_string($rawValue) && $rawValue !== '') {
                $decoded = json_decode($rawValue, true);

                return is_array($decoded) ? $decoded : [];
            }
        } catch (\Throwable $e) {
            return [];
        }

        return [];
    }

    public function commissionPercentageForAffiliate(User $affiliate): float
    {
        if (!is_null($affiliate->affiliate_commission_percentage)) {
            return $this->normalizePercentage($affiliate->affiliate_commission_percentage);
        }

        return $this->defaultCommissionPercentage();
    }

    public function defaultCommissionPercentage(): float
    {
        return $this->all()['default_commission_percentage'];
    }

    public function commissionDurationModel(): string
    {
        return $this->all()['commission_duration_model'];
    }

    public function referralCookieDurationDays(): int
    {
        return $this->all()['referral_cookie_duration_days'];
    }

    public function allowedPayoutMethods(): array
    {
        return $this->all()['allowed_payout_methods'];
    }

    public function minimumPayoutRequestAmount(): float
    {
        return $this->all()['minimum_payout_request_amount'];
    }

    public function payoutMethodLabels(): array
    {
        return [
            self::PAYOUT_METHOD_PAYPAL => 'PayPal',
            self::PAYOUT_METHOD_GCASH => 'GCash',
            self::PAYOUT_METHOD_BANK_TRANSFER => 'Bank Transfer',
            self::PAYOUT_METHOD_WISE => 'Wise',
            self::PAYOUT_METHOD_CRYPTO => 'Crypto',
        ];
    }

    public function payoutMethodFormSchemas(): array
    {
        return [
            self::PAYOUT_METHOD_PAYPAL => [
                'description' => 'Use the PayPal email address where you want to receive affiliate payouts.',
                'fields' => [
                    [
                        'key' => 'paypal_email',
                        'label' => 'PayPal Email',
                        'type' => 'email',
                        'placeholder' => 'name@example.com',
                        'autocomplete' => 'email',
                        'required' => true,
                        'rules' => ['required', 'email:rfc', 'max:255'],
                        'help' => 'Enter the PayPal account email that should receive payouts.',
                    ],
                ],
            ],
            self::PAYOUT_METHOD_GCASH => [
                'description' => 'Provide the GCash account name and mobile number that should receive payouts.',
                'fields' => [
                    [
                        'key' => 'gcash_account_name',
                        'label' => 'Account Name',
                        'type' => 'text',
                        'placeholder' => 'Juan Dela Cruz',
                        'autocomplete' => 'name',
                        'required' => true,
                        'rules' => ['required', 'string', 'max:255'],
                        'help' => 'Use the full name registered on your GCash account.',
                    ],
                    [
                        'key' => 'gcash_mobile_number',
                        'label' => 'GCash Mobile Number',
                        'type' => 'text',
                        'placeholder' => '09XXXXXXXXX',
                        'autocomplete' => 'tel',
                        'inputmode' => 'tel',
                        'required' => true,
                        'rules' => ['required', 'string', 'max:50'],
                        'help' => 'Include the mobile number linked to your GCash wallet.',
                    ],
                ],
            ],
            self::PAYOUT_METHOD_BANK_TRANSFER => [
                'description' => 'Provide the bank account details needed for a direct transfer.',
                'fields' => [
                    [
                        'key' => 'bank_account_name',
                        'label' => 'Account Name',
                        'type' => 'text',
                        'placeholder' => 'Juan Dela Cruz',
                        'autocomplete' => 'name',
                        'required' => true,
                        'rules' => ['required', 'string', 'max:255'],
                        'help' => 'Use the exact account holder name from your bank account.',
                    ],
                    [
                        'key' => 'bank_account_number',
                        'label' => 'Account Number',
                        'type' => 'text',
                        'placeholder' => '1234567890',
                        'autocomplete' => 'off',
                        'inputmode' => 'numeric',
                        'required' => true,
                        'rules' => ['required', 'string', 'max:100'],
                        'help' => 'Enter the bank account number to receive payouts.',
                    ],
                    [
                        'key' => 'bank_name',
                        'label' => 'Bank Name',
                        'type' => 'text',
                        'placeholder' => 'BDO, BPI, Metrobank',
                        'autocomplete' => 'organization',
                        'required' => true,
                        'rules' => ['required', 'string', 'max:255'],
                        'help' => 'Enter the receiving bank name.',
                    ],
                    [
                        'key' => 'bank_branch_name',
                        'label' => 'Branch Name',
                        'type' => 'text',
                        'placeholder' => 'Optional',
                        'autocomplete' => 'off',
                        'required' => false,
                        'rules' => ['nullable', 'string', 'max:255'],
                        'help' => 'Optional, if your bank requires a branch name.',
                    ],
                ],
            ],
            self::PAYOUT_METHOD_WISE => [
                'description' => 'Provide the Wise account details you want us to use for affiliate payouts.',
                'fields' => [
                    [
                        'key' => 'wise_account_name',
                        'label' => 'Account Name',
                        'type' => 'text',
                        'placeholder' => 'Juan Dela Cruz',
                        'autocomplete' => 'name',
                        'required' => true,
                        'rules' => ['required', 'string', 'max:255'],
                        'help' => 'Use the full name on your Wise account.',
                    ],
                    [
                        'key' => 'wise_email',
                        'label' => 'Wise Email',
                        'type' => 'email',
                        'placeholder' => 'name@example.com',
                        'autocomplete' => 'email',
                        'required' => true,
                        'rules' => ['required', 'email:rfc', 'max:255'],
                        'help' => 'Enter the email address used on Wise.',
                    ],
                ],
            ],
            self::PAYOUT_METHOD_CRYPTO => [
                'description' => 'Provide the wallet details required for crypto payouts.',
                'fields' => [
                    [
                        'key' => 'crypto_wallet_address',
                        'label' => 'Wallet Address',
                        'type' => 'text',
                        'placeholder' => 'Enter your wallet address',
                        'autocomplete' => 'off',
                        'required' => true,
                        'rules' => ['required', 'string', 'max:255'],
                        'help' => 'Double-check the address before saving. Wrong wallet addresses cannot be recovered.',
                    ],
                    [
                        'key' => 'crypto_network',
                        'label' => 'Network',
                        'type' => 'text',
                        'placeholder' => 'TRC20, ERC20, BEP20',
                        'autocomplete' => 'off',
                        'required' => true,
                        'rules' => ['required', 'string', 'max:100'],
                        'help' => 'Specify the network required for this wallet address.',
                    ],
                    [
                        'key' => 'crypto_coin',
                        'label' => 'Coin / Token',
                        'type' => 'text',
                        'placeholder' => 'USDT, BTC, ETH',
                        'autocomplete' => 'off',
                        'required' => false,
                        'rules' => ['nullable', 'string', 'max:100'],
                        'help' => 'Optional, but helpful when one wallet supports multiple assets.',
                    ],
                ],
            ],
        ];
    }

    public function payoutMethodValidationRules(?string $method): array
    {
        $schema = $this->payoutMethodFormSchemas()[$method] ?? null;

        if (!$schema) {
            return [];
        }

        $rules = [];

        foreach ($schema['fields'] as $field) {
            $rules['payout_details.' . $field['key']] = $field['rules'];
        }

        return $rules;
    }

    public function payoutMethodValidationAttributes(?string $method): array
    {
        $schema = $this->payoutMethodFormSchemas()[$method] ?? null;

        if (!$schema) {
            return [];
        }

        $attributes = [];

        foreach ($schema['fields'] as $field) {
            $attributes['payout_details.' . $field['key']] = $field['label'];
        }

        return $attributes;
    }

    public function normalizePayoutDetails(?string $method, array $payload): array
    {
        $schema = $this->payoutMethodFormSchemas()[$method] ?? null;

        if (!$schema) {
            return [
                'details' => trim((string) ($payload['details'] ?? '')),
            ];
        }

        $normalized = [];
        $summaryLines = [];

        foreach ($schema['fields'] as $field) {
            $value = trim((string) ($payload[$field['key']] ?? ''));

            if ($value === '') {
                continue;
            }

            $normalized[$field['key']] = $value;
            $summaryLines[] = $field['label'] . ': ' . $value;
        }

        $normalized['details'] = implode(PHP_EOL, $summaryLines);

        return $normalized;
    }

    public function isPayoutMethodAllowed(?string $method): bool
    {
        if (empty($method)) {
            return false;
        }

        return in_array($method, $this->allowedPayoutMethods(), true);
    }

    protected function normalizePercentage(mixed $value): float
    {
        $percentage = (float) $value;

        return max(0, min(100, $percentage));
    }

    protected function normalizeDurationModel(mixed $value): string
    {
        $allowed = [
            self::COMMISSION_MODEL_FIRST_WEEK,
            self::COMMISSION_MODEL_FIRST_MONTH,
            self::COMMISSION_MODEL_FIRST_THREE_MONTHS,
            self::COMMISSION_MODEL_FIRST_YEAR,
            self::COMMISSION_MODEL_RECURRING,
        ];

        return in_array($value, $allowed, true) ? $value : self::COMMISSION_MODEL_RECURRING;
    }

    protected function normalizeCookieDurationDays(mixed $value): int
    {
        return max(1, (int) $value);
    }

    protected function normalizeMinimumPayoutAmount(mixed $value): float
    {
        return max(0, round((float) $value, 2));
    }

    protected function normalizeAllowedPayoutMethods(mixed $value): array
    {
        if (is_object($value)) {
            $value = (array) $value;
        }

        if (is_string($value)) {
            $value = array_filter(array_map('trim', explode(',', $value)));
        }

        if (!is_array($value)) {
            $value = [];
        }

        $allowedOptions = array_keys($this->payoutMethodLabels());

        return collect($value)
            ->map(fn ($method) => strtolower((string) $method))
            ->filter(fn ($method) => in_array($method, $allowedOptions, true))
            ->unique()
            ->values()
            ->all();
    }
}
