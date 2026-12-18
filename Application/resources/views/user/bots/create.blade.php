@extends('user.layouts.app')

@php
    $isEdit = isset($bot);
    $title = $isEdit ? 'Edit Bot' : 'Create New Bot';
    $selectedAccount = old('exchange_api_key_id', $bot->exchange_api_key_id ?? optional($accounts->first())->id);
    $selectedSymbol = old('symbol', $bot->symbol ?? ($symbols[0] ?? 'BTCUSDT'));
    $selectedAccountModel = $accounts->firstWhere('id', (int) $selectedAccount) ?? $accounts->first();
    $isSelectedSpotAccount = $selectedAccountModel?->exchange?->isSpotMarket() ?? false;
    $sampleSymbol = $isSelectedSpotAccount ? $selectedSymbol : $selectedSymbol . '.P';
    $selectedBotType = old('bot_type', isset($bot) && isset($botTypeOptions[$bot->bot_type]) ? $bot->bot_type : array_key_first($botTypeOptions));
    $symbolOptions = collect($symbolOptions ?? collect($symbols)->map(fn ($symbol) => ['value' => $symbol, 'symbol' => $symbol]));
    $sampleWebhookUrl = $isEdit ? route('tradingview-bots.webhook', $bot->webhook_url) : url('api/v1/bot/webhook/{WEBHOOK_URL}');
    $sampleWebhookId = $isEdit ? $bot->webhook_id : '{WEBHOOK_ID}';
    $hasEnabledExchangePlatformsForBots = (bool) ($hasEnabledExchangePlatformsForBots ?? true);
    $hasEnabledExchangeForBots = (bool) ($hasEnabledExchangeForBots ?? true);
    $selectedMarginMode = old(
        'margin_mode',
        $isEdit
            ? ($bot->normalizedMarginMode() ?? '')
            : ($isSelectedSpotAccount ? '' : \App\Models\Bot::MARGIN_MODE_ISOLATED)
    );
    $marginModeEditState = $marginModeEditState ?? ['editable' => true, 'message' => null];
    $marginModeEditable = (bool) ($marginModeEditState['editable'] ?? true);
    $marginModeLockedMessage = (string) ($marginModeEditState['message'] ?? '');
    $isLegacyFuturesBot = $isEdit && !$isSelectedSpotAccount && !$bot->hasReviewedMarginMode();
    $botCreateBlockedByExchange = !$isEdit && (!$hasEnabledExchangePlatformsForBots || !$hasEnabledExchangeForBots);
    $botCreateBlockedByPlatform = !$isEdit && !$hasEnabledExchangePlatformsForBots;
    $disableCreationInputs = $accounts->isEmpty() || $botCreateBlockedByExchange;
    $sampleOpenAlert = json_encode([
        'alert_id' => 'manual-long-entry',
        'timestamp' => now()->toISOString(),
        'symbol' => $sampleSymbol,
        'message' => 'Action: Long Entry',
        'side' => 'buy',
        'webhook_id' => $sampleWebhookId,
    ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $sampleCloseAlert = json_encode([
        'alert_id' => 'manual-long-close',
        'timestamp' => now()->toISOString(),
        'symbol' => $sampleSymbol,
        'message' => 'Action: Long Exit',
        'side' => 'sell',
        'webhook_id' => $sampleWebhookId,
    ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $adminMaxFixedInvestment = isset($adminMaxFixedInvestment)
        ? (float) $adminMaxFixedInvestment
        : $botSettings->float('max_fixed_investment');
    $planMaxFixedInvestment = isset($planMaxFixedInvestment) && !is_null($planMaxFixedInvestment)
        ? (float) $planMaxFixedInvestment
        : null;
    $maxFixedInvestment = isset($effectiveMaxFixedInvestment)
        ? (float) $effectiveMaxFixedInvestment
        : $adminMaxFixedInvestment;
    $maxLeverage = $botSettings->int('max_leverage');
    $maxExchangeTargets = max(1, (int) ($maxExchangeTargets ?? 1));
    $targetModelsByAccount = $isEdit
        ? $bot->executionTargets->keyBy('exchange_api_key_id')
        : collect();
    // Always show membership from the bot's saved execution targets, not the
    // eligible-account picker (which may change as exchange availability changes).
    $editExchangeTargets = $isEdit
        ? $bot->executionTargets->sortBy(fn ($target) => [
            (int) $target->exchange_api_key_id !== (int) $bot->exchange_api_key_id,
            (int) $target->id,
        ])->values()
        : collect();
    $selectedTargetIds = $isEdit
        ? $targetModelsByAccount->keys()->map(fn ($id) => (int) $id)->all()
        : array_values(array_unique(array_merge(
            [(int) $selectedAccount],
            array_map('intval', old('additional_exchange_api_key_ids', []))
        )));
    $stepItems = [
        ['Exchanges', 'Accounts and symbol'],
        ['Strategy', 'Shared bot behavior'],
        ['Investment', 'Each exchange separately'],
        ['TradingView', 'One webhook'],
        ['Review', 'Confirm configuration'],
    ];
@endphp

@section('title', $title)
@section('back', route('user.bots.index'))

@section('content')
    <div class="bot-ui">
         <div class="bot-hero">
             <div>
                 <span class="bot-eyebrow"><i class="fas fa-bolt"></i> Automated Bot Setup</span>
                 <h5 class="mb-2">{{ $title }}</h5>
                 <p class="mb-0">{{ $isEdit ? 'Review the shared strategy and connected exchange configuration. Existing trading controls remain unchanged.' : 'Create one bot, select the exchange accounts it will trade on, and configure an independent investment for each account.' }}</p>
             </div>
            @if (!isset($exchangeAccessAllowed) || $exchangeAccessAllowed)
                <a href="{{ route('user.exchange-accounts.index') }}" class="btn btn-light btn-md">Manage Exchange API Keys</a>
            @endif
         </div>

        @if ($errors->any())
            <div class="alert alert-danger">
                <strong>Check the bot setup</strong>
                <ul class="mb-0 mt-2">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

         @if ($accounts->isEmpty())
             <div class="bot-callout bot-callout-warning mb-4">
                 <i class="fas fa-plug mt-1"></i>
                 <div>
                     <strong class="d-block mb-1">Connect Exchange API first</strong>
                     <span>Add and verify an Exchange API key before creating a bot.</span>
                    @if (!isset($exchangeAccessAllowed) || $exchangeAccessAllowed)
                        <a href="{{ route('user.exchange-accounts.create') }}" class="alert-link ms-1">Add exchange API key</a>
                    @endif
                 </div>
             </div>
         @endif

        @if ($botCreateBlockedByPlatform)
            <div class="bot-callout bot-callout-warning mb-4">
                <i class="fas fa-tools mt-1"></i>
                <div>
                    <strong class="d-block mb-1">Exchange platform support is coming soon</strong>
                    <span>Bot creation is temporarily under development because exchange platforms are currently disabled by admin settings. Please check back soon.</span>
                </div>
            </div>
        @endif

        @if (!empty($accountRetirementNotices) && count($accountRetirementNotices) > 0)
            @foreach ($accountRetirementNotices as $notice)
                <div class="bot-callout bot-callout-warning mb-3">
                    <i class="fas fa-triangle-exclamation mt-1"></i>
                    <div>
                        @if (($notice['state'] ?? '') === 'creation_blocked')
                            <strong class="d-block mb-1">{{ $notice['exchange_name'] }} is in retirement mode</strong>
                            <span>
                                New API keys and bots are disabled for this exchange.
                                @if (!is_null($notice['countdown_days']))
                                    Existing bots can run for {{ max(0, (int) $notice['countdown_days']) }} more day(s).
                                @endif
                            </span>
                        @elseif (($notice['state'] ?? '') === 'retired')
                            <strong class="d-block mb-1">{{ $notice['exchange_name'] }} is retired</strong>
                            <span>Trading execution is disabled for this exchange.</span>
                        @endif
                    </div>
                </div>
            @endforeach
        @endif

    <form id="botWizardForm" action="{{ $isEdit ? route('user.bots.update', $bot) : route('user.bots.store') }}"
            method="POST" novalidate
            data-bot-is-edit="{{ $isEdit ? 'true' : 'false' }}" data-wizard-build="phase34-allocation-edit-20261014"
            data-selected-symbol="{{ $selectedSymbol ?: 'BTCUSDT' }}"
            data-selected-margin-mode="{{ $selectedMarginMode }}"
            data-sample-webhook-id="{{ $sampleWebhookId }}"
            data-max-fixed-investment="{{ (float) $maxFixedInvestment }}"
            data-admin-max-fixed-investment="{{ (float) $adminMaxFixedInvestment }}"
            data-plan-max-fixed-investment="{{ is_null($planMaxFixedInvestment) ? '' : (float) $planMaxFixedInvestment }}"
            data-margin-mode-editable="{{ $marginModeEditable ? 'true' : 'false' }}"
            data-margin-mode-locked-message="{{ e($marginModeLockedMessage) }}"
            data-max-leverage="{{ (int) $maxLeverage }}">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <div class="bot-step-shell">
                @if ($isLegacyFuturesBot)
                    <div class="bot-callout bot-callout-warning mb-4">
                        <i class="fas fa-triangle-exclamation mt-1"></i>
                        <div>
                            <strong class="d-block mb-1">Legacy futures bot needs review</strong>
                            <span>This bot was created before margin mode was required. Choose isolated or cross and save this bot before it can place new futures trades again.</span>
                        </div>
                    </div>
                @endif

                @if ($isEdit && !$isSelectedSpotAccount && !$marginModeEditable && $marginModeLockedMessage !== '')
                    <div class="bot-callout bot-callout-warning mb-4">
                        <i class="fas fa-lock mt-1"></i>
                        <div>
                            <strong class="d-block mb-1">Margin mode is locked right now</strong>
                            <span>{{ $marginModeLockedMessage }}</span>
                        </div>
                    </div>
                @endif

                @unless($isEdit)
                    <div class="bot-creation-explainer mb-3" role="note">
                        <i class="fas fa-layer-group" aria-hidden="true"></i>
                        <div>
                            <strong>One bot, multiple exchange accounts</strong>
                            <p class="mb-0">One TradingView webhook sends the same bot signal to your selected accounts. Each exchange keeps its own position, investment settings, orders and trading outcome. Execution can succeed on one exchange and fail on another.</p>
                        </div>
                    </div>
                @endunless
                <div class="bot-panel bot-step-strip mb-4">
                    <div class="bot-step-nav p-3" aria-label="Bot setup steps">
                        @foreach ($stepItems as $index => $step)
                            <button type="button" class="bot-step-link {{ $index === 0 ? 'active' : '' }}"
                                data-step="{{ $index }}" data-title="{{ $step[0] }}" data-subtitle="{{ $step[1] }}"
                                aria-current="{{ $index === 0 ? 'step' : 'false' }}" aria-controls="botWizardPanel{{ $index }}">
                                <span>{{ $index + 1 }}</span>
                                <div>
                                    {{ $step[0] }}
                                    <small>{{ $step[1] }}</small>
                                </div>
                            </button>
                        @endforeach
                    </div>
                </div>

                <div class="bot-panel bot-wizard-panel">
                        <div class="bot-panel-header">
                            <div>
                                <h6 id="botStepTitle" class="bot-panel-title mb-1">Exchanges</h6>
                                <p id="botStepSubtitle" class="bot-panel-subtitle mb-0">Accounts and symbol</p>
                            </div>
                            <span id="botStepCounter" class="bot-badge bot-badge-neutral">Step 1 of 5</span>
                        </div>
                        <div class="px-4 pt-4">
                            <div class="bot-progress">
                                <div id="botProgressBar" class="bot-progress-bar"></div>
                            </div>
                        </div>

                        <div class="bot-panel-body">
                            <div class="bot-step-panel active" data-step-panel="0" id="botWizardPanel0">
                                <div class="row g-3">
                                    <div class="col-md-12">
                                        <label class="form-label bot-label">{{ $isEdit ? 'Primary Exchange Account (locked)' : 'First Exchange Account' }}</label>
                                        @unless($isEdit)
                                            <p class="bot-help mb-2">Choose the first account for symbol and market eligibility. This remains <strong>one logical bot</strong>; the other selected accounts are independent execution targets, not separate bots.</p>
                                        @endunless
                                        <select name="exchange_api_key_id" class="form-select form-select-md bot-rich-select" required {{ ($disableCreationInputs || $isEdit) ? 'disabled' : '' }}>
                                            @forelse ($accounts as $account)
                                                @php
                                                    $exchangeName = $account->exchange->name ?? 'Binance Futures';
                                                    $marketKind = $account->exchange?->isSpotMarket() ? 'spot' : 'futures';
                                                    $exchangeLogo = $account->exchange->logo_url ?? '';
                                                @endphp
                                                <option value="{{ $account->id }}"
                                                    data-exchange-id="{{ $account->exchange_id }}"
                                                    data-exchange-name="{{ $exchangeName }}"
                                                    data-logo-url="{{ $exchangeLogo }}"
                                                     data-market-kind="{{ $marketKind }}"
                                                     data-market-type="{{ $marketKind }}"
                                                     data-market-label="{{ $marketKind === 'spot' ? 'Spot' : 'Futures' }}"
                                                     data-environment="{{ $account->is_live ? 'live' : 'testnet' }}"
                                                     data-allowed-symbols="{{ implode(',', $account->allowedSymbols()) }}"
                                                    {{ (int) $selectedAccount === (int) $account->id ? 'selected' : '' }}>
                                                    {{ $account->name }} ({{ $account->exchange->name ?? 'Binance' }} - {{ $account->is_live ? 'Live' : 'Testnet' }})
                                                </option>
                                            @empty
                                                <option value="">No configured APIs found</option>
                                            @endforelse
                                        </select>
                                        @if ($isEdit)
                                            <input type="hidden" name="exchange_api_key_id" value="{{ $bot->exchange_api_key_id }}">
                                            @if ($editExchangeTargets->isNotEmpty())
                                                <section class="bot-saved-targets mt-3" data-edit-exchange-targets aria-labelledby="botSavedTargetsTitle">
                                                    <div class="bot-saved-targets-heading">
                                                        <div>
                                                            <h6 class="mb-1" id="botSavedTargetsTitle">Connected exchange accounts</h6>
                                                            <p class="bot-help mb-0">All {{ $editExchangeTargets->count() }} saved execution targets for this bot. This is a read-only account list.</p>
                                                        </div>
                                                        <span class="bot-allocation-account-pill" data-edit-target-count>{{ $editExchangeTargets->count() }} {{ $editExchangeTargets->count() === 1 ? 'account' : 'accounts' }}</span>
                                                    </div>
                                                    <div class="row g-2 bot-saved-targets-grid">
                                                        @foreach ($editExchangeTargets as $savedTarget)
                                                            @php
                                                                $savedAccount = $savedTarget->exchangeApiKey;
                                                                $savedExchange = $savedAccount?->exchange;
                                                                $savedIsPrimary = (int) $savedTarget->exchange_api_key_id === (int) $bot->exchange_api_key_id;
                                                            @endphp
                                                            <div class="col-md-6">
                                                                <div class="bot-saved-target h-100" data-edit-target-id="{{ $savedTarget->id }}" data-edit-target-primary="{{ $savedIsPrimary ? 'true' : 'false' }}">
                                                                    <div class="bot-saved-target-main">
                                                                        @if ($savedExchange?->logo_url)
                                                                            <img src="{{ $savedExchange->logo_url }}" class="bot-target-icon" width="24" height="24" alt="" loading="lazy">
                                                                        @else
                                                                            <i class="fas fa-building-columns bot-saved-target-fallback-icon" aria-hidden="true"></i>
                                                                        @endif
                                                                        <div class="bot-saved-target-identity">
                                                                            <strong>{{ $savedExchange?->displayLabel() ?? $savedExchange?->name ?? 'Exchange unavailable' }} — {{ $savedAccount?->name ?? ('Account #' . $savedTarget->exchange_api_key_id . ' unavailable') }}</strong>
                                                                            <small>{{ $savedExchange ? ($savedExchange->isSpotMarket() ? 'Spot' : 'Futures') : 'Market unavailable' }} <span aria-hidden="true">·</span> {{ $savedAccount ? ($savedAccount->is_live ? 'LIVE' : 'TESTNET / DEMO') : 'Account unavailable' }}</small>
                                                                        </div>
                                                                    </div>
                                                                    <div class="bot-saved-target-meta">
                                                                        <span class="bot-saved-target-role">{{ $savedIsPrimary ? 'Primary' : 'Additional' }}</span>
                                                                        <span class="bot-saved-target-status">{{ $savedTarget->enabled ? 'Enabled' : 'Disabled' }}</span>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                    <div class="bot-edit-membership-explainer mt-3" role="note">
                                                        <i class="fas fa-lock" aria-hidden="true"></i>
                                                        <div>
                                                            <strong>Why can't I add or remove an exchange here?</strong>
                                                            <p class="mb-0">An exchange target may have open positions, pending orders, copy-trade activity and linked performance history. Adding or removing accounts needs a separate, safely validated membership-change workflow. For now, the saved accounts and trading symbol stay locked; editing shared bot settings does not change trade destinations. Investment and leverage changes have their own independent safety gate.</p>
                                                        </div>
                                                    </div>
                                                </section>
                                            @else
                                                <div class="bot-help mt-2">This legacy bot has no saved execution-target rows. Its primary exchange remains locked.</div>
                                            @endif
                                        @elseif ($maxExchangeTargets > 1)
                                            <div class="mt-3" data-execution-target-picker data-max-targets="{{ $maxExchangeTargets }}">
                                                <label class="form-label bot-label">Other exchange accounts (optional)</label>
                                                <p class="bot-help mb-2">Select additional accounts for the same Spot/Futures market and LIVE or TESTNET/DEMO environment. Each account receives the bot's shared TradingView signals.</p>
                                                <div class="row g-2">
                                                    @foreach ($accounts as $account)
                                                        <div class="col-md-6">
                                                            <label class="bot-choice h-100">
                                                                 <input type="checkbox" name="additional_exchange_api_key_ids[]" value="{{ $account->id }}"
                                                                 data-market-type="{{ $account->exchange?->isSpotMarket() ? 'spot' : 'futures' }}"
                                                                 data-environment="{{ $account->is_live ? 'live' : 'testnet' }}"
                                                                 @checked(in_array((int) $account->id, array_map('intval', old('additional_exchange_api_key_ids', [])), true))>
                                                                <div>
                                                                    <strong class="bot-target-picker-title">
                                                                        @if ($account->exchange?->logo_url)
                                                                            <img src="{{ $account->exchange->logo_url }}" alt="" class="bot-target-icon" width="24" height="24" loading="lazy">
                                                                        @endif
                                                                        {{ $account->exchange->displayLabel() ?? $account->exchange->name ?? 'Exchange' }}
                                                                    </strong>
                                                                    <span>{{ $account->name }} · {{ $account->is_live ? 'LIVE' : 'TESTNET / DEMO' }} · {{ $account->exchange?->isSpotMarket() ? 'Spot' : 'Futures' }}</span>
                                                                    <span class="bot-help" data-execution-target-reason hidden></span>
                                                                </div>
                                                            </label>
                                                        </div>
                                                    @endforeach
                                                </div>
                                                <div class="bot-target-count mt-2" role="status" aria-live="polite"><strong><span data-execution-target-count>1</span> / {{ $maxExchangeTargets }}</strong> accounts selected. Investment and P&amp;L remain separate for each.</div>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="col-md-12">
                                        <label class="form-label bot-label">Trading Symbol</label>
                                        @if ($isEdit)
                                            <select name="symbol" class="form-select form-select-md bot-rich-select" required disabled aria-disabled="true">
                                                @forelse ($symbolOptions as $symbolOption)
                                                    <option value="{{ $symbolOption['value'] }}"
                                                        data-logo-url="{{ $symbolOption['logo_url'] ?? '' }}"
                                                        data-ranking="{{ $symbolOption['ranking'] ?? '' }}"
                                                        data-name="{{ $symbolOption['name'] ?? $symbolOption['value'] }}"
                                                        data-exchange-id="{{ $symbolOption['exchange_id'] ?? '' }}"
                                                        data-exchange-ids="{{ implode(',', $symbolOption['exchange_ids'] ?? []) }}"
                                                        {{ $selectedSymbol === $symbolOption['value'] ? 'selected' : '' }}>
                                                        {{ $symbolOption['value'] }}
                                                    </option>
                                                @empty
                                                    <option value="" disabled selected>No symbols available</option>
                                                @endforelse
                                            </select>
                                            <input type="hidden" name="symbol" value="{{ $bot->symbol }}">
                                            <div class="bot-help mt-1">Trading symbol is locked after the bot is created.</div>
                                        @else
                                            <select name="symbol" class="form-select form-select-md bot-rich-select" required @if($disableCreationInputs) disabled aria-disabled="true" @endif>
                                                @forelse ($symbolOptions as $symbolOption)
                                                    <option value="{{ $symbolOption['value'] }}"
                                                        data-logo-url="{{ $symbolOption['logo_url'] ?? '' }}"
                                                        data-ranking="{{ $symbolOption['ranking'] ?? '' }}"
                                                        data-name="{{ $symbolOption['name'] ?? $symbolOption['value'] }}"
                                                        data-exchange-id="{{ $symbolOption['exchange_id'] ?? '' }}"
                                                        data-exchange-ids="{{ implode(',', $symbolOption['exchange_ids'] ?? []) }}"
                                                        {{ $selectedSymbol === $symbolOption['value'] ? 'selected' : '' }}>
                                                        {{ $symbolOption['value'] }}
                                                    </option>
                                                @empty
                                                    <option value="" disabled selected>No symbols available</option>
                                                @endforelse
                                            </select>
                                            <div class="bot-help mt-1" id="symbolAvailabilityHelp">Symbols must match your exchange configuration.</div>
                                            <div class="bot-help mt-1">Each exchange account can have only one enabled bot per symbol. Pause the existing bot before creating or enabling another one for the same symbol.</div>
                                        @endif
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label bot-label" for="parent-trade-symbols">Parent Coin Selection (optional)</label>
                                        @php
                                            $parentCoinSelection = old('trade_symbol_allowlist', $bot->trade_symbol_allowlist ?? []);
                                        @endphp
                                        <input type="hidden" name="trade_symbol_allowlist" value="" @disabled($disableCreationInputs)>
                                        <select id="parent-trade-symbols" name="trade_symbol_allowlist[]" class="form-select" multiple size="5" @if($disableCreationInputs) disabled @endif>
                                            @foreach ($symbolOptions as $option)
                                                <option value="{{ $option['value'] }}" @selected(in_array($option['value'], (array) $parentCoinSelection, true))>{{ $option['value'] }}</option>
                                            @endforeach
                                        </select>
                                        <div class="form-text">Leave empty for the primary symbol only. Include the primary symbol in any selection. Multi-symbol execution is not yet active: until symbol-isolated order execution is implemented, only the primary Trading Symbol above can execute.</div>
                                        @error('trade_symbol_allowlist')<small class="text-danger">{{ $message }}</small>@enderror
                                    </div>
                                    <div class="col-12">
                                        <div class="bot-callout bot-callout-warning">
                                            <i class="fas fa-shield-alt mt-1"></i>
                                            <div>
                                                <strong id="marketRequirementsTitle" class="d-block mb-1">Market requirements</strong>
                                                <span id="marketRequirementsText">Select an exchange account to load the right trading requirements for this bot.</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="bot-step-panel" data-step-panel="1" id="botWizardPanel1">
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label bot-label">Name</label>
                                        <input type="text" name="name" class="form-control form-control-md"
                                            value="{{ old('name', $bot->name ?? '') }}" placeholder="BTC trading bot" required>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label bot-label">Description</label>
                                        <textarea name="description" class="form-control" rows="3"
                                            placeholder="Optional notes">{{ old('description', $bot->description ?? '') }}</textarea>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label bot-label">Bot Type</label>
                                    </div>
                                    @foreach ($botTypeOptions as $option)
                                        <div class="col-md-6">
                                            <label class="bot-choice" data-bot-choice="{{ $option['value'] }}">
                                                <input type="radio" name="bot_type" value="{{ $option['value'] }}"
                                                    {{ $selectedBotType === $option['value'] ? 'checked' : '' }}>
                                                <div>
                                                    <strong>{{ $option['label'] }}</strong>
                                                    <span>{{ $option['description'] }}</span>
                                                </div>
                                            </label>
                                        </div>
                                    @endforeach
                                    <div class="col-12">
                                        <div class="bot-help" id="botTypeHelp">This behavior belongs to the logical bot and applies to every selected exchange target. Check that it matches the market selected in step 1.</div>
                                    </div>
                                </div>
                            </div>

                            <div class="bot-step-panel" data-step-panel="2" id="botWizardPanel2">
                                <div class="bot-allocation-header mb-3">
                                    <div>
                                        <span class="bot-allocation-eyebrow">ACCOUNT ALLOCATION</span>
                                        <h6 class="mb-1">Set the investment for each exchange</h6>
                                        <p class="bot-help mb-0">One strategy, independent funds. Each account can use its own size, leverage and compounding settings.</p>
                                    </div>
                                    <span class="bot-allocation-account-pill" data-allocation-count>—</span>
                                </div>
                                {{-- Retain the existing JS preview hooks, without displaying duplicate primary-only amounts. --}}
                                <div class="visually-hidden" aria-hidden="true"><span id="botExposurePreview"></span><span id="botExposureHelp"></span></div>
                                <div class="bot-allocation-summary mb-4 phase34-summary" data-allocation-overview aria-live="polite">
                                    <div class="bot-allocation-summary-stat">
                                        <span data-allocation-margin-label>Combined initial margin</span>
                                        <strong data-allocation-margin>—</strong>
                                    </div>
                                    <div class="bot-allocation-summary-stat">
                                        <span>Configured entry notional</span>
                                        <strong data-allocation-notional>—</strong>
                                    </div>
                                    <p class="bot-allocation-summary-footnote mb-0" data-allocation-notice>Configuration estimate for one entry, not an account balance, maximum risk or guaranteed fill. Future compounding and Scale-Ins may change exposure.</p>
                                </div>
                                <div class="row g-3">
                                    <div class="col-12" data-target-investments>
                                        @if($isEdit)
                                            <div class="bot-allocation-edit-notice mb-3" role="note">
                                                <i class="fas fa-circle-info" aria-hidden="true"></i>
                                                <span><strong>Editing exchange allocations:</strong> Changes to investment, leverage or compounding require a paused bot, no open or unresolved positions or executions, fully synchronized targets and successful read-only position verification on every selected exchange. If any check fails, the entire allocation update is rejected. Shared settings can still be edited. Exchange accounts and the symbol remain locked.</span>
                                            </div>
                                        @endif
                                        <div class="row g-3">
                                            @foreach ($accounts as $account)
                                                @php
                                                    $target = $targetModelsByAccount->get($account->id);
                                                    $marketKind = $account->exchange?->isSpotMarket() ? 'spot' : 'futures';
                                                    $targetLeverage = max(1, (int) old("execution_target_configs.{$account->id}.leverage", $target?->leverage ?? ($account->id == $selectedAccount ? ($bot->leverage ?? 1) : 1)));
                                                    $targetOrderSize = (float) ($target?->order_size ?? ($account->id == $selectedAccount ? ($bot->order_size ?? 25) : 25));
                                                    $targetInvestmentValue = $marketKind === 'spot' ? $targetOrderSize : $targetOrderSize / $targetLeverage;
                                                    $targetInvestmentType = old("execution_target_configs.{$account->id}.investment_type", $target?->investment_type ?? ($account->id == $selectedAccount ? ($bot->investment_type ?? 'Fixed') : 'Fixed'));
                                                    $targetCompoundingPercentage = old("execution_target_configs.{$account->id}.compounding_percentage", $target?->compounding_percentage ?? ($targetInvestmentType === 'Compounding' ? 100 : 0));
                                                    $targetSelected = in_array((int) $account->id, $selectedTargetIds, true);
                                                @endphp
                                                @if (!$isEdit || $target)
                                                    <div class="col-12 bot-investment-list-item" data-target-investment-card
                                                        data-account-id="{{ $account->id }}"
                                                        data-market-kind="{{ $marketKind }}"
                                                        data-account-label="{{ $account->exchange->displayLabel() ?? $account->exchange->name ?? 'Exchange' }} — {{ $account->name }}"
                                                        data-market-label="{{ $marketKind === 'spot' ? 'Spot' : 'Futures' }}"
                                                        data-environment="{{ $account->is_live ? 'Live' : 'Testnet' }}"
                                                        data-configured="{{ $targetSelected ? 'true' : 'false' }}"
                                                        @if(!$targetSelected) hidden @endif>
                                                        <section class="bot-investment-account">
                                                            <div class="w-100">
                                                                <div class="bot-target-config-heading bot-investment-account-heading mb-3">
                                                                    <strong class="bot-target-config-name">
                                                                        @if ($account->exchange?->logo_url)
                                                                            <img src="{{ $account->exchange->logo_url }}" alt="" class="bot-target-icon" width="26" height="26" loading="lazy">
                                                                        @endif
                                                                        {{ $account->exchange->displayLabel() ?? $account->exchange->name ?? 'Exchange' }} — {{ $account->name }}
                                                                    </strong>
                                                                    <span class="bot-investment-account-meta">{{ $marketKind === 'spot' ? 'Spot' : 'Futures' }} <span aria-hidden="true">·</span> {{ $account->is_live ? 'LIVE' : 'TESTNET / DEMO' }}</span>
                                                                </div>
                                                                @unless($isEdit)
                                                                    <div class="bot-target-entry-preview mb-3" aria-live="polite">
                                                                        <span>Configured entry notional</span> <strong data-target-entry-notional>—</strong>
                                                                    </div>
                                                                @endunless
                                                                <div class="row g-3">
                                                                    <div class="col-md-6">
                                                                        <label class="form-label bot-label">Investment Type</label>
                                                                        <select name="execution_target_configs[{{ $account->id }}][investment_type]" class="form-select" data-target-investment-type @disabled(!$targetSelected)>
                                                                            <option value="Fixed" @selected($targetInvestmentType === 'Fixed')>Fixed</option>
                                                                            <option value="Compounding" @selected($targetInvestmentType === 'Compounding')>Compounding</option>
                                                                        </select>
                                                                        @error("execution_target_configs.{$account->id}.investment_type")<small class="text-danger">{{ $message }}</small>@enderror
                                                                    </div>
                                                                    <div class="col-md-6">
                                                                        <label class="form-label bot-label">{{ $marketKind === 'spot' ? 'Quote Spend' : 'Initial Margin' }} (USDT)</label>
                                                                        <input type="number" step="0.00000001" min="{{ $minParentMargin }}" @if($maxFixedInvestment > 0) max="{{ $maxFixedInvestment }}" @endif
                                                                            name="execution_target_configs[{{ $account->id }}][investment_value]"
                                                                            value="{{ old("execution_target_configs.{$account->id}.investment_value", $targetInvestmentValue) }}"
                                                                            class="form-control" data-target-investment-value @disabled(!$targetSelected) required>
                                                                        @error("execution_target_configs.{$account->id}.investment_value")<small class="text-danger">{{ $message }}</small>@enderror
                                                                    </div>
                                                                    <div class="col-md-6" data-target-compounding @if($targetInvestmentType !== 'Compounding') hidden @endif>
                                                                        <label class="form-label bot-label">Compounding Percentage</label>
                                                                        <div class="input-group">
                                                                            <input type="number" step="0.01" min="0" max="100"
                                                                                name="execution_target_configs[{{ $account->id }}][compounding_percentage]"
                                                                                value="{{ $targetCompoundingPercentage }}" class="form-control"
                                                                                data-target-compounding-percentage @disabled(!$targetSelected)>
                                                                            <span class="input-group-text">%</span>
                                                                        </div>
                                                                        @error("execution_target_configs.{$account->id}.compounding_percentage")<small class="text-danger">{{ $message }}</small>@enderror
                                                                    </div>
                                                                    <div class="col-md-6" data-target-leverage @if($marketKind === 'spot') hidden @endif>
                                                                        <label class="form-label bot-label">Leverage</label>
                                                                        @if ($marketKind === 'spot')
                                                                            <input type="hidden" name="execution_target_configs[{{ $account->id }}][leverage]" value="1" data-target-leverage-input @disabled(!$targetSelected)>
                                                                            <div class="bot-help">Spot uses fixed 1x sizing.</div>
                                                                        @else
                                                                            <input type="number" min="1" max="{{ $maxLeverage }}"
                                                                                name="execution_target_configs[{{ $account->id }}][leverage]"
                                                                                value="{{ $targetLeverage }}" class="form-control"
                                                                                data-target-leverage-input @disabled(!$targetSelected) required>
                                                                            @error("execution_target_configs.{$account->id}.leverage")<small class="text-danger">{{ $message }}</small>@enderror
                                                                        @endif
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </section>
                                                    </div>
                                                @endif
                                            @endforeach
                                        </div>
                                    </div>
                                    <div class="col-md-6" id="marginModeSection">
                                        <label class="form-label bot-label">Margin Mode</label>
                                        <select
                                            name="margin_mode"
                                            id="marginModeInput"
                                            class="form-select form-select-md"
                                            {{ (!$marginModeEditable && !$isSelectedSpotAccount) ? 'disabled' : '' }}>
                                            <option value="isolated" {{ $selectedMarginMode === 'isolated' ? 'selected' : '' }}>Isolated</option>
                                            <option value="cross" {{ $selectedMarginMode === 'cross' ? 'selected' : '' }}>Cross</option>
                                        </select>
                                        @if (!$marginModeEditable && !$isSelectedSpotAccount)
                                            <input type="hidden" name="margin_mode" value="{{ $selectedMarginMode }}">
                                        @endif
                                        <div class="bot-help mt-1" id="marginModeHelp">Choose how this futures bot manages margin on the exchange.</div>
                                    </div>
                                    <div class="d-none" aria-hidden="true">
                                        <label id="investmentValueLabel"></label>
                                        <div id="investmentValueHelp"></div>
                                        <input type="hidden" name="investment_type" value="{{ old('investment_type', $bot->investment_type ?? 'Fixed') }}">
                                        <div id="compoundingPercentageSection">
                                            <input type="number" name="compounding_percentage" id="compoundingPercentageInput" value="{{ old('compounding_percentage', $bot->compounding_percentage ?? 0) }}">
                                            <div id="compoundingPercentageHelp"></div>
                                        </div>
                                        <input type="number" name="investment_value" value="{{ old('investment_value', 25) }}">
                                        <div id="leverageSection">
                                            <input type="number" name="leverage" id="leverageInput" value="{{ old('leverage', $bot->leverage ?? 1) }}">
                                            <div id="leverageHelp"></div>
                                        </div>
                                        <input type="hidden" name="order_size" id="orderSizeInput" value="{{ old('order_size', $bot->order_size ?? '') }}">
                                    </div>
                                </div>
                            </div>

                            <div class="bot-step-panel" data-step-panel="3" id="botWizardPanel3">
                                <div class="bot-creation-explainer mb-4" role="note">
                                    <i class="fas fa-link" aria-hidden="true"></i>
                                    <div><strong>One webhook for the entire bot</strong><p class="mb-0">Connect TradingView once. Valid shared signals will be evaluated for each configured exchange account independently. A successful alert delivery does not guarantee an order fills on every exchange.</p></div>
                                </div>
                                <div class="mb-4">
                                    <label class="form-label bot-label">TradingView Webhook URL</label>
                                    <div class="bot-copy-row">
                                        <input id="webhookUrl" class="form-control form-control-md bot-copy-field" value="{{ $sampleWebhookUrl }}" readonly>
                                        <button class="btn btn-light bot-copy" type="button" data-copy-target="webhookUrl">Copy URL</button>
                                    </div>
                                    @if ($isEdit)
                                        <div class="bot-help mt-1">Use this private webhook URL in your TradingView alert.</div>
                                    @else
                                        <div class="bot-help mt-1">The final private webhook url is generated after saving.</div>
                                    @endif
                                </div>

                                @if ($isEdit)
                                    <div class="mb-3">
                                        <label class="form-label bot-label">TradingView Message Template (JSON)</label>
                                        <textarea id="samplePayload" class="bot-code-box" rows="6" readonly>{"alert_id":"@{{strategy.order.id}}","timestamp":"@{{timenow}}","symbol":"@{{ticker}}","message":"@{{strategy.order.alert_message}}","side":"@{{strategy.order.action}}","webhook_id":"{{ $sampleWebhookId }}"}</textarea>
                                        <div class="bot-help mt-2">Paste this directly into the message box in your TradingView alert popup.</div>
                                    </div>

                                    <button class="btn btn-light bot-copy" type="button" data-copy-target="samplePayload">Copy Template</button>
                                @endif

                                <div class="bot-callout mt-4">
                                    <i class="fas fa-circle-info mt-1"></i>
                                    <div>
                                        <strong class="d-block mb-1" id="webhookChecklistTitle">TradingView setup checklist</strong>
                                        <ol class="mb-0 ps-3" id="botChecklist">
                                            <li>Use a TradingView plan that supports webhooks.</li>
                                            <li>In Strategy Properties, set the order size to <strong>100</strong> and choose <strong>% of equity</strong>.</li>
                                            @if ($isEdit)
                                                <li>Create the alert, paste the real webhook URL, then use the sample payloads below for your open and close alerts.</li>
                                                <li>Keep a stable <code>alert_id</code> per TradingView order (example: <code>@{{strategy.order.id}}</code>) and always send <code>timestamp</code> using <code>@{{timenow}}</code>. Duplicate protection now checks alert_id + timestamp together.</li>
                                            @else
                                                <li>Save the bot first to generate its private webhook URL.</li>
                                                <li>After saving, open Edit Bot to copy the real webhook URL and sample open/close alert JSON.</li>
                                            @endif
                                            <li>The bot accepts TradingView symbols like <code>BINANCE:{{ $selectedSymbol }}.P</code> and normalizes them to the exchange symbol.</li>
                                        </ol>
                                    </div>
                                </div>

                                @if ($isEdit)
                                    <div class="row g-3 mt-1">
                                        <div class="col-md-6">
                                            <label class="form-label bot-label">Example Open Alerts</label>
                                            <textarea id="openAlertExamples" class="bot-code-box" rows="9" readonly>{{ $sampleOpenAlert }}</textarea>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label bot-label">Example Close Alerts</label>
                                            <textarea id="closeAlertExamples" class="bot-code-box" rows="9" readonly>{{ $sampleCloseAlert }}</textarea>
                                        </div>
                                    </div>
                                @endif
                            </div>

                            <div class="bot-step-panel" data-step-panel="4" id="botWizardPanel4">
                                <div class="bot-review-intro mb-4">
                                    <span class="bot-allocation-eyebrow">FINAL CHECK</span>
                                    <h6 class="mb-1">Your bot at a glance</h6>
                                    <p class="bot-help mb-0">One shared strategy, with an independent allocation on each connected exchange.</p>
                                </div>

                                <div class="bot-review-identity mb-4">
                                    <div class="bot-review-identity-main">
                                        <span>BOT</span>
                                        <strong data-review="name">—</strong>
                                        <small data-review="symbol">—</small>
                                    </div>
                                    <div class="bot-review-identity-attributes">
                                        <div><span>Strategy</span><strong data-review="behavior">—</strong></div>
                                        <div><span>Margin mode</span><strong data-review="margin-mode">—</strong></div>
                                    </div>
                                </div>

                                <div class="bot-review-accounts-header mb-3">
                                    <div><h6 class="mb-1">Exchange allocations</h6><p class="bot-help mb-0">Compare each target without duplicating account details.</p></div>
                                    <span class="bot-allocation-account-pill" data-review-target-count>—</span>
                                </div>
                                <div class="bot-review-accounts-table-wrap mb-3" data-review-targets aria-live="polite"></div>

                                <div class="bot-allocation-summary bot-review-summary mb-4 phase34-summary" aria-live="polite">
                                    <div class="bot-allocation-summary-stat">
                                        <span data-review-margin-label>Combined initial margin</span>
                                        <strong data-review-margin>—</strong>
                                    </div>
                                    <div class="bot-allocation-summary-stat">
                                        <span>Combined configured entry notional</span>
                                        <strong data-review-notional>—</strong>
                                    </div>
                                    <p class="bot-allocation-summary-footnote mb-0">These are configured amounts, not wallet balances, guaranteed fills or maximum risk. Exchange fills and realized results remain independent.</p>
                                </div>

                                @if($isEdit)
                                    <div class="bot-review-confirmation bot-review-confirmation-edit" role="note">
                                        <i class="fas fa-circle-info" aria-hidden="true"></i>
                                        <div><strong>Save changes to this bot</strong><p class="mb-0">The bot keeps its current active or paused status. Allocation changes require a paused, flat, fully synchronized bot and read-only verification of each exchange account. Saving does not place orders or automatically resume a paused bot.</p></div>
                                    </div>
                                @else
                                    <div class="bot-review-confirmation" role="note">
                                        <i class="fas fa-shield-alt" aria-hidden="true"></i>
                                        <div><strong>Save enables the bot</strong><p class="mb-0">After you create the bot, configure its private TradingView webhook. Valid alerts may initiate trades independently on the selected accounts.</p></div>
                                    </div>
                                    @include('user.bots.partials.risk-consent')
                                @endif
                            </div>

                            <div class="bot-wizard-actions">
                                <button type="button" class="btn btn-light" id="botPrevStep">Back</button>
                                <div class="bot-card-actions">
                                    <button type="button" class="btn btn-primary" id="botNextStep">Next</button>
                                    <button type="submit" class="btn btn-primary d-none" id="botSubmit"
                                        data-processing-submit
                                        data-default-text="{{ $isEdit ? 'Save Changes' : 'Save Bot' }}"
                                        data-processing-text="Processing..."
                                        {{ $disableCreationInputs ? 'disabled' : '' }}>
                                        {{ $isEdit ? 'Save Changes' : 'Save Bot' }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection

@include('user.bots.partials.ui-styles')
@include('user.bots.partials.copy-script')

@push('scripts')
    @vite('resources/js/bot-create.js')
@endpush
