<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Models\Symbol;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\BotPlanAccessService;
use App\Services\TradingBots\ExchangeAccountService;
use App\Services\TradingBots\SymbolService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExchangeAccountController extends Controller
{
    public function index(ExchangeAccountService $exchangeAccountService)
    {
        // Check if bot pages should be restricted to specific email
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $user = authUser();
        $accounts = $exchangeAccountService->listForUser($user);

        return view('user.exchange-accounts.index', compact('accounts', 'user'));
    }

    public function create(
        ExchangeAccountService $exchangeAccountService,
        SymbolService $symbolService,
        BotSettingsService $botSettingsService,
        ExchangeSettingsService $exchangeSettingsService,
        BotPlanAccessService $botPlanAccessService
    ) {
        // Check if bot pages should be restricted to specific email
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $user = authUser();
        $viewData = $this->formViewData(
            $user,
            $exchangeAccountService,
            $symbolService,
            $botSettingsService,
            $exchangeSettingsService
        );
        $creatableExchangeIds = $this->creatableExchangeIdsForUser(
            $user,
            $exchangeSettingsService,
            $botPlanAccessService
        );
        $viewData['creatableExchanges'] = $viewData['exchanges']
            ->filter(fn (Exchange $exchange) => in_array((int) $exchange->id, $creatableExchangeIds, true))
            ->values();

        return view('user.exchange-accounts.create', array_merge($viewData, compact('user')));
    }

    public function store(
        Request $request,
        ExchangeAccountService $exchangeAccountService,
        SymbolService $symbolService,
        ExchangeSettingsService $exchangeSettingsService,
        BotPlanAccessService $botPlanAccessService
    )
    {
        // Check if bot pages should be restricted to specific email
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $user = authUser();
        $accessibleExchangeIds = $this->creatableExchangeIdsForUser($user, $exchangeSettingsService, $botPlanAccessService);

        $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'exchange_id' => ['required', 'integer', Rule::in($accessibleExchangeIds)],
            'mode' => ['required', 'in:testnet,live'],
            'api_key' => ['required', 'string', 'max:500'],
            'api_secret' => ['required', 'string', 'max:500'],
            'passphrase' => ['nullable', 'string', 'max:500'],
            'allowed_symbols' => [
                'nullable',
                'array',
                $this->allowedSymbolsBelongToExchangeRule((int) $request->input('exchange_id')),
            ],
            'allowed_symbols.*' => ['string', Rule::in($symbolService->enabledNames())],
        ]);

        $exchangeAccountService->createForUser($user, $request->only([
            'name',
            'description',
            'exchange_id',
            'mode',
            'api_key',
            'api_secret',
            'passphrase',
            'allowed_symbols',
        ]));

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Exchange API Key saved.',
            ]);
        }

        toastr()->success('Exchange API Key saved.');

        return redirect()->route('user.exchange-accounts.index');
    }

    public function edit(
        ExchangeApiKey $exchangeApiKey,
        ExchangeAccountService $exchangeAccountService,
        SymbolService $symbolService,
        BotSettingsService $botSettingsService,
        ExchangeSettingsService $exchangeSettingsService
    ) {
        // Check if bot pages should be restricted to specific email
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $user = authUser();
        abort_unless((int) $exchangeApiKey->user_id === (int) $user->id, 404);
        $this->abortIfExchangeUnavailableForUser($exchangeApiKey, $user, $exchangeSettingsService);
        $viewData = $this->formViewData(
            $user,
            $exchangeAccountService,
            $symbolService,
            $botSettingsService,
            $exchangeSettingsService
        );

        return view('user.exchange-accounts.create', array_merge(
            $viewData,
            compact('user', 'exchangeApiKey')
        ));
    }

    public function update(
        Request $request,
        ExchangeApiKey $exchangeApiKey,
        ExchangeAccountService $exchangeAccountService,
        SymbolService $symbolService,
        ExchangeSettingsService $exchangeSettingsService
    )
    {
        // Check if bot pages should be restricted to specific email
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        abort_unless((int) $exchangeApiKey->user_id === (int) authUser()->id, 404);
        $user = authUser();
        $this->abortIfExchangeUnavailableForUser($exchangeApiKey, $user, $exchangeSettingsService);
        $accessibleExchangeIds = $this->accessibleExchangeIdsForUser($user, $exchangeSettingsService);

        $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'exchange_id' => ['required', 'integer', Rule::in($accessibleExchangeIds)],
            'mode' => ['required', 'in:testnet,live'],
            'api_key' => ['nullable', 'string', 'max:500', 'required_with:api_secret'],
            'api_secret' => ['nullable', 'string', 'max:500', 'required_with:api_key'],
            'passphrase' => ['nullable', 'string', 'max:500'],
            'allowed_symbols' => [
                'nullable',
                'array',
                $this->allowedSymbolsBelongToExchangeRule((int) $request->input('exchange_id')),
            ],
            'allowed_symbols.*' => ['string', Rule::in($symbolService->enabledNames())],
        ]);

        $exchangeAccountService->updateForUser($user, $exchangeApiKey, $request->only([
            'name',
            'description',
            'exchange_id',
            'mode',
            'api_key',
            'api_secret',
            'passphrase',
            'allowed_symbols',
        ]));

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Exchange API Key updated.',
            ]);
        }

        toastr()->success('Exchange API Key updated.');

        return redirect()->route('user.exchange-accounts.index');
    }

    public function test(
        Request $request,
        ExchangeApiKey $exchangeApiKey,
        ExchangeAccountService $exchangeAccountService,
        ExchangeSettingsService $exchangeSettingsService
    )
    {
        // Check if bot pages should be restricted to specific email
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        abort_unless((int) $exchangeApiKey->user_id === (int) authUser()->id, 404);
        $this->abortIfExchangeUnavailableForUser($exchangeApiKey, authUser(), $exchangeSettingsService);

        $response = $exchangeAccountService->test($exchangeApiKey);

        if ($request->wantsJson()) {
            return response()->json([
                'status' => ($response['ok'] ?? false) ? 'success' : 'error',
                'message' => ($response['ok'] ?? false) ? 'Connection verified.' : ($response['message'] ?? 'Connection failed.'),
            ]);
        }

        if ($response['ok'] ?? false) {
            toastr()->success('Connection verified.');
        } else {
            toastr()->error($response['message'] ?? 'Connection failed.');
        }

        return back();
    }

    public function destroy(
        Request $request,
        $exchangeApiKey,
        ExchangeAccountService $exchangeAccountService
    )
    {
        // Check if bot pages should be restricted to specific email
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $redirect = route('user.exchange-accounts.index');

        if (!$exchangeAccountService->deleteForUser(authUser(), (int) $exchangeApiKey)) {
            if ($request->wantsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'This exchange API key is used by one or more bots.',
                ]);
            }

            toastr()->error('This exchange API key is used by one or more bots.');

            return redirect($redirect);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Exchange API key deleted.',
                'redirect' => $redirect,
            ]);
        }

        toastr()->success('Exchange API key deleted.');

        return redirect($redirect);
    }

    protected function subscriptionRedirect()
    {
        $user = authUser();

        if ($user->isSubscribed() && $user->subscription->isActive()) {
            return null;
        }

        toastr()->error('An active subscription is required to use trading bots.');

        return redirect()->route('pricing');
    }

    protected function exchangeModeOptions($exchanges, ExchangeSettingsService $exchangeSettingsService): array
    {
        return $exchanges->mapWithKeys(function ($exchange) use ($exchangeSettingsService) {
            return [
                (string) $exchange->id => collect($exchangeSettingsService->availableCreationModesForExchange($exchange))
                    ->map(fn (string $mode) => [
                        'value' => $mode,
                        'label' => $exchangeSettingsService->modeLabelForExchange($exchange, $mode),
                    ])
                    ->values()
                    ->all(),
            ];
        })->all();
    }

    protected function formViewData(
        $user,
        ExchangeAccountService $exchangeAccountService,
        SymbolService $symbolService,
        BotSettingsService $botSettingsService,
        ExchangeSettingsService $exchangeSettingsService
    ): array {
        $exchanges = Exchange::query()
            ->selectable()
            ->where('is_visible', true)
            ->get()
            ->filter(fn (Exchange $exchange) => $exchangeSettingsService->isExchangeAccessibleToUser($exchange, $user))
            ->values();
        $symbolOptions = $symbolService->enabledOptions();

        return [
            'exchanges' => $exchanges,
            'enabledSymbols' => $symbolOptions->pluck('value')->all(),
            'symbolOptions' => $symbolOptions,
            'exchangeModeOptions' => $this->exchangeModeOptions($exchanges, $exchangeSettingsService),
            'passphraseRequiredExchangeIds' => $exchanges
                ->filter(fn (Exchange $exchange) => $exchangeAccountService->requiresPassphraseForExchange($exchange))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all(),
            'exchangeApiKeyWhitelistText' => implode(', ', $botSettingsService->exchangeApiKeyWhitelistIps()),
        ];
    }

    protected function accessibleExchangeIdsForUser($user, ExchangeSettingsService $exchangeSettingsService): array
    {
        return Exchange::query()
            ->selectable()
            ->where('is_visible', true)
            ->get()
            ->filter(fn (Exchange $exchange) => $exchangeSettingsService->isExchangeAccessibleToUser($exchange, $user))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    protected function creatableExchangeIdsForUser(
        $user,
        ExchangeSettingsService $exchangeSettingsService,
        BotPlanAccessService $botPlanAccessService
    ): array {
        $accessibleExchangeIds = $this->accessibleExchangeIdsForUser($user, $exchangeSettingsService);

        return array_values(array_filter(
            $accessibleExchangeIds,
            fn (int $exchangeId) => $botPlanAccessService->allowsExchangeForUser($user, $exchangeId)
        ));
    }

    protected function abortIfExchangeUnavailableForUser(
        ExchangeApiKey $exchangeApiKey,
        $user,
        ExchangeSettingsService $exchangeSettingsService
    ): void {
        $exchangeApiKey->loadMissing('exchange');

        if (
            !$exchangeApiKey->exchange
            || !$exchangeSettingsService->isExchangeAccessibleToUser($exchangeApiKey->exchange, $user)
        ) {
            abort(404);
        }
    }

    protected function allowedSymbolsBelongToExchangeRule(int $exchangeId): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($exchangeId): void {
            if (!is_array($value) || $value === [] || $exchangeId <= 0) {
                return;
            }

            $requestedSymbols = collect($value)
                ->map(fn ($symbol) => strtoupper(trim((string) $symbol)))
                ->filter()
                ->unique()
                ->values();

            if ($requestedSymbols->isEmpty()) {
                return;
            }

            $exchangeSymbols = Symbol::query()
                ->where('exchange_id', $exchangeId)
                ->where('is_enabled', true)
                ->get(['name', 'symbol'])
                ->flatMap(fn (Symbol $symbol) => [$symbol->name, $symbol->getAttribute('symbol')])
                ->map(fn ($symbol) => strtoupper(trim((string) $symbol)))
                ->filter()
                ->unique()
                ->values();

            $invalidSymbols = $requestedSymbols->diff($exchangeSymbols);

            if ($invalidSymbols->isNotEmpty()) {
                $fail('Allowed symbols must be enabled for the selected exchange.');
            }
        };
    }
}
