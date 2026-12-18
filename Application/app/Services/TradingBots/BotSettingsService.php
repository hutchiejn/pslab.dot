<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\Symbol;
use App\Models\User;
use App\Models\Settings;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BotSettingsService
{
    public const BOT_TYPE_OPTIONS = [
        'oneway' => [
            'label' => 'Oneway',
            'description' => 'After closing the position, it does not open a new position until requested.',
        ],
        'reversal' => [
            'label' => 'Reversal',
            'description' => 'Use reverse alerts to close the current position and open the opposite side after cooldown.',
        ],
    ];

    public function all(): array
    {
        $stored = settings('trading_bots');

        return array_merge(
            $this->defaults(),
            $this->canonicalize(is_object($stored) ? (array) $stored : (is_array($stored) ? $stored : []))
        );
    }

    public function update(array $data): bool
    {
        $payload = array_merge($this->defaults(), $this->canonicalize($this->all()), $this->canonicalize($data));

        if (array_key_exists('tradingview_allowed_cidrs', $payload)) {
            $payload['tradingview_allowed_cidrs'] = $this->normalizeTradingViewAllowedCidrs($payload['tradingview_allowed_cidrs']);
        }

        if (array_key_exists('exchange_api_key_whitelist_ips', $payload)) {
            $payload['exchange_api_key_whitelist_ips'] = $this->normalizeExchangeApiKeyWhitelistIps($payload['exchange_api_key_whitelist_ips']);
        }

        $encoded = json_encode($payload);

        if ($encoded === false) {
            return false;
        }

        $exists = DB::table('settings')->where('key', 'trading_bots')->exists();

        if ($exists) {
            DB::table('settings')
                ->where('key', 'trading_bots')
                ->update(['value' => $encoded]);
        } else {
            DB::table('settings')->insert([
                'key' => 'trading_bots',
                'value' => $encoded,
            ]);
        }

        Settings::flushCache();

        return true;
    }

    public function defaults(): array
    {
        return [
            'enabled' => true,
            'global_kill_switch' => false,
            'manual_test_payloads_enabled' => true,
            'execution_settings_editable' => true,
            'testing_user_allowlist_enabled' => false,
            'testing_user_allowlist_ids' => [],
            'exchange_development_stage_enabled' => false,
            'exchange_development_stage_user_ids' => [],
            'max_leverage' => 20,
            'max_fixed_investment' => 1000,
            'min_parent_margin' => 1,
            'min_copier_margin' => 1,
            'max_daily_orders' => 20,
            'auto_pause_after_failures' => 5,
            'allowed_symbols' => 'BTCUSDT,ETHUSDT,SOLUSDT',
            'enabled_bot_types' => 'oneway,reversal',
            'webhook_ip_whitelist_enabled' => true,
            'tradingview_allowed_cidrs' => '',
            'exchange_api_key_whitelist_ips' => '',
            'webhook_timestamp_max_skew_seconds' => 0,
        ];
    }

    public function bool(string $key): bool
    {
        return filter_var($this->all()[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    public function allowsExecutionSettingsFor(Bot $bot): bool
    {
        return $this->bool('execution_settings_editable') || $bot->execution_settings_editable;
    }

    public function legacyHashWebhookEnabled(): bool
    {
        return (bool) config('trading_bots.legacy_hash_webhook_enabled', false);
    }

    public function int(string $key): int
    {
        return (int) ($this->all()[$key] ?? 0);
    }

    public function float(string $key): float
    {
        return (float) ($this->all()[$key] ?? 0);
    }

    public function testingUserAllowlistIds(): array
    {
        $rawValue = $this->all()['testing_user_allowlist_ids'] ?? [];
        $items = is_array($rawValue)
            ? $rawValue
            : explode(',', (string) $rawValue);

        return collect($items)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->values()
            ->all();
    }

    public function exchangeDevelopmentStageUserIds(): array
    {
        $rawValue = $this->all()['exchange_development_stage_user_ids'] ?? [];
        $items = is_array($rawValue)
            ? $rawValue
            : explode(',', (string) $rawValue);

        return collect($items)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->values()
            ->all();
    }

    public function isExchangeAccessAllowed(?User $user): bool
    {
        if (!$this->bool('exchange_development_stage_enabled')) {
            return true;
        }

        if (!$user) {
            return false;
        }

        return in_array((int) $user->id, $this->exchangeDevelopmentStageUserIds(), true);
    }

    public function string(string $key): string
    {
        return (string) ($this->all()[$key] ?? '');
    }

    public function tradingViewAllowedCidrs(): array
    {
        return $this->parseTradingViewAllowedCidrs($this->all()['tradingview_allowed_cidrs'] ?? '');
    }

    public function exchangeApiKeyWhitelistIps(): array
    {
        return $this->parseIpList($this->all()['exchange_api_key_whitelist_ips'] ?? '');
    }

    public function trustedProxies(): array|string|null
    {
        return config('trading_bots.trusted_proxies');
    }

    public function allowedSymbols(): array
    {
        if (Schema::hasTable('symbols')) {
            try {
                $symbols = Symbol::query()
                    ->where('is_enabled', true)
                    ->orderBy('name')
                    ->get(['name', 'symbol'])
                    ->map(fn (Symbol $symbol) => $this->canonicalSymbolValue(
                        $symbol->getAttribute('symbol'),
                        $symbol->name
                    ))
                    ->filter()
                    ->values()
                    ->all();

                if ($symbols !== [] || Symbol::query()->exists()) {
                    return $symbols;
                }
            } catch (\Throwable $e) {
                // Fall back to the legacy settings string when symbols table is unavailable.
            }
        }

        return $this->legacyAllowedSymbols();
    }

    public function legacyAllowedSymbols(): array
    {
        return collect(explode(',', $this->string('allowed_symbols')))
            ->map(fn ($symbol) => strtoupper(trim($symbol)))
            ->filter()
            ->values()
            ->all();
    }

    protected function canonicalSymbolValue(mixed $symbol, mixed $name): string
    {
        $primary = strtoupper(trim((string) $symbol));

        if ($primary !== '') {
            return $primary;
        }

        return strtoupper(trim((string) $name));
    }

    public function enabledBotTypes(): array
    {
        $supportedTypes = array_keys(self::BOT_TYPE_OPTIONS);

        $types = collect(explode(',', $this->string('enabled_bot_types')))
            ->map(fn ($type) => strtolower(trim($type)))
            ->filter(fn ($type) => in_array($type, $supportedTypes, true))
            ->values()
            ->all();

        return !empty($types) ? $types : $supportedTypes;
    }

    public function botTypeOptions(bool $enabledOnly = true): array
    {
        $enabledTypes = $this->enabledBotTypes();
        $options = [];

        foreach (self::BOT_TYPE_OPTIONS as $value => $config) {
            $isEnabled = in_array($value, $enabledTypes, true);

            if ($enabledOnly && !$isEnabled) {
                continue;
            }

            $options[$value] = array_merge($config, [
                'value' => $value,
                'is_enabled' => $isEnabled,
            ]);
        }

        return $options;
    }

    public function syncBotTypes(array $payload): array
    {
        $currentlyEnabled = $this->enabledBotTypes();
        $enabledTypes = [];

        foreach (array_keys(self::BOT_TYPE_OPTIONS) as $type) {
            $hasExplicitSetting = array_key_exists($type, $payload);
            $isEnabled = $hasExplicitSetting
                ? filter_var(data_get($payload, $type . '.is_enabled'), FILTER_VALIDATE_BOOLEAN)
                : in_array($type, $currentlyEnabled, true);

            if ($isEnabled) {
                $enabledTypes[] = $type;
            }
        }

        if (empty($enabledTypes)) {
            throw ValidationException::withMessages([
                'bot_types' => 'At least one bot type must remain enabled.',
            ]);
        }

        return $enabledTypes;
    }

    protected function normalizeTradingViewAllowedCidrs($value): string
    {
        return implode("\n", $this->parseTradingViewAllowedCidrs($value));
    }

    protected function normalizeExchangeApiKeyWhitelistIps($value): string
    {
        return implode("\n", $this->parseIpList($value));
    }

    protected function canonicalize(array $data): array
    {
        return array_intersect_key($data, array_flip(array_keys($this->defaults())));
    }

    protected function parseTradingViewAllowedCidrs($value): array
    {
        return $this->parseIpList($value);
    }

    protected function parseIpList($value): array
    {
        $items = is_array($value)
            ? $value
            : (preg_split('/[\r\n,]+/', (string) $value) ?: []);

        return collect($items)
            ->map(fn ($cidr) => trim((string) $cidr))
            ->filter()
            ->values()
            ->all();
    }
}
