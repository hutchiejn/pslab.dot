@extends('layouts.front')

@php
    // Public Marketplace copies should use the same customer-facing name that
    // was configured by admin. Private/unlisted copy flows keep the source name.
    $parentBotDisplayName = $parentBot->is_public && filled($parentBot->public_title)
        ? $parentBot->public_title
        : $parentBot->name;
@endphp

@section('title', 'Copy Trade - ' . $parentBotDisplayName)

@section('content')
    @php
        $parentIsSpotBot = \App\Services\TradingBots\BotMarketTypeResolver::isSpotBot($parentBot);
        $parentBotNeedsMarginReview = !$parentIsSpotBot && !$parentBot->hasReviewedMarginMode();
        $parentMarginModeLabel = $parentBot->usesCrossMargin()
            ? 'Cross'
            : ($parentBot->usesIsolatedMargin() ? 'Isolated' : 'Needs review');
        $returnTo = urlencode(url()->full());
        $loginUrl = route('login') . '?return_to=' . $returnTo;
        $registerUrl = route('register') . '?return_to=' . $returnTo;
        $selectedCopyTargetIds = array_values(array_unique(array_merge(
            [(int) old('exchange_api_key_id')],
            array_map('intval', old('additional_exchange_api_key_ids', []))
        )));
    @endphp
    <div class="container bot-ui bot-copy-page mt-4">
        <div class="bot-hero">
            <div>
                <span class="bot-eyebrow"><i class="fas fa-copy"></i> Copy Trading</span>
                <h5 class="mb-2">Copy "{{ $parentBotDisplayName }}"</h5>
                <p class="mb-0">Configure your child bot to mirror this parent bot's trades automatically.</p>
            </div>
        </div>

        @php
            $copySubmitError = collect($errors->all())->first() ?: session('error');
        @endphp
        @if ($copySubmitError && !$parentBotNeedsMarginReview)
            <div class="bot-callout bot-callout-warning mb-3">
                <i class="fas fa-triangle-exclamation mt-1"></i>
                <div>
                    <strong class="d-block mb-1">Cannot copy this bot</strong>
                    <span>{{ $copySubmitError }}</span>
                </div>
            </div>
        @endif

        <div class="row g-4">
            <div class="col-lg-5">
                <div class="bot-panel">
                    <div class="bot-panel-header">
                        <div>
                            <h6 class="bot-panel-title mb-1">Parent Bot</h6>
                            <p class="bot-panel-subtitle mb-0">The strategy you will be copying.</p>
                        </div>
                    </div>
                    <div class="bot-panel-body">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="rounded-circle bg-primary d-flex align-items-center justify-content-center text-white shadow-sm" style="width: 44px; height: 44px; font-size: 18px; font-weight: bold; flex-shrink: 0;">
                                {{ substr($parentBotDisplayName, 0, 1) }}
                            </div>
                            <div>
                                <strong class="bot-row-value d-block" style="font-size: 1rem;">{{ $parentBotDisplayName }}</strong>
                                <span class="text-muted small">{{ $parentBot->symbol }} &middot; {{ ucfirst($parentBot->bot_type) }}</span>
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <div class="bot-metric bot-copy-stat">
                                    <div class="bot-metric-label">Trades</div>
                                    <div class="bot-metric-value">{{ $parentBot->total_trades ?? 0 }}</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="bot-metric bot-copy-stat">
                                    <div class="bot-metric-label">Win Rate</div>
                                    <div class="bot-metric-value">
                                        @php
                                            $totalTrades = (int) ($parentBot->total_trades ?? 0);
                                            $totalWins = (int) ($parentBot->total_wins ?? 0);
                                            $winRate = $totalTrades > 0 ? round(($totalWins / $totalTrades) * 100, 1) : 0;
                                        @endphp
                                        {{ $winRate }}%
                                    </div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="bot-metric bot-copy-stat">
                                    <div class="bot-metric-label">Leverage</div>
                                    <div class="bot-metric-value">{{ $parentBot->leverage }}x</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="bot-metric bot-copy-stat">
                                    <div class="bot-metric-label">P&amp;L</div>
                                    <div class="bot-metric-value {{ ($parentBot->cumulative_pnl ?? 0) > 0 ? 'text-success' : (($parentBot->cumulative_pnl ?? 0) < 0 ? 'text-danger' : '') }}">
                                        {{ ($parentBot->cumulative_pnl ?? 0) > 0 ? '+' : '' }}{{ number_format($parentBot->cumulative_pnl ?? 0, 2) }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="bot-metric bot-copy-details">
                            <table class="table table-sm bot-table align-middle mb-0" style="font-size: 0.8rem;">
                                <tr>
                                    <td class="text-muted ps-2 border-0" style="width: 45%;">Investment Type</td>
                                    <td class="bot-row-value border-0">{{ $parentBot->investment_type }}</td>
                                </tr>
                                <tr>
                                    <td class="text-muted ps-2 border-0">Exchange</td>
                                    <td class="bot-row-value border-0">{{ $parentBot->exchangeApiKey->exchange->name ?? 'N/A' }}</td>
                                </tr>
                                <tr>
                                    <td class="text-muted ps-2 border-0">Mode</td>
                                    <td class="bot-row-value border-0">{{ $parentBot->is_live ? 'Live' : 'Testnet' }}</td>
                                </tr>
                                @if (!$parentIsSpotBot)
                                    <tr>
                                        <td class="text-muted ps-2 border-0">Margin Mode</td>
                                        <td class="bot-row-value border-0">{{ $parentMarginModeLabel }}</td>
                                    </tr>
                                @endif
                            </table>
                        </div>

                        <div class="bot-metric bot-copy-note mt-3">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <span class="bot-copy-note-text small">Available to copy</span>
                                <strong class="bot-row-value">{{ $symbolEnabled ? $parentBot->symbol : 'No coins available' }}</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="bot-panel">
                    <div class="bot-panel-header">
                        <div>
                            <h6 class="bot-panel-title mb-1">Your Copy Bot</h6>
                            <p class="bot-panel-subtitle mb-0">Configure how your copy will trade.</p>
                        </div>
                    </div>
                    <div class="bot-panel-body">
                        @if (!$symbolEnabled)
                            <div class="bot-callout bot-callout-warning mb-4">
                                <i class="fas fa-triangle-exclamation mt-1"></i>
                                <div>
                                    <strong class="d-block mb-1">Symbol not enabled</strong>
                                    <span>The symbol "{{ $parentBot->symbol }}" is not currently enabled on this platform. You may not be able to create this bot.</span>
                                </div>
                            </div>
                        @endif

                        @if (!empty($inviteRecipientMismatch))
                            <div class="bot-callout bot-callout-warning mb-4" role="alert">
                                <i class="fas fa-user-shield mt-1"></i>
                                <div>
                                    <strong class="d-block mb-1">This invite belongs to a different account</strong>
                                    <span>Sign in with the email address that received this invitation before creating a copy bot.</span>
                                </div>
                            </div>
                        @endif

                        @if ($parentBotNeedsMarginReview)
                            <div
                                id="parentMarginReviewWarning"
                                class="bot-callout bot-callout-warning mb-4">
                                <i class="fas fa-triangle-exclamation mt-1"></i>
                                <div>
                                    <strong class="d-block mb-1">Parent bot needs margin mode review for Futures copies</strong>
                                    <span>A Spot destination can still copy this bot. A Futures destination requires the parent owner to review and save isolated or cross margin first.</span>
                                </div>
                            </div>
                        @endif

                        @if (empty($inviteRecipientMismatch))
                        <form action="{{ route('copy-trade.accept', ['shareCode' => $share->share_code]) }}" method="POST" data-ajax-submit>
                            @csrf

                            <div class="mb-3">
                                <label for="copy-trading-symbol" class="form-label bot-label">Coin to copy</label>
                                <input id="copy-trading-symbol" class="form-control" name="symbol_filter[]" value="{{ $parentBot->symbol }}" readonly aria-describedby="copy-trading-symbol-help">
                                <div id="copy-trading-symbol-help" class="form-text">This copy bot follows the parent’s primary trading symbol.</div>
                            </div>

                            <div class="mb-3">
                                <label for="copyExchangeAccount" class="form-label bot-label">Exchange Account <span class="text-danger">*</span></label>
                                @guest
                                    <div class="bot-callout bot-callout-warning">
                                        <i class="fas fa-right-to-bracket mt-1"></i>
                                        <div>
                                            <strong class="d-block mb-1">Sign in to continue</strong>
                                            <span class="d-block mb-2">This invite is valid, but you need an account before you can create a copy bot.</span>
                                            <div class="d-flex flex-wrap gap-2">
                                                <a href="{{ $loginUrl }}" class="btn btn-sm btn-primary">Sign In</a>
                                                @if (data_get($settings ?? null, 'actions.registration_status', true))
                                                    <a href="{{ $registerUrl }}" class="btn btn-sm btn-outline-primary">Sign Up</a>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                @elseif ($accounts->isEmpty())
                                    <div class="bot-callout bot-callout-warning">
                                        <i class="fas fa-triangle-exclamation mt-1"></i>
                                        <div>
                                            <strong class="d-block mb-1">No compatible exchange account</strong>
                                            <span class="d-block mb-2">None of your exchange accounts supports {{ $parentBot->symbol }}. Add an account that trades this symbol to copy this bot.</span>
                                            <a href="{{ route('user.exchange-accounts.index') }}" class="btn btn-sm btn-primary">Manage Exchange Accounts</a>
                                        </div>
                                    </div>
                                @else
                                    <select id="copyExchangeAccount" name="exchange_api_key_id" class="form-control bot-rich-select" data-exchange-select="true" data-rich-select-search-label="Search exchange accounts" required>
                                        <option value="">-- Select Exchange Account --</option>
                                        @foreach ($accounts as $account)
                                            <option
                                                 value="{{ $account->id }}"
                                                 data-logo-url="{{ $account->exchange?->logo_url ?? '' }}"
                                                 data-market-label="{{ $account->exchange?->isSpotMarket() ? 'Spot' : 'Futures' }}"
                                                 data-market-type="{{ $account->exchange?->isSpotMarket() ? 'spot' : 'futures' }}"
                                                 data-environment="{{ $account->is_live ? 'live' : 'testnet' }}"
                                                 {{ old('exchange_api_key_id') == $account->id ? 'selected' : '' }}>
                                                {{ $account->exchange->name ?? 'Unknown' }} - {{ $account->name ?? $account->masked_api_key }} ({{ $parentBot->symbol }})
                                            </option>
                                        @endforeach
                                    </select>
                                @endif
                                @error('exchange_api_key_id')<small class="text-danger">{{ $message }}</small>@enderror
                            </div>

                            @if (($maxExchangeTargets ?? 1) > 1 && $accounts->isNotEmpty())
                                <div class="mb-3" data-copy-execution-target-picker data-max-targets="{{ $maxExchangeTargets }}">
                                    <label class="form-label bot-label">Additional Execution Exchanges</label>
                                    @foreach ($accounts as $account)
                                        <div class="form-check mb-2">
                                             <input class="form-check-input" type="checkbox" name="additional_exchange_api_key_ids[]"
                                                 value="{{ $account->id }}" id="copyTarget{{ $account->id }}"
                                                 data-market-type="{{ $account->exchange?->isSpotMarket() ? 'spot' : 'futures' }}"
                                                 data-environment="{{ $account->is_live ? 'live' : 'testnet' }}"
                                                 @checked(in_array((int) $account->id, array_map('intval', old('additional_exchange_api_key_ids', [])), true))>
                                            <label class="form-check-label d-inline-flex align-items-center gap-2" for="copyTarget{{ $account->id }}">
                                                @if ($account->exchange?->logo_url)
                                                    <img src="{{ $account->exchange->logo_url }}" alt="" class="bot-select-logo" width="28" height="28" loading="lazy">
                                                @else
                                                    <span class="bot-select-logo bot-select-logo-fallback" aria-hidden="true">{{ strtoupper(substr($account->exchange?->displayLabel() ?? 'Exchange', 0, 1)) }}</span>
                                                @endif
                                                <span>{{ $account->exchange->displayLabel() ?? $account->exchange->name ?? 'Exchange' }} — {{ $account->name }}</span>
                                            </label>
                                            <small class="bot-help d-block" data-copy-execution-target-reason hidden></small>
                                        </div>
                                    @endforeach
                                    <small class="text-muted"><span data-copy-execution-target-count>1</span> / {{ $maxExchangeTargets }} selected. Each target uses this copy bot's configured sizing independently.</small>
                                    @error('exchange_api_key_ids')<small class="text-danger d-block">{{ $message }}</small>@enderror
                                </div>
                            @elseif (auth()->check())
                                <div class="bot-help mb-3">
                                    {{ $parentBot->allow_copier_multi_exchange
                                        ? 'Your current plan supports one exchange per bot.'
                                        : 'Multi-exchange copying is disabled by the bot owner.' }}
                                </div>
                            @endif

                            <div class="row g-3 mb-3">
                                <div class="col-12">
                                    <label class="form-label bot-label">Bot Name (optional)</label>
                                    <input type="text" name="name" class="form-control" placeholder="My Copy Bot" value="{{ old('name') }}" maxlength="120">
                                    @error('name')<small class="text-danger">{{ $message }}</small>@enderror
                                </div>
                            </div>

                            <div class="mb-3" data-copy-target-investments>
                                <label class="form-label bot-label">Investment Configuration by Execution Exchange</label>
                                <div class="row g-3">
                                    @foreach ($accounts as $account)
                                        @php
                                            $marketKind = $account->exchange?->isSpotMarket() ? 'spot' : 'futures';
                                            $targetSelected = in_array((int) $account->id, $selectedCopyTargetIds, true);
                                            $targetType = old("execution_target_configs.{$account->id}.investment_type", 'Fixed');
                                        @endphp
                                        <div class="col-12" data-copy-target-card data-account-id="{{ $account->id }}"
                                            data-market-type="{{ $marketKind }}" data-environment="{{ $account->is_live ? 'live' : 'testnet' }}"
                                            @if(!$targetSelected) hidden @endif>
                                            <div class="bot-metric bot-copy-target-config">
                                                <div class="w-100">
                                                    <strong class="d-flex align-items-center gap-2 mb-3">
                                                        @if ($account->exchange?->logo_url)
                                                            <img src="{{ $account->exchange->logo_url }}" alt="" class="bot-select-logo" width="28" height="28" loading="lazy">
                                                        @else
                                                            <span class="bot-select-logo bot-select-logo-fallback" aria-hidden="true">{{ strtoupper(substr($account->exchange?->displayLabel() ?? 'Exchange', 0, 1)) }}</span>
                                                        @endif
                                                        <span>{{ $account->exchange->displayLabel() ?? $account->exchange->name ?? 'Exchange' }} — {{ $account->name }}</span>
                                                    </strong>
                                                    <div class="row g-3">
                                                        <div class="col-md-6">
                                                            <label class="form-label bot-label">Investment Type</label>
                                                            <select name="execution_target_configs[{{ $account->id }}][investment_type]" class="form-select" data-copy-target-type @disabled(!$targetSelected) required>
                                                                <option value="Fixed" @selected($targetType === 'Fixed')>Fixed</option>
                                                                <option value="Compounding" @selected($targetType === 'Compounding')>Compounding</option>
                                                            </select>
                                                            @error("execution_target_configs.{$account->id}.investment_type")<small class="text-danger">{{ $message }}</small>@enderror
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label class="form-label bot-label">{{ $marketKind === 'spot' ? 'Quote Spend' : 'Initial Margin' }} (USDT)</label>
                                                            <input type="number" min="{{ $minCopierMargin }}" step="any" @if($effectiveMaxFixedInvestment > 0) max="{{ $effectiveMaxFixedInvestment }}" @endif
                                                                name="execution_target_configs[{{ $account->id }}][investment_value]"
                                                                value="{{ old("execution_target_configs.{$account->id}.investment_value", 25) }}"
                                                                class="form-control" @disabled(!$targetSelected) required>
                                                            @error("execution_target_configs.{$account->id}.investment_value")<small class="text-danger">{{ $message }}</small>@enderror
                                                        </div>
                                                        <div class="col-md-6" data-copy-target-compounding @if($targetType !== 'Compounding') hidden @endif>
                                                            <label class="form-label bot-label">Compounding Percentage</label>
                                                            <div class="input-group">
                                                                <input type="number" min="0" max="100" step="0.01"
                                                                    name="execution_target_configs[{{ $account->id }}][compounding_percentage]"
                                                                    value="{{ old("execution_target_configs.{$account->id}.compounding_percentage", $targetType === 'Compounding' ? 100 : 0) }}"
                                                                    class="form-control" data-copy-target-percentage @disabled(!$targetSelected)>
                                                                <span class="input-group-text">%</span>
                                                            </div>
                                                            @error("execution_target_configs.{$account->id}.compounding_percentage")<small class="text-danger">{{ $message }}</small>@enderror
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label class="form-label bot-label">Leverage</label>
                                                            @if ($marketKind === 'spot')
                                                                <input type="hidden" name="execution_target_configs[{{ $account->id }}][leverage]" value="1" @disabled(!$targetSelected)>
                                                                <div class="bot-help">Spot accounts use fixed 1x leverage.</div>
                                                            @else
                                                                <input type="number" min="1" max="{{ $maxLeverage }}" step="1"
                                                                    name="execution_target_configs[{{ $account->id }}][leverage]"
                                                                    value="{{ old("execution_target_configs.{$account->id}.leverage", 1) }}"
                                                                    class="form-control" @disabled(!$targetSelected) required>
                                                                <div class="bot-help">Max leverage: {{ $maxLeverage }}x.</div>
                                                                @error("execution_target_configs.{$account->id}.leverage")<small class="text-danger">{{ $message }}</small>@enderror
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            @if (!$parentIsSpotBot)
                                <div class="mb-3" id="copyMarginModeGroup">
                                    <label class="form-label bot-label">Inherited Margin Mode</label>
                                    <input type="text" class="form-control" value="{{ $parentMarginModeLabel }}" readonly>
                                    <small class="text-muted">Futures child bots inherit the parent bot's reviewed margin mode. Spot child bots do not use Futures margin mode.</small>
                                </div>
                            @endif

                            <div class="mb-3">
                                <label class="form-label bot-label">Description (optional)</label>
                                <textarea name="description" class="form-control" placeholder="Optional description" rows="2" maxlength="1000">{{ old('description') }}</textarea>
                                @error('description')<small class="text-danger">{{ $message }}</small>@enderror
                            </div>

                            @include('user.bots.partials.risk-consent', ['consentAction' => 'Agree and Start Copying'])

                            <button type="submit" class="btn btn-primary w-100 mt-2 py-2 fw-semibold" data-processing-submit>
                                <i class="fas fa-copy me-2"></i>Start Copying This Bot
                            </button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@include('user.bots.partials.ui-styles')

@push('scripts')
    <script>
        // Destination market controls for Futures-to-Spot copy.
        document.addEventListener('DOMContentLoaded', function () {
            const exchangeAccount = document.getElementById('copyExchangeAccount');
            const marginModeGroup = document.getElementById('copyMarginModeGroup');
            const parentMarginReviewWarning = document.getElementById('parentMarginReviewWarning');
            const targetPicker = document.querySelector('[data-copy-execution-target-picker]');
            const targetCheckboxes = targetPicker
                ? Array.from(targetPicker.querySelectorAll('input[name="additional_exchange_api_key_ids[]"]'))
                : [];
            const targetCount = targetPicker?.querySelector('[data-copy-execution-target-count]');
            const maxTargets = Number(targetPicker?.dataset.maxTargets || 1);
            const targetCards = Array.from(document.querySelectorAll('[data-copy-target-card]'));

            const syncTargetCards = function () {
                const selectedIds = new Set([String(exchangeAccount?.value || '')]);
                targetCheckboxes.forEach(function (checkbox) {
                    if (checkbox.checked) selectedIds.add(String(checkbox.value));
                });
                targetCards.forEach(function (card) {
                    const selected = selectedIds.has(String(card.dataset.accountId));
                    card.hidden = !selected;
                    card.querySelectorAll('[name^="execution_target_configs["]').forEach(function (field) {
                        field.disabled = !selected;
                    });
                    const type = card.querySelector('[data-copy-target-type]');
                    const group = card.querySelector('[data-copy-target-compounding]');
                    const percentage = card.querySelector('[data-copy-target-percentage]');
                    const compounding = type?.value === 'Compounding';
                    if (group) group.hidden = !compounding;
                    if (percentage && selected) {
                        percentage.required = compounding;
                        if (compounding && percentage.value === '') percentage.value = '100';
                        if (!compounding) percentage.value = '0';
                    }
                });
            };

            const refreshExecutionTargetCompatibility = function () {
                if (!exchangeAccount || !targetPicker) {
                    return;
                }

                const primaryId = String(exchangeAccount.value || '');
                const primaryOption = primaryId ? exchangeAccount.selectedOptions[0] : null;
                const firstSelected = targetCheckboxes.find(function (checkbox) {
                    return checkbox.checked && String(checkbox.value) !== primaryId;
                });
                const selectedMarket = primaryOption?.dataset.marketType || firstSelected?.dataset.marketType || '';
                const selectedEnvironment = primaryOption?.dataset.environment || firstSelected?.dataset.environment || '';

                targetCheckboxes.forEach(function (checkbox) {
                    const primary = primaryId !== '' && String(checkbox.value) === primaryId;
                    const incompatibleMarket = selectedMarket !== '' && checkbox.dataset.marketType !== selectedMarket;
                    const incompatibleEnvironment = selectedEnvironment !== '' && checkbox.dataset.environment !== selectedEnvironment;
                    if (primary || incompatibleMarket || incompatibleEnvironment) {
                        checkbox.checked = false;
                    }
                });

                const selected = targetCheckboxes.filter(function (checkbox) { return checkbox.checked; });
                const selectedCount = (primaryId ? 1 : 0) + selected.length;
                targetCheckboxes.forEach(function (checkbox) {
                    const primary = primaryId !== '' && String(checkbox.value) === primaryId;
                    const incompatibleMarket = selectedMarket !== '' && checkbox.dataset.marketType !== selectedMarket;
                    const incompatibleEnvironment = selectedEnvironment !== '' && checkbox.dataset.environment !== selectedEnvironment;
                    const limitReached = !checkbox.checked && selectedCount >= maxTargets;
                    const reason = checkbox.closest('.form-check')?.querySelector('[data-copy-execution-target-reason]');

                    checkbox.disabled = primary || incompatibleMarket || incompatibleEnvironment || limitReached;
                    if (reason) {
                        reason.textContent = primary
                            ? 'Selected as primary exchange'
                            : (incompatibleMarket
                                ? 'Incompatible market type'
                                : (incompatibleEnvironment
                                    ? 'Incompatible environment'
                                    : (limitReached ? 'Plan exchange limit reached' : '')));
                        reason.hidden = reason.textContent === '';
                    }
                });

                if (targetCount) {
                    targetCount.textContent = String(selectedCount);
                }
                syncTargetCards();
            };

            targetCheckboxes.forEach(function (checkbox) {
                checkbox.addEventListener('change', refreshExecutionTargetCompatibility);
            });

            const selectedMarketType = function () {
                if (!exchangeAccount || !exchangeAccount.selectedOptions.length) {
                    return '';
                }

                return exchangeAccount.selectedOptions[0].dataset.marketType || '';
            };

            const syncDestinationMarketFields = function () {
                const isSpot = selectedMarketType() === 'spot';

                if (isSpot) {
                    if (marginModeGroup) {
                        marginModeGroup.classList.add('d-none');
                    }

                    if (parentMarginReviewWarning) {
                        parentMarginReviewWarning.classList.add('d-none');
                    }

                    return;
                }

                if (marginModeGroup) {
                    marginModeGroup.classList.remove('d-none');
                }

                if (parentMarginReviewWarning) {
                    parentMarginReviewWarning.classList.remove('d-none');
                }
            };

            if (exchangeAccount) {
                exchangeAccount.addEventListener('change', function () {
                    syncDestinationMarketFields();
                    refreshExecutionTargetCompatibility();
                });
                syncDestinationMarketFields();
                refreshExecutionTargetCompatibility();
            }

            document.addEventListener('change', function (event) {
                if (event.target?.matches('[data-copy-target-type]')) {
                    syncTargetCards();
                }
            });
        });
    </script>
@endpush
