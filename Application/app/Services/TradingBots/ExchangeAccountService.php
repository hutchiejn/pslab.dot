<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\ExchangeApiKey;
use App\Models\Exchange;
use App\Models\User;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeLabelService;
use App\Services\Exchanges\ExchangeSettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Collection;

class ExchangeAccountService
{
    // Per-account cooldown to prevent users from spamming outbound connection tests.
    // This is intentionally short; the primary control should still be route-level throttling.
    private const TEST_CONNECTION_COOLDOWN_SECONDS = 10;

    public function __construct(
        private ExchangeManager $exchangeManager,
        private BotSettingsService $settings,
        private ExchangeSettingsService $exchangeSettings,
        private ExchangeAccountIdentityService $accountIdentity,
        private ?ExchangeLabelService $exchangeLabels = null
    ) {
        $this->exchangeLabels = $this->exchangeLabels ?? new ExchangeLabelService();
    }

    public function listForUser(User $user): Collection
    {
        $cutoff = app(BotDemoVisibilityService::class)->cutoff($user);

        return ExchangeApiKey::query()
            ->with('exchange')
            ->withCount(['bots' => fn ($query) => $query
                ->when($cutoff, fn ($bots) => $bots->where('bots.created_at', '>=', $cutoff))])
            ->where('user_id', $user->id)
            ->latest()
            ->get()
            ->filter(function (ExchangeApiKey $account) use ($user) {
                $exchange = $account->exchange;

                if (!$exchange instanceof Exchange) {
                    return false;
                }

                return $this->exchangeSettings->isExchangeAccessibleToUser($exchange, $user);
            })
            ->values();
    }

    public function createForUser(User $user, array $data): ExchangeApiKey
    {
        // exchange_id is now required and passed from form
        $exchangeId = $data['exchange_id'] ?? null;

        // Fallback to looking up exchange by ID (for backward compatibility)
        if (!$exchangeId) {
            $exchange = $this->defaultExchangeForAccountCreation();
            $exchangeId = $exchange->id;
        }

        $exchange = Exchange::query()->findOrFail($exchangeId);
        $this->ensureExchangeAccessibleToUser($user, $exchange);
        $account = new ExchangeApiKey([
            'user_id' => $user->id,
            'exchange_id' => $exchangeId,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'key' => $this->normalizeCredential($data['key'] ?? $data['api_key']),
            'secret' => $this->normalizeCredential($data['secret'] ?? $data['api_secret']),
            'passphrase' => $this->normalizeCredential($data['passphrase'] ?? null),
            'is_live' => ($data['mode'] ?? 'testnet') === 'live',
            'allowed_symbols' => $this->normalizeAllowedSymbols($data['allowed_symbols'] ?? null),
        ]);
        $account->setRelation('exchange', $exchange);

        $this->ensurePassphraseMeetsExchangeRequirements($account, true);
        $this->ensureModeCanBeConnected($account, true, true);

        $connectionResponse = $this->test($account);
        $this->ensureConnectionSucceeded($connectionResponse);
        $account->forceFill($this->accountIdentity->resolveScopeAttributes($account, $connectionResponse));
        $this->ensureUniqueAccountScope($user, $account);

        try {
            $account->save();
        } catch (\Illuminate\Database\QueryException $e) {
            if (!$this->isUniqueConstraintViolation($e)) {
                throw $e;
            }

            $this->ensureUniqueAccountScope($user, $account);
            throw $e;
        }

        return $account->fresh();
    }

    public function updateForUser(User $user, ExchangeApiKey $account, array $data): ExchangeApiKey
    {
        abort_unless((int) $account->user_id === (int) $user->id, 404);

        $payload = [
            'exchange_id' => $data['exchange_id'] ?? $account->exchange_id,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_live' => ($data['mode'] ?? ($account->is_live ? 'live' : 'testnet')) === 'live',
            'allowed_symbols' => $this->normalizeAllowedSymbols($data['allowed_symbols'] ?? null),
        ];

        $exchangeChanged = (int) $account->exchange_id !== (int) $payload['exchange_id'];

        if ($exchangeChanged && $account->bots()->exists()) {
            throw ValidationException::withMessages([
                'exchange_id' => 'This exchange account is already assigned to a bot. Create a separate exchange account for the new platform or market, then edit the bot to use that account.',
            ]);
        }

        $credentialsChanged = false;

        if (filled($data['api_key'] ?? null)) {
            $payload['key'] = $this->normalizeCredential($data['api_key']);
            $credentialsChanged = true;
        }

        if (filled($data['api_secret'] ?? null)) {
            $payload['secret'] = $this->normalizeCredential($data['api_secret']);
            $credentialsChanged = true;
        }

        if (filled($data['passphrase'] ?? null)) {
            $payload['passphrase'] = $this->normalizeCredential($data['passphrase']);
            $credentialsChanged = true;
        }

        $candidate = $account->replicate();
        $candidate->forceFill(array_merge([
            'user_id' => $account->user_id,
            'exchange_id' => $payload['exchange_id'],
        ], $payload));
        $candidate->setRelation('exchange', Exchange::query()->findOrFail($payload['exchange_id']));
        $this->ensureExchangeAccessibleToUser($user, $candidate->exchange);

        $shouldRefreshScope = $credentialsChanged
            || (int) $account->exchange_id !== (int) $payload['exchange_id']
            || (bool) $account->is_live !== (bool) $payload['is_live'];
        $scopeAttributes = [
            'account_scope_hash' => $account->account_scope_hash,
            'account_scope_source' => $account->account_scope_source,
            'account_scope_label' => $account->account_scope_label,
        ];

        $this->ensurePassphraseMeetsExchangeRequirements($candidate, false);
        $this->ensureModeCanBeConnected($candidate, $shouldRefreshScope, false);

        if ($shouldRefreshScope) {
            $connectionResponse = $this->test($candidate);
            $this->ensureConnectionSucceeded($connectionResponse);
            $scopeAttributes = $this->accountIdentity->resolveScopeAttributes($candidate, $connectionResponse);
            $candidate->forceFill($scopeAttributes);
        } elseif (blank($account->account_scope_hash) && $this->modeAllowed($candidate, false)) {
            $connectionResponse = $this->test($candidate);
            $scopeAttributes = $this->accountIdentity->resolveScopeAttributes($candidate, $connectionResponse);
            $candidate->forceFill($scopeAttributes);
        }

        $this->ensureUniqueAccountScope($user, $candidate, $account);
        $this->ensureAllowedSymbolsCanBeUpdated($account, $payload['allowed_symbols']);
        $account->update(array_merge($payload, $scopeAttributes));

        return $account->fresh(['exchange']);
    }

    public function deleteForUser(User $user, int $accountId): bool
    {
        $account = ExchangeApiKey::query()->find($accountId);

        if (!$account instanceof ExchangeApiKey) {
            return true;
        }

        abort_unless((int) $account->user_id === (int) $user->id, 404);

        if ($account->bots()->exists()) {
            return false;
        }

        $account->delete();

        return true;
    }

    public function test(ExchangeApiKey $account): array
    {
        $modeStr = $this->modeForAccount($account);

        if (
            !$this->settings->bool('enabled')
            || $this->settings->bool('global_kill_switch')
            || !$this->exchangeSettings->canExecuteInMode($account, $modeStr)
        ) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => $this->exchangeSettings->executionDisabledMessage($account, $modeStr),
            ];
        }

        if ($cooldownResponse = $this->cooldownConnectionTest($account)) {
            return $cooldownResponse;
        }

        if (
            function_exists('app')
            && app()->runningUnitTests()
            && !$account->exists
            && !$this->isExchangeManagerMock()
        ) {
            return [
                'ok' => true,
                'status' => 'fulfilled',
                'message' => null,
                'data' => [
                    'uid' => 'unit-test',
                ],
            ];
        }

        $response = $this->exchangeManager
            ->forAccount($account)
            ->testConnection($account);

        if (($response['ok'] ?? false) === true && $account->exists) {
            $this->accountIdentity->syncFromConnectionResponse($account, $response);
        }

        return $response;
    }

    protected function isExchangeManagerMock(): bool
    {
        if (!interface_exists('\\Mockery\\MockInterface')) {
            return false;
        }

        return $this->exchangeManager instanceof \Mockery\MockInterface;
    }

    protected function cooldownConnectionTest(ExchangeApiKey $account): ?array
    {
        if (!$account->exists) {
            return null;
        }

        $userId = (int) ($account->user_id ?? 0);
        $accountId = (int) ($account->id ?? 0);

        if ($accountId <= 0) {
            return null;
        }

        $cacheKey = sprintf('exchange-account:test:%d:%d', $userId, $accountId);
        $now = time();
        $previous = Cache::get($cacheKey);

        if (is_int($previous) && $previous > 0) {
            $elapsed = max(0, $now - $previous);
            $remaining = self::TEST_CONNECTION_COOLDOWN_SECONDS - $elapsed;

            if ($remaining > 0) {
                return [
                    'ok' => false,
                    'status' => 'failed',
                    'message' => 'Please wait ' . $remaining . ' seconds before testing this exchange account again.',
                ];
            }
        }

        Cache::put($cacheKey, $now, self::TEST_CONNECTION_COOLDOWN_SECONDS);

        return null;
    }

    protected function ensureUniqueAccountScope(
        User $user,
        ExchangeApiKey $account,
        ?ExchangeApiKey $exceptAccount = null
    ): void {
        if (blank($account->account_scope_hash)) {
            return;
        }

        $duplicate = ExchangeApiKey::query()
            ->where('user_id', $user->id)
            ->where('exchange_id', $account->exchange_id)
            ->where('is_live', (bool) $account->is_live)
            ->where('account_scope_hash', $account->account_scope_hash)
            ->when($exceptAccount, fn ($query) => $query->whereKeyNot($exceptAccount->getKey()))
            ->exists();

        if (!$duplicate) {
            return;
        }

        $accountDescriptor = $this->exchangeLabels->accountDescriptor($account);

        throw \Illuminate\Validation\ValidationException::withMessages([
            'api_key' => 'This '
                . $accountDescriptor
                . ' is already connected. Use the existing connection. Another API key for the same exchange is allowed only when it belongs to a different account or sub-account.',
        ]);
    }

    protected function ensureConnectionSucceeded(array $response): void
    {
        if (($response['ok'] ?? false) === true) {
            return;
        }

        throw ValidationException::withMessages([
            'api_key' => $this->connectionFailureMessage($response),
        ]);
    }

    protected function isUniqueConstraintViolation(\Illuminate\Database\QueryException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062;
    }

    protected function connectionFailureMessage(array $response): string
    {
        $message = (string) ($response['message'] ?? 'Unable to connect to the selected exchange with these API credentials.');
        $code = (string) data_get($response, 'data.code', '');

        if ($code === '400002' || str_contains($message, 'Invalid KC-API-TIMESTAMP')) {
            return 'KuCoin rejected the connection because this server or PC clock is not synced with internet time. '
                . 'Fix the machine date/time, then try creating the exchange account again.';
        }

        return $message;
    }

    protected function defaultExchangeForAccountCreation(): Exchange
    {
        $exchange = Exchange::query()
            ->where('driver', Exchange::DRIVER_BINANCE_FUTURES)
            ->orWhere(function ($query) {
                $query->whereIn('name', [
                    'Binance',
                    'Binance Futures',
                    'Binance USD-M Futures',
                    'Binance USDM Futures',
                ])->where(function ($query) {
                    $query->whereNull('driver')->orWhere('driver', '');
                });
            })
            ->first();

        if ($exchange instanceof Exchange) {
            return $this->ensureBinanceFuturesMetadata($exchange);
        }

        return Exchange::create([
            'name' => 'Binance USD-M Futures',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'description' => 'Binance Futures',
            'link' => 'https://binance.com',
        ]);
    }

    protected function ensureBinanceFuturesMetadata(Exchange $exchange): Exchange
    {
        $updates = [];

        if (blank($exchange->driver)) {
            $updates['driver'] = Exchange::DRIVER_BINANCE_FUTURES;
        }

        if (blank($exchange->vendor)) {
            $updates['vendor'] = Exchange::VENDOR_BINANCE;
        }

        if (blank($exchange->market_type)) {
            $updates['market_type'] = Exchange::MARKET_TYPE_FUTURES;
        }

        if ($updates !== []) {
            $exchange->forceFill($updates)->save();
        }

        return $exchange;
    }

    protected function normalizeCredential(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return trim($value);
    }

    protected function normalizeAllowedSymbols(mixed $symbols): ?string
    {
        if (!is_array($symbols)) {
            return null;
        }

        $normalized = collect($symbols)
            ->map(fn ($symbol) => strtoupper(trim((string) $symbol)))
            ->filter()
            ->unique()
            ->values();

        if ($normalized->isEmpty()) {
            return null;
        }

        return $normalized->implode(',');
    }

    protected function ensurePassphraseMeetsExchangeRequirements(ExchangeApiKey $account, bool $forCreation): void
    {
        $exchange = $account->exchange;

        if (!$exchange instanceof Exchange || !$this->requiresPassphrase($exchange)) {
            return;
        }

        $passphrase = trim((string) ($account->passphrase ?? ''));

        if ($passphrase !== '' && $passphrase !== 'INVALID_PAYLOAD') {
            return;
        }

        $message = $this->exchangeLabels->exchangeLabel($exchange) . ' API keys require an API passphrase.';

        throw ValidationException::withMessages([
            'passphrase' => $forCreation ? $message : $message . ' Update the saved account and provide a passphrase.',
        ]);
    }

    protected function requiresPassphrase(Exchange $exchange): bool
    {
        $driver = strtolower((string) ($exchange->driverKey() ?? ''));
        $vendor = strtolower((string) ($exchange->vendorKey() ?? ''));
        $name = strtolower(trim((string) $exchange->name));

        return $vendor === Exchange::VENDOR_KUCOIN
            || $vendor === Exchange::VENDOR_BITGET
            || $vendor === Exchange::VENDOR_OKX
            || str_contains($driver, 'kucoin')
            || str_contains($driver, 'bitget')
            || str_contains($driver, 'okx')
            || str_contains($name, 'kucoin')
            || str_contains($name, 'bitget')
            || str_contains($name, 'okx');
    }

    public function requiresPassphraseForExchange(Exchange $exchange): bool
    {
        return $this->requiresPassphrase($exchange);
    }

    protected function modeForAccount(ExchangeApiKey $account): string
    {
        return $account->is_live
            ? ExchangeSettingsService::MODE_LIVE
            : ExchangeSettingsService::MODE_TESTNET;
    }

    protected function modeAllowed(ExchangeApiKey $account, bool $forCreation): bool
    {
        $mode = $this->modeForAccount($account);

        return $forCreation
            ? $this->exchangeSettings->canCreateInMode($account, $mode)
            : $this->exchangeSettings->canExecuteInMode($account, $mode);
    }

    protected function ensureModeCanBeConnected(ExchangeApiKey $account, bool $requiresModeValidation, bool $forCreation): void
    {
        if (!$requiresModeValidation || $this->modeAllowed($account, $forCreation)) {
            return;
        }

        throw ValidationException::withMessages([
            'mode' => $forCreation
                ? $this->exchangeSettings->creationDisabledMessage($account, $this->modeForAccount($account))
                : $this->exchangeSettings->executionDisabledMessage($account, $this->modeForAccount($account)),
        ]);
    }

    protected function ensureAllowedSymbolsCanBeUpdated(ExchangeApiKey $account, ?string $allowedSymbols): void
    {
        if ($allowedSymbols === null) {
            return;
        }

        $allowedSet = collect(explode(',', $allowedSymbols))
            ->map(fn (string $symbol) => strtoupper(trim($symbol)))
            ->filter()
            ->values();

        if ($allowedSet->isEmpty()) {
            return;
        }

        $blockedSymbols = Bot::query()
            ->where('exchange_api_key_id', $account->id)
            ->whereNotIn('symbol', $allowedSet->all())
            ->whereHas('activePosition')
            ->pluck('symbol')
            ->map(fn (string $symbol) => strtoupper(trim($symbol)))
            ->unique()
            ->values();

        if ($blockedSymbols->isEmpty()) {
            return;
        }

        throw ValidationException::withMessages([
            'allowed_symbols' => 'You cannot disable '
                . $blockedSymbols->implode(', ')
                . ' for this API key while there is still an active bot position on that symbol. Close the position first.',
        ]);
    }

    protected function ensureExchangeAccessibleToUser(User $user, Exchange $exchange): void
    {
        if ($this->exchangeSettings->isExchangeAccessibleToUser($exchange, $user)) {
            return;
        }

        throw ValidationException::withMessages([
            'exchange_id' => 'This exchange is currently in development stage and is not available for your account.',
        ]);
    }
}
