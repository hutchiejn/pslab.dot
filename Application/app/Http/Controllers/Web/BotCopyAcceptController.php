<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\TradingBots\BotCopyAcceptService;
use App\Services\TradingBots\BotPlanAccessService;
use App\Services\TradingBots\BotShareService;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\BotTermsAcceptance;
use App\Services\TradingBots\SymbolService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BotCopyAcceptController extends Controller
{
    public function show(
        string $shareCode,
        BotShareService $shareService,
        ExchangeSettingsService $exchangeSettingsService,
        SymbolService $symbolService,
        BotSettingsService $settings
    ) {
        try {
            $share = $shareService->validateShareCode($shareCode);
        } catch (ValidationException $e) {
            return view('copy-trade.invalid', [
                'error' => collect($e->errors())->flatten()->first(),
            ]);
        }

        $parentBot = $share->parentBot;
        $user = authUser();
        $accounts = collect();
        $inviteRecipientMismatch = $user
            ? !$shareService->recipientMatches($share, $user)
            : false;

        if ($user && !$inviteRecipientMismatch) {
            $planAccess = app(BotPlanAccessService::class);
            $accounts = ExchangeApiKey::with('exchange')
                ->where('user_id', $user->id)
                ->get()
                ->filter(function (ExchangeApiKey $account) use ($user, $exchangeSettingsService, $planAccess, $parentBot) {
                    return $account->exchange
                        && $planAccess->allowsExchangeForUser($user, (int) $account->exchange_id)
                        && $exchangeSettingsService->isExchangeAccessibleToUser($account->exchange, $user)
                        && $account->allowsSymbol($parentBot->symbol);
                })
                ->values();
        }

        $symbolOptions = $symbolService->enabledOptions();
        $symbolEnabled = $symbolOptions->pluck('value')->contains(strtoupper($parentBot->symbol));
        $planAccess = app(BotPlanAccessService::class);
        $planMaxFixedInvestment = $user ? $planAccess->marginLimitForUser($user) : null;
        $adminMaxFixedInvestment = $settings->float('max_fixed_investment');
        $effectiveMaxFixedInvestment = !is_null($planMaxFixedInvestment)
            ? ($adminMaxFixedInvestment > 0 ? min($planMaxFixedInvestment, $adminMaxFixedInvestment) : $planMaxFixedInvestment)
            : $adminMaxFixedInvestment;
        $maxExchangeTargets = $user
            ? $planAccess->maxExchangeTargetsForCopier($user, $parentBot)
            : 1;
        $maxLeverage = $settings->int('max_leverage');
        $minCopierMargin = $settings->float('min_copier_margin');

        return view('copy-trade.accept', compact(
            'share',
            'parentBot',
            'accounts',
            'inviteRecipientMismatch',
            'symbolEnabled',
            'planMaxFixedInvestment',
            'adminMaxFixedInvestment',
            'effectiveMaxFixedInvestment',
            'maxExchangeTargets',
            'maxLeverage',
            'minCopierMargin'
        ));
    }

    public function accept(
        Request $request,
        string $shareCode,
        BotCopyAcceptService $acceptService
    ) {
        $user = authUser();

        if (!$user) {
            return redirect()->route('login');
        }

        if ($request->wantsJson()) {
            if (!$user->isSubscribed() || !$user->subscription->isActive()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'An active subscription is required to copy trades.',
                ], 422);
            }
        } elseif ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $termsAcceptance = BotTermsAcceptance::capture($request);
        $data = $request->validate([
            'exchange_api_key_id' => ['required', 'integer', 'exists:exchange_api_keys,id'],
            'additional_exchange_api_key_ids' => ['nullable', 'array'],
            'additional_exchange_api_key_ids.*' => ['integer', 'distinct', 'exists:exchange_api_keys,id'],
            'name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'symbol_filter' => ['nullable', 'array', 'max:100'],
            'symbol_filter.*' => ['required', 'string', 'max:30', 'distinct'],
            'investment_type' => ['nullable', 'in:Fixed,Compounding'],
            'compounding_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'investment_value' => ['nullable', 'numeric', 'min:0.01'],
            'leverage' => ['nullable', 'integer', 'min:1', 'max:125'],
            'execution_target_configs' => ['nullable', 'array'],
            'execution_target_configs.*' => ['required', 'array'],
            'execution_target_configs.*.investment_type' => ['required', 'in:Fixed,Compounding'],
            'execution_target_configs.*.compounding_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'execution_target_configs.*.investment_value' => ['required', 'numeric', 'min:0.01'],
            'execution_target_configs.*.leverage' => ['required', 'integer', 'min:1', 'max:125'],
        ]);

        $data['exchange_api_key_ids'] = array_merge(
            [(int) $data['exchange_api_key_id']],
            array_map('intval', $data['additional_exchange_api_key_ids'] ?? [])
        );

        try {
            $bot = $acceptService->acceptShare($user, $shareCode, $data, $termsAcceptance);

            $message = 'You are now copying this bot.';

            if ($request->wantsJson()) {
                return response()->json([
                    'status' => 'success',
                    'message' => $message,
                    'redirect' => route('user.bots.index'),
                ]);
            }

            toastr()->success($message);
            return redirect()->route('user.bots.index');
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first();

            if ($request->wantsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $message ?: 'Unable to copy this bot.',
                ], 422);
            }

            toastr()->error($message ?: 'Unable to copy this bot.');

            return back()
                ->withInput()
                ->with('error', $message);
        }
    }

    protected function subscriptionRedirect()
    {
        $user = authUser();

        if ($user->isSubscribed() && $user->subscription->isActive()) {
            return null;
        }

        toastr()->error('An active subscription is required to copy trades.');

        return redirect()->route('pricing');
    }
}
