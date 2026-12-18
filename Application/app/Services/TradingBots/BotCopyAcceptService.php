<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotShare;
use App\Models\BotHistory;
use App\Models\BotInitialMarginHistory;
use App\Models\BotLeverageHistory;
use App\Models\BotOrderSizeHistory;
use App\Models\ExchangeApiKey;
use App\Models\User;
use App\Notifications\BotCopyStarted;
use App\Services\Exchanges\ExchangeCapabilityService;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeOrderRulesService;
use App\Services\Exchanges\ExchangeSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BotCopyAcceptService
{
    private ExchangeCapabilityService $exchangeCapabilities;
    private ExchangeOrderRulesService $orderRules;
    private BotPlanAccessService $planAccess;
    private BotMarginModeService $marginModes;
    private BotExecutionTargetService $executionTargets;

    public function __construct(
        private BotShareService $shareService,
        private BotWebhookTokenService $webhookTokens,
        private BotActivationService $activationService,
        private ExchangeManager $exchangeManager,
        private ExchangeSettingsService $exchangeSettings,
        private BotSymbolReservationService $symbolReservations,
        private BotSettingsService $settings,
        ?BotMarginModeService $marginModes = null,
        ?BotPlanAccessService $planAccess = null,
        ?ExchangeCapabilityService $exchangeCapabilities = null,
        ?ExchangeOrderRulesService $orderRules = null,
        ?BotExecutionTargetService $executionTargets = null
    ) {
        $this->planAccess = $planAccess ?? new BotPlanAccessService();
        $this->exchangeCapabilities = $exchangeCapabilities ?? new ExchangeCapabilityService();
        $this->orderRules = $orderRules ?? new ExchangeOrderRulesService($this->exchangeCapabilities);
        $this->marginModes = $marginModes ?? new BotMarginModeService($this->exchangeManager, $this->exchangeCapabilities);
        $this->executionTargets = $executionTargets ?? app(BotExecutionTargetService::class);
    }

    public function acceptShare(User $user, string $shareCode, array $data, ?BotTermsAcceptance $termsAcceptance = null): Bot
    {
        $share = $this->shareService->validateShareCode($shareCode);
        $this->shareService->assertRecipientCanAccept($share, $user);

        $parentBot = $share->parentBot;
        $data['symbol_filter'] = app(BotCoinSelectionService::class)
            ->validateCopierSelection($parentBot, $data['symbol_filter'] ?? [$parentBot->symbol]);
        $parentIsSpot = $this->exchangeCapabilities->isSpotBot($parentBot);

        $this->ensureSubscribed($user);

        if ($share->source === BotShareService::SOURCE_MARKETPLACE) {
            $this->planAccess->assertPublicBotAccessAllowed($user, $parentBot);
        }

        $this->planAccess->assertCanRunAdditionalBot($user);

        $ids = collect($data['exchange_api_key_ids'] ?? [$data['exchange_api_key_id'] ?? null])
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->values();
        $byId = ExchangeApiKey::query()->with('exchange')->whereIn('id', $ids->unique())->get()->keyBy('id');
        $accounts = $ids->map(fn (int $id) => $byId->get($id));

        if ($accounts->contains(null)) {
            throw ValidationException::withMessages([
                'exchange_api_key_ids' => 'One or more selected execution exchange accounts are invalid.',
            ]);
        }

        $this->planAccess->assertExecutionTargetAccounts($user, $accounts, $parentBot);
        $this->executionTargets->assertCompatibleSet($accounts);
        $account = $accounts->first();
        $targetConfigurations = $this->executionTargets->resolveInvestmentConfigurations(
            $accounts,
            $data,
            (int) $parentBot->leverage
        );

        foreach ($accounts as $targetAccount) {
            if ($targetAccount->exchange
                && !$this->exchangeSettings->isExchangeAccessibleToUser($targetAccount->exchange, $user)
            ) {
                throw ValidationException::withMessages([
                    'exchange_api_key_ids' => 'One or more selected exchanges are not available for your account.',
                ]);
            }

            $mode = $targetAccount->is_live
                ? ExchangeSettingsService::MODE_LIVE
                : ExchangeSettingsService::MODE_TESTNET;
            if (!$this->exchangeSettings->canCreateInMode($targetAccount, $mode)) {
                throw ValidationException::withMessages([
                    'exchange_api_key_ids' => $this->exchangeSettings->creationDisabledMessage($targetAccount, $mode),
                ]);
            }

            if (!$targetAccount->allowsSymbol($parentBot->symbol)) {
                throw ValidationException::withMessages([
                    'exchange_api_key_ids' => strtoupper($parentBot->symbol)
                        . ' is not enabled for one or more selected Exchange API accounts.',
                ]);
            }

            $this->symbolReservations->assertSymbolAvailable(
                $user,
                $targetAccount,
                $parentBot->symbol,
                null,
                true,
            );
        }

        $isSpot = $this->exchangeCapabilities->isSpotAccount($account);

        // Destination Spot copies do not inherit Futures margin mode.
        // A Spot parent is still restricted to a Spot destination because
        // Spot-to-Futures behavior is outside the current compatibility scope.
        if ($parentIsSpot && !$isSpot) {
            throw ValidationException::withMessages([
                'exchange_api_key_id' => 'Choose a Spot exchange account to copy this bot.',
            ]);
        }

        if (!$parentIsSpot && !$isSpot && !$parentBot->hasReviewedMarginMode()) {
            throw ValidationException::withMessages([
                'share' => $this->marginModes->legacyReviewMessage(),
            ]);
        }

        $primaryInvestment = $targetConfigurations[(int) $account->id];
        $leverage = $primaryInvestment['leverage'];
        $marginValue = $primaryInvestment['investment_value'];
        $orderSize = $primaryInvestment['order_size'];

        $botSettings = app(BotSettingsService::class);
        $minCopierMargin = $botSettings->float('min_copier_margin');
        $maxMargin = $botSettings->float('max_fixed_investment');
        foreach ($targetConfigurations as $investment) {
            $margin = (float) $investment['investment_value'];
            if ($margin + 0.00000001 < $minCopierMargin) {
                throw ValidationException::withMessages([
                    'investment_value' => 'Minimum copier margin is ' . number_format($minCopierMargin, 2, '.', ',') . ' USDT.',
                ]);
            }
            if ($maxMargin > 0 && $margin > $maxMargin + 0.00000001) {
                throw ValidationException::withMessages([
                    'investment_value' => 'Copier margin exceeds the admin maximum of ' . number_format($maxMargin, 2, '.', ',') . ' USDT.',
                ]);
            }
            $this->planAccess->assertMarginWithinPlanLimit($user, $margin);
        }

        $creation = DB::transaction(function () use ($user, $share, $account, $accounts, $data, $leverage, $orderSize, $marginValue, $isSpot, $targetConfigurations, $termsAcceptance) {
         
            // Capacity/expiry/recipient checks are repeated while the share row
            // is locked so the final max_copiers slot cannot be oversubscribed.
            // COPY_ACCEPT_CAPACITY_LOCK_V1
            // Capacity/expiry/recipient checks are repeated while the share row
            // is locked so the final max_copiers slot cannot be oversubscribed.
            $lockedShare = $this->shareService->lockForAcceptance($share, $user);
            $lockedParentBot = Bot::query()
                ->whereKey($lockedShare->parent_bot_id)
                ->lockForUpdate()
                ->first();

            if (!$lockedParentBot || !$lockedParentBot->isActive()) {
                throw ValidationException::withMessages([
                    'share_code' => 'The parent bot is not active. Copy trading is not available.',
                ]);
            }

            $this->planAccess->assertExecutionTargetAccounts($user, $accounts, $lockedParentBot);

            $bot = Bot::create([
                ...($termsAcceptance?->attributes() ?? []),
                'user_id' => $user->id,
                'exchange_api_key_id' => $account->id,
                'parent_bot_id' => $lockedParentBot->id,
                'is_child_bot' => true,
                'share_id' => $lockedShare->id,
                'hash' => $this->newHash(),
                'symbol' => $lockedParentBot->symbol,
                'name' => $data['name'] ?? 'Copy: ' . $lockedParentBot->name,
                'description' => $data['description'] ?? ('Copy of ' . $lockedParentBot->name),
                'bot_type' => $isSpot ? 'oneway' : $lockedParentBot->bot_type,
                'investment_type' => $targetConfigurations[(int) $account->id]['investment_type'],
                'compounding_percentage' => $targetConfigurations[(int) $account->id]['compounding_percentage'],
                'order_size' => $orderSize,
                'leverage' => $leverage,
                'margin_mode' => $isSpot ? null : $lockedParentBot->normalizedMarginMode(),
                'total_trades' => 0,
                'total_wins' => 0,
                'total_losses' => 0,
                'cumulative_pnl' => 0,
                'webhook_id' => null,
                'webhook_url' => $this->webhookTokens->issuePrimaryToken(),
                'status' => 0,
                'is_live' => $account->is_live,
                'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_VERIFIED,
                'webhook_verified_at' => now(),
                'admin_activated_at' => null,
            ]);

            BotLeverageHistory::create(['bot_id' => $bot->id, 'leverage' => $leverage]);
            BotOrderSizeHistory::create(['bot_id' => $bot->id, 'amount' => $orderSize]);
            BotInitialMarginHistory::create([
                'bot_id' => $bot->id,
                'amount' => $marginValue,
            ]);
            $this->executionTargets->createForBot($bot, $accounts, $targetConfigurations);

            BotCopier::create([
                'share_id' => $share->id,
                'parent_bot_id' => $lockedParentBot->id,
                'child_bot_id' => $bot->id,
                'copier_user_id' => $user->id,
                'status' => 'active',
                'initial_margin' => $marginValue,
                'symbol_filter' => $data['symbol_filter'] ?: null,
                'total_copied_pnl' => 0,
                'started_at' => now(),
            ]);

            BotHistory::create([
                'bot_id' => $bot->id,
                'type' => 'status',
                'name' => 'copy_started',
                'description' => 'Bot started copying ' . $lockedParentBot->name,
                'pnl' => 0,
            ]);

            $lockedParentBot->increment('copier_count');

            return [
                'bot' => $bot,
                'parent_bot' => $lockedParentBot->fresh(),
            ];
        });

        /** @var Bot $bot */
        $bot = $creation['bot'];
        /** @var Bot $parentBot */
        $parentBot = $creation['parent_bot'];

        try {
            $parentBot->user?->notify(new BotCopyStarted($bot, $parentBot, $user, 'owner'));
            $user->notify(new BotCopyStarted($bot, $parentBot, $user, 'copier'));
        } catch (\Throwable $e) {
            // notification failure should not block bot creation
        }

        try {
            $this->activationService->activate($bot);
        } catch (ValidationException $e) {
            $copier = BotCopier::query()
                ->where('child_bot_id', $bot->id)
                ->latest('id')
                ->first();

            if ($copier && $copier->status === 'active') {
                $copier->update([
                    'status' => 'paused',
                    'stopped_at' => now(),
                ]);
            }
        }

        return $bot;
    }

    public function resolveLeverage(Bot $parentBot, int $requestedLeverage): int
    {
        $parentLeverage = (int) $parentBot->leverage;

        return min($requestedLeverage, $parentLeverage);
    }

    protected function resolveOrderSize(ExchangeApiKey $account, float $investmentValue, int $leverage): float
    {
        $isSpot = $this->exchangeCapabilities->isSpotAccount($account);

        return $isSpot ? $investmentValue : $investmentValue * $leverage;
    }

    protected function ensureSubscribed(User $user): void
    {
        if (!$user->isSubscribed() || !$user->subscription->isActive()) {
            throw ValidationException::withMessages([
                'subscription' => 'An active subscription is required to copy trades.',
            ]);
        }
    }

    protected function newHash(): string
    {
        do {
            $hash = \Illuminate\Support\Str::random(15);
        } while (Bot::where('hash', $hash)->exists());

        return $hash;
    }
}
