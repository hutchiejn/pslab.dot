<?php

namespace App\Services\Exchanges;

use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Models\User;
use App\Models\Settings;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ExchangeSettingsService
{
    public const MODE_TESTNET = 'testnet';
    public const MODE_LIVE = 'live';
    public const RETIREMENT_STATE_ACTIVE = 'active';
    public const RETIREMENT_STATE_CREATION_BLOCKED = 'creation_blocked';
    public const RETIREMENT_STATE_RETIRED = 'retired';
    public const RETIREMENT_NOTICE_DAY_OPTIONS = [30, 14, 7, 3, 1, 0];

    public const GENERIC_DEFAULTS = [
        'enabled' => true,
        'testnet_enabled' => true,
        'live_enabled' => false,
        'development_stage_enabled' => false,
        'development_stage_user_ids' => [],
        'retirement_state' => self::RETIREMENT_STATE_ACTIVE,
        'retirement_deadline_at' => null,
        'retirement_notice_days' => '30,14,7,3,1,0',
        'retirement_email_enabled' => true,
        'testnet_base_url' => '',
        'live_base_url' => '',
    ];

    public const BINANCE_FUTURES_DEFAULTS = [
        'enabled' => true,
        'testnet_enabled' => true,
        'live_enabled' => false,
        'development_stage_enabled' => false,
        'development_stage_user_ids' => [],
        'retirement_state' => self::RETIREMENT_STATE_ACTIVE,
        'retirement_deadline_at' => null,
        'retirement_notice_days' => '30,14,7,3,1,0',
        'retirement_email_enabled' => true,
        'testnet_base_url' => 'https://testnet.binancefuture.com',
        'demo_base_url' => 'https://demo-fapi.binance.com',
        'live_base_url' => 'https://fapi.binance.com',
    ];

    public const BINANCE_SPOT_DEFAULTS = [
        'enabled' => true,
        'testnet_enabled' => true,
        'live_enabled' => false,
        'development_stage_enabled' => false,
        'development_stage_user_ids' => [],
        'retirement_state' => self::RETIREMENT_STATE_ACTIVE,
        'retirement_deadline_at' => null,
        'retirement_notice_days' => '30,14,7,3,1,0',
        'retirement_email_enabled' => true,
        'demo_base_url' => 'https://demo-api.binance.com',
        'legacy_testnet_base_url' => '',
        'live_base_url' => 'https://api.binance.com',
    ];

    public const BYBIT_FUTURES_DEFAULTS = [
        'enabled' => true,
        'testnet_enabled' => true,
        'live_enabled' => false,
        'development_stage_enabled' => false,
        'development_stage_user_ids' => [],
        'retirement_state' => self::RETIREMENT_STATE_ACTIVE,
        'retirement_deadline_at' => null,
        'retirement_notice_days' => '30,14,7,3,1,0',
        'retirement_email_enabled' => true,
        'testnet_base_url' => 'https://api-testnet.bybit.com',
        'live_base_url' => 'https://api.bybit.com',
    ];

    public const BYBIT_SPOT_DEFAULTS = [
        'enabled' => true,
        'testnet_enabled' => true,
        'live_enabled' => false,
        'development_stage_enabled' => false,
        'development_stage_user_ids' => [],
        'retirement_state' => self::RETIREMENT_STATE_ACTIVE,
        'retirement_deadline_at' => null,
        'retirement_notice_days' => '30,14,7,3,1,0',
        'retirement_email_enabled' => true,
        'testnet_base_url' => 'https://api-demo.bybit.com',
        'live_base_url' => 'https://api.bybit.com',
    ];

    public const KUCOIN_FUTURES_DEFAULTS = [
        'enabled' => true,
        'testnet_enabled' => true,
        'live_enabled' => false,
        'development_stage_enabled' => false,
        'development_stage_user_ids' => [],
        'retirement_state' => self::RETIREMENT_STATE_ACTIVE,
        'retirement_deadline_at' => null,
        'retirement_notice_days' => '30,14,7,3,1,0',
        'retirement_email_enabled' => true,
        'testnet_base_url' => 'https://api-sandbox-futures.kucoin.com',
        'live_base_url' => 'https://api-futures.kucoin.com',
    ];

    public const KUCOIN_SPOT_DEFAULTS = [
        'enabled' => true,
        'testnet_enabled' => false,
        'live_enabled' => false,
        'development_stage_enabled' => false,
        'development_stage_user_ids' => [],
        'retirement_state' => self::RETIREMENT_STATE_ACTIVE,
        'retirement_deadline_at' => null,
        'retirement_notice_days' => '30,14,7,3,1,0',
        'retirement_email_enabled' => true,
        'testnet_base_url' => '',
        'live_base_url' => 'https://api.kucoin.com',
    ];

    public const BITGET_FUTURES_DEFAULTS = [
        'enabled' => true,
        'testnet_enabled' => true,
        'live_enabled' => false,
        'development_stage_enabled' => false,
        'development_stage_user_ids' => [],
        'retirement_state' => self::RETIREMENT_STATE_ACTIVE,
        'retirement_deadline_at' => null,
        'retirement_notice_days' => '30,14,7,3,1,0',
        'retirement_email_enabled' => true,
        // Bitget demo trading uses the same REST domain with a demo API key + `paptrading: 1`.
        'testnet_base_url' => 'https://api.bitget.com',
        'live_base_url' => 'https://api.bitget.com',
    ];

    public const BITGET_SPOT_DEFAULTS = [
        'enabled' => true,
        'testnet_enabled' => true,
        'live_enabled' => false,
        'development_stage_enabled' => false,
        'development_stage_user_ids' => [],
        'retirement_state' => self::RETIREMENT_STATE_ACTIVE,
        'retirement_deadline_at' => null,
        'retirement_notice_days' => '30,14,7,3,1,0',
        'retirement_email_enabled' => true,
        // Bitget demo trading uses the same REST domain with a demo API key + `paptrading: 1`.
        'testnet_base_url' => 'https://api.bitget.com',
        'live_base_url' => 'https://api.bitget.com',
    ];

    public const OKX_FUTURES_DEFAULTS = [
        'enabled' => true,
        'testnet_enabled' => true,
        'live_enabled' => false,
        'development_stage_enabled' => false,
        'development_stage_user_ids' => [],
        'retirement_state' => self::RETIREMENT_STATE_ACTIVE,
        'retirement_deadline_at' => null,
        'retirement_notice_days' => '30,14,7,3,1,0',
        'retirement_email_enabled' => true,
        // OKX demo trading uses demo API credentials + x-simulated-trading header.
        'testnet_base_url' => 'https://www.okx.com',
        'live_base_url' => 'https://www.okx.com',
    ];

    public const OKX_SPOT_DEFAULTS = [
        'enabled' => true,
        'testnet_enabled' => true,
        'live_enabled' => false,
        'development_stage_enabled' => false,
        'development_stage_user_ids' => [],
        'retirement_state' => self::RETIREMENT_STATE_ACTIVE,
        'retirement_deadline_at' => null,
        'retirement_notice_days' => '30,14,7,3,1,0',
        'retirement_email_enabled' => true,
        // OKX demo trading uses demo API credentials + x-simulated-trading header.
        'testnet_base_url' => 'https://www.okx.com',
        'live_base_url' => 'https://www.okx.com',
    ];

    public function forExchange(Exchange $exchange): array
    {
        return array_merge(
            $this->defaultsForExchange($exchange),
            $this->readStoredSettings($this->settingsKeyForExchange($exchange))
                ?: $this->readStoredSettings($this->legacySettingsKeyForName($exchange->name))
        );
    }

    public function forAccount(ExchangeApiKey $account): array
    {
        $account->loadMissing('exchange');

        if ($account->exchange instanceof Exchange) {
            return $this->forExchange($account->exchange);
        }

        return self::GENERIC_DEFAULTS;
    }

    public function forExchangeName(string $exchangeName): array
    {
        $exchange = Exchange::query()->where('name', $exchangeName)->first();

        if ($exchange instanceof Exchange) {
            return $this->forExchange($exchange);
        }

        return array_merge(
            $this->defaultsForName($exchangeName),
            $this->readStoredSettings($this->legacySettingsKeyForName($exchangeName))
        );
    }

    public function update(Exchange $exchange, array $data): bool
    {
        $allowedKeys = array_keys($this->defaultsForExchange($exchange));
        $payload = array_merge(
            $this->defaultsForExchange($exchange),
            Arr::only($this->forExchange($exchange), $allowedKeys),
            Arr::only($data, $allowedKeys)
        );

        $encoded = json_encode($payload);

        if ($encoded === false) {
            return false;
        }

        DB::table('settings')->updateOrInsert(
            ['key' => $this->settingsKeyForExchange($exchange)],
            ['value' => $encoded]
        );

        Settings::flushCache();

        return true;
    }

    public function validationRulesForExchange(Exchange $exchange): array
    {
        $baseRules = [
            'enabled' => ['nullable', 'boolean'],
            'testnet_enabled' => ['nullable', 'boolean'],
            'live_enabled' => ['nullable', 'boolean'],
            'development_stage_enabled' => ['nullable', 'boolean'],
            'development_stage_user_ids' => ['nullable', 'array'],
            'development_stage_user_ids.*' => ['required', 'integer', 'exists:users,id'],
            'retirement_email_enabled' => ['nullable', 'boolean'],
            'retirement_state' => ['required', 'in:active,creation_blocked,retired'],
            'retirement_deadline_at' => ['nullable', 'date'],
            'retirement_notice_days' => ['nullable', 'string', 'max:100'],
        ];

        return match ($this->variantForExchange($exchange)) {
            'binance_spot' => array_merge($baseRules, [
                'demo_base_url' => ['required', 'url', 'max:255'],
                'legacy_testnet_base_url' => ['nullable', 'url', 'max:255'],
                'live_base_url' => ['required', 'url', 'max:255'],
            ]),
            'binance_futures' => array_merge($baseRules, [
                'testnet_base_url' => ['required', 'url', 'max:255'],
                'demo_base_url' => ['required', 'url', 'max:255'],
                'live_base_url' => ['required', 'url', 'max:255'],
            ]),
            default => array_merge($baseRules, [
                'testnet_base_url' => ['required', 'url', 'max:255'],
                'live_base_url' => ['required', 'url', 'max:255'],
            ]),
        };
    }

    public function availableModesForExchange(Exchange $exchange): array
    {
        $modes = [];

        if ($this->canUseMode($exchange, self::MODE_TESTNET)) {
            $modes[] = self::MODE_TESTNET;
        }

        if ($this->canUseMode($exchange, self::MODE_LIVE)) {
            $modes[] = self::MODE_LIVE;
        }

        return $modes;
    }

    public function availableCreationModesForExchange(Exchange $exchange): array
    {
        $modes = [];

        if ($this->canCreateInMode($exchange, self::MODE_TESTNET)) {
            $modes[] = self::MODE_TESTNET;
        }

        if ($this->canCreateInMode($exchange, self::MODE_LIVE)) {
            $modes[] = self::MODE_LIVE;
        }

        return $modes;
    }

    public function availableModesForAccount(ExchangeApiKey $account): array
    {
        $account->loadMissing('exchange');

        if (!$account->exchange instanceof Exchange) {
            return [];
        }

        return $this->availableModesForExchange($account->exchange);
    }

    public function modeLabel(string $mode): string
    {
        return $mode === self::MODE_LIVE ? 'Live' : 'Testnet';
    }

    public function modeLabelForExchange(Exchange $exchange, string $mode): string
    {
        if (
            $mode === self::MODE_TESTNET
            && in_array($this->variantForExchange($exchange), ['bybit_futures', 'bybit_spot'], true)
        ) {
            return 'Testnet / Demo (auto-detect)';
        }

        return $this->modeLabel($mode);
    }

    public function modeDisabledMessage(string $mode): string
    {
        return $mode === self::MODE_LIVE
            ? 'Live trading is disabled by admin settings.'
            : 'Testnet / demo trading is disabled by admin settings.';
    }

    public function retirementState(Exchange|ExchangeApiKey|string $subject): string
    {
        $settings = $this->resolveSettings($subject);
        $state = strtolower(trim((string) ($settings['retirement_state'] ?? self::RETIREMENT_STATE_ACTIVE)));
        $normalizedState = in_array($state, [
            self::RETIREMENT_STATE_ACTIVE,
            self::RETIREMENT_STATE_CREATION_BLOCKED,
            self::RETIREMENT_STATE_RETIRED,
        ], true)
            ? $state
            : self::RETIREMENT_STATE_ACTIVE;

        if (
            $normalizedState !== self::RETIREMENT_STATE_RETIRED
            && $this->isRetirementDeadlineReached($settings)
        ) {
            return self::RETIREMENT_STATE_RETIRED;
        }

        return $normalizedState;
    }

    public function retirementDeadline(Exchange|ExchangeApiKey|string $subject): ?Carbon
    {
        $settings = $this->resolveSettings($subject);
        $raw = trim((string) ($settings['retirement_deadline_at'] ?? ''));

        if ($raw === '') {
            return null;
        }

        try {
            return Carbon::parse($raw);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function retirementNoticeDays(Exchange|ExchangeApiKey|string $subject): array
    {
        $settings = $this->resolveSettings($subject);
        $raw = trim((string) ($settings['retirement_notice_days'] ?? ''));
        $days = collect(explode(',', $raw))
            ->map(fn (string $value) => (int) trim($value))
            ->filter(fn (int $day) => $day >= 0)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        return $days !== [] ? $days : self::RETIREMENT_NOTICE_DAY_OPTIONS;
    }

    public function retirementEmailEnabled(Exchange|ExchangeApiKey|string $subject): bool
    {
        $settings = $this->resolveSettings($subject);

        return $this->toBool($settings['retirement_email_enabled'] ?? true);
    }

    public function canCreateInMode(Exchange|ExchangeApiKey|string $subject, string $mode): bool
    {
        if (!$this->canUseMode($subject, $mode)) {
            return false;
        }

        return $this->retirementState($subject) === self::RETIREMENT_STATE_ACTIVE;
    }

    public function canExecuteInMode(Exchange|ExchangeApiKey|string $subject, string $mode): bool
    {
        if (!$this->canUseMode($subject, $mode)) {
            return false;
        }

        return $this->retirementState($subject) !== self::RETIREMENT_STATE_RETIRED;
    }

    public function creationDisabledMessage(Exchange|ExchangeApiKey|string $subject, string $mode): string
    {
        if (!$this->canUseMode($subject, $mode)) {
            return $this->modeDisabledMessage($mode);
        }

        $state = $this->retirementState($subject);
        $deadline = $this->retirementDeadline($subject);
        $deadlineLabel = $deadline?->format('M d, Y H:i');

        if ($state === self::RETIREMENT_STATE_RETIRED) {
            return 'This exchange has already been retired. New API keys and bots are disabled.';
        }

        if ($state === self::RETIREMENT_STATE_CREATION_BLOCKED) {
            return $deadlineLabel
                ? 'This exchange is in retirement mode. New API keys and bots are disabled. Existing bots can execute until ' . $deadlineLabel . '.'
                : 'This exchange is in retirement mode. New API keys and bots are disabled.';
        }

        return 'New setup is disabled for this exchange.';
    }

    public function executionDisabledMessage(Exchange|ExchangeApiKey|string $subject, string $mode): string
    {
        if (!$this->canUseMode($subject, $mode)) {
            return $this->modeDisabledMessage($mode);
        }

        if ($this->retirementState($subject) === self::RETIREMENT_STATE_RETIRED) {
            return 'This exchange has been retired. Trading execution is disabled.';
        }

        return 'Trading execution is disabled for this exchange.';
    }

    public function retirementCountdownDays(Exchange|ExchangeApiKey|string $subject, ?Carbon $now = null): ?int
    {
        $deadline = $this->retirementDeadline($subject);

        if (!$deadline) {
            return null;
        }

        $effectiveNow = $now ? $now->copy() : now();

        return (int) $effectiveNow->startOfDay()->diffInDays($deadline->copy()->startOfDay(), false);
    }

    public function retirementContext(Exchange|ExchangeApiKey|string $subject, ?Carbon $now = null): array
    {
        $state = $this->retirementState($subject);
        $deadline = $this->retirementDeadline($subject);
        $countdownDays = $this->retirementCountdownDays($subject, $now);

        return [
            'state' => $state,
            'is_creation_blocked' => $state !== self::RETIREMENT_STATE_ACTIVE,
            'is_execution_blocked' => $state === self::RETIREMENT_STATE_RETIRED,
            'deadline_at' => $deadline,
            'countdown_days' => $countdownDays,
            'notice_days' => $this->retirementNoticeDays($subject),
            'email_enabled' => $this->retirementEmailEnabled($subject),
        ];
    }

    public function syncExpiredRetirementStates(?Carbon $now = null): int
    {
        $effectiveNow = $now ? $now->copy() : now();
        $updated = 0;

        foreach (Exchange::query()->get() as $exchange) {
            $settings = $this->forExchange($exchange);
            $state = strtolower(trim((string) ($settings['retirement_state'] ?? self::RETIREMENT_STATE_ACTIVE)));

            if ($state === self::RETIREMENT_STATE_RETIRED) {
                continue;
            }

            $deadline = $this->parseRetirementDeadlineFromSettings($settings);

            if (!$deadline || $deadline->greaterThan($effectiveNow)) {
                continue;
            }

            $settings['retirement_state'] = self::RETIREMENT_STATE_RETIRED;

            if ($this->update($exchange, $settings)) {
                $updated++;
            }
        }

        return $updated;
    }

    public function canUseMode(Exchange|ExchangeApiKey|string $subject, string $mode): bool
    {
        $settings = $this->resolveSettings($subject);

        if (!$this->toBool($settings['enabled'] ?? false)) {
            return false;
        }

        return $mode === self::MODE_LIVE
            ? $this->toBool($settings['live_enabled'] ?? false)
            : $this->toBool($settings['testnet_enabled'] ?? false);
    }

    public function developmentStageEnabled(Exchange|ExchangeApiKey|string $subject): bool
    {
        $settings = $this->resolveSettings($subject);

        return $this->toBool($settings['development_stage_enabled'] ?? false);
    }

    public function developmentStageUserIds(Exchange|ExchangeApiKey|string $subject): array
    {
        $settings = $this->resolveSettings($subject);
        $rawValue = $settings['development_stage_user_ids'] ?? [];
        $items = is_array($rawValue)
            ? $rawValue
            : explode(',', (string) $rawValue);

        return collect($items)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->values()
            ->all();
    }

    public function isExchangeAccessibleToUser(Exchange|ExchangeApiKey|string $subject, ?User $user): bool
    {
        if (!$this->developmentStageEnabled($subject)) {
            return true;
        }

        if (!$user) {
            return false;
        }

        return in_array((int) $user->id, $this->developmentStageUserIds($subject), true);
    }

    public function baseUrlForExchangeName(string $exchangeName, string $mode): string
    {
        $settings = $this->forExchangeName($exchangeName);

        if ($this->variantForExchangeName($exchangeName) === 'binance_spot') {
            if ($mode === 'live') {
                return rtrim((string) ($settings['live_base_url'] ?? self::BINANCE_SPOT_DEFAULTS['live_base_url']), '/');
            }

            $legacyTestnetBaseUrl = rtrim((string) ($settings['legacy_testnet_base_url'] ?? ''), '/');

            if ($legacyTestnetBaseUrl === '' || $legacyTestnetBaseUrl === 'https://testnet.binance.vision') {
                return $this->demoBaseUrlForExchangeName($exchangeName);
            }

            return $legacyTestnetBaseUrl;
        }

        return rtrim((string) ($mode === 'live'
            ? ($settings['live_base_url'] ?? '')
            : ($settings['testnet_base_url'] ?? '')), '/');
    }

    public function demoBaseUrlForExchangeName(string $exchangeName): string
    {
        $settings = $this->forExchangeName($exchangeName);

        return rtrim((string) ($settings['demo_base_url'] ?? ''), '/');
    }

    public function legacyTestnetBaseUrlForExchangeName(string $exchangeName): string
    {
        $settings = $this->forExchangeName($exchangeName);

        return rtrim((string) ($settings['legacy_testnet_base_url'] ?? ''), '/');
    }

    protected function resolveSettings(Exchange|ExchangeApiKey|string $subject): array
    {
        if ($subject instanceof ExchangeApiKey) {
            return $this->forAccount($subject);
        }

        if ($subject instanceof Exchange) {
            return $this->forExchange($subject);
        }

        return $this->forExchangeName($subject);
    }

    protected function defaultsForName(string $exchangeName): array
    {
        return match ($this->variantForName($exchangeName)) {
            'binance_spot' => self::BINANCE_SPOT_DEFAULTS,
            'binance_futures' => self::BINANCE_FUTURES_DEFAULTS,
            'bybit_futures' => self::BYBIT_FUTURES_DEFAULTS,
            'bybit_spot' => self::BYBIT_SPOT_DEFAULTS,
            'kucoin_futures' => self::KUCOIN_FUTURES_DEFAULTS,
            'kucoin_spot' => self::KUCOIN_SPOT_DEFAULTS,
            'bitget_futures' => self::BITGET_FUTURES_DEFAULTS,
            'bitget_spot' => self::BITGET_SPOT_DEFAULTS,
            'okx_futures' => self::OKX_FUTURES_DEFAULTS,
            'okx_spot' => self::OKX_SPOT_DEFAULTS,
            default => self::GENERIC_DEFAULTS,
        };
    }

    protected function defaultsForExchange(Exchange $exchange): array
    {
        return match ($this->variantForExchange($exchange)) {
            'binance_spot' => self::BINANCE_SPOT_DEFAULTS,
            'binance_futures' => self::BINANCE_FUTURES_DEFAULTS,
            'bybit_futures' => self::BYBIT_FUTURES_DEFAULTS,
            'bybit_spot' => self::BYBIT_SPOT_DEFAULTS,
            'kucoin_futures' => self::KUCOIN_FUTURES_DEFAULTS,
            'kucoin_spot' => self::KUCOIN_SPOT_DEFAULTS,
            'bitget_futures' => self::BITGET_FUTURES_DEFAULTS,
            'bitget_spot' => self::BITGET_SPOT_DEFAULTS,
            'okx_futures' => self::OKX_FUTURES_DEFAULTS,
            'okx_spot' => self::OKX_SPOT_DEFAULTS,
            default => self::GENERIC_DEFAULTS,
        };
    }

    protected function variantForExchangeName(string $exchangeName): string
    {
        $exchange = Exchange::query()->where('name', $exchangeName)->first();

        if ($exchange instanceof Exchange) {
            return $this->variantForExchange($exchange);
        }

        return $this->variantForName($exchangeName);
    }

    protected function variantForExchange(Exchange $exchange): string
    {
        return match ($exchange->driverKey()) {
            Exchange::DRIVER_BINANCE_SPOT => 'binance_spot',
            Exchange::DRIVER_BINANCE_FUTURES => 'binance_futures',
            Exchange::DRIVER_BYBIT_FUTURES => 'bybit_futures',
            Exchange::DRIVER_BYBIT_SPOT => 'bybit_spot',
            Exchange::DRIVER_KUCOIN_FUTURES => 'kucoin_futures',
            Exchange::DRIVER_KUCOIN_SPOT => 'kucoin_spot',
            Exchange::DRIVER_BITGET_FUTURES => 'bitget_futures',
            Exchange::DRIVER_BITGET_SPOT => 'bitget_spot',
            Exchange::DRIVER_OKX_FUTURES => 'okx_futures',
            Exchange::DRIVER_OKX_SPOT => 'okx_spot',
            default => $this->variantForName($exchange->name),
        };
    }

    protected function variantForName(string $exchangeName): string
    {
        $normalizedName = strtolower(trim($exchangeName));

        if (str_contains($normalizedName, 'binance') && str_contains($normalizedName, 'spot')) {
            return 'binance_spot';
        }

        if (str_contains($normalizedName, 'binance')) {
            return 'binance_futures';
        }

        if (str_contains($normalizedName, 'bybit')) {
            return str_contains($normalizedName, 'spot')
                ? 'bybit_spot'
                : 'bybit_futures';
        }

        if (str_contains($normalizedName, 'kucoin')) {
            return str_contains($normalizedName, 'spot')
                ? 'kucoin_spot'
                : 'kucoin_futures';
        }

        if (str_contains($normalizedName, 'bitget')) {
            return str_contains($normalizedName, 'spot')
                ? 'bitget_spot'
                : 'bitget_futures';
        }

        if (str_contains($normalizedName, 'okx')) {
            return str_contains($normalizedName, 'spot')
                ? 'okx_spot'
                : 'okx_futures';
        }

        return 'generic';
    }

    protected function settingsKeyForExchange(Exchange $exchange): string
    {
        return 'exchange_' . $exchange->id;
    }

    protected function legacySettingsKeyForName(string $exchangeName): string
    {
        return 'exchange_' . strtolower(str_replace(' ', '_', trim($exchangeName)));
    }

    protected function readStoredSettings(string $key): array
    {
        $stored = settings($key);

        return is_object($stored)
            ? (array) $stored
            : (is_array($stored) ? $stored : []);
    }

    protected function toBool(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    protected function isRetirementDeadlineReached(array $settings): bool
    {
        $deadline = $this->parseRetirementDeadlineFromSettings($settings);

        return $deadline instanceof Carbon && $deadline->lessThanOrEqualTo(now());
    }

    protected function parseRetirementDeadlineFromSettings(array $settings): ?Carbon
    {
        $raw = trim((string) ($settings['retirement_deadline_at'] ?? ''));

        if ($raw === '') {
            return null;
        }

        try {
            return Carbon::parse($raw);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
