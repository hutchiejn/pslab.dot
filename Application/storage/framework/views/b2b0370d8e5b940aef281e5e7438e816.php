<?php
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
?>

<?php $__env->startSection('title', $title); ?>
<?php $__env->startSection('back', route('user.bots.index')); ?>

<?php $__env->startSection('content'); ?>
    <div class="bot-ui">
         <div class="bot-hero">
             <div>
                 <span class="bot-eyebrow"><i class="fas fa-bolt"></i> Automated Bot Setup</span>
                 <h5 class="mb-2"><?php echo e($title); ?></h5>
                 <p class="mb-0"><?php echo e($isEdit ? 'Review the shared strategy and connected exchange configuration. Existing trading controls remain unchanged.' : 'Create one bot, select the exchange accounts it will trade on, and configure an independent investment for each account.'); ?></p>
             </div>
            <?php if(!isset($exchangeAccessAllowed) || $exchangeAccessAllowed): ?>
                <a href="<?php echo e(route('user.exchange-accounts.index')); ?>" class="btn btn-light btn-md">Manage Exchange API Keys</a>
            <?php endif; ?>
         </div>

        <?php if($errors->any()): ?>
            <div class="alert alert-danger">
                <strong>Check the bot setup</strong>
                <ul class="mb-0 mt-2">
                    <?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <li><?php echo e($error); ?></li>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </ul>
            </div>
        <?php endif; ?>

         <?php if($accounts->isEmpty()): ?>
             <div class="bot-callout bot-callout-warning mb-4">
                 <i class="fas fa-plug mt-1"></i>
                 <div>
                     <strong class="d-block mb-1">Connect Exchange API first</strong>
                     <span>Add and verify an Exchange API key before creating a bot.</span>
                    <?php if(!isset($exchangeAccessAllowed) || $exchangeAccessAllowed): ?>
                        <a href="<?php echo e(route('user.exchange-accounts.create')); ?>" class="alert-link ms-1">Add exchange API key</a>
                    <?php endif; ?>
                 </div>
             </div>
         <?php endif; ?>

        <?php if($botCreateBlockedByPlatform): ?>
            <div class="bot-callout bot-callout-warning mb-4">
                <i class="fas fa-tools mt-1"></i>
                <div>
                    <strong class="d-block mb-1">Exchange platform support is coming soon</strong>
                    <span>Bot creation is temporarily under development because exchange platforms are currently disabled by admin settings. Please check back soon.</span>
                </div>
            </div>
        <?php endif; ?>

        <?php if(!empty($accountRetirementNotices) && count($accountRetirementNotices) > 0): ?>
            <?php $__currentLoopData = $accountRetirementNotices; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $notice): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <div class="bot-callout bot-callout-warning mb-3">
                    <i class="fas fa-triangle-exclamation mt-1"></i>
                    <div>
                        <?php if(($notice['state'] ?? '') === 'creation_blocked'): ?>
                            <strong class="d-block mb-1"><?php echo e($notice['exchange_name']); ?> is in retirement mode</strong>
                            <span>
                                New API keys and bots are disabled for this exchange.
                                <?php if(!is_null($notice['countdown_days'])): ?>
                                    Existing bots can run for <?php echo e(max(0, (int) $notice['countdown_days'])); ?> more day(s).
                                <?php endif; ?>
                            </span>
                        <?php elseif(($notice['state'] ?? '') === 'retired'): ?>
                            <strong class="d-block mb-1"><?php echo e($notice['exchange_name']); ?> is retired</strong>
                            <span>Trading execution is disabled for this exchange.</span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        <?php endif; ?>

    <form id="botWizardForm" action="<?php echo e($isEdit ? route('user.bots.update', $bot) : route('user.bots.store')); ?>"
            method="POST" novalidate
            data-bot-is-edit="<?php echo e($isEdit ? 'true' : 'false'); ?>" data-wizard-build="phase34-allocation-edit-20261014"
            data-selected-symbol="<?php echo e($selectedSymbol ?: 'BTCUSDT'); ?>"
            data-selected-margin-mode="<?php echo e($selectedMarginMode); ?>"
            data-sample-webhook-id="<?php echo e($sampleWebhookId); ?>"
            data-max-fixed-investment="<?php echo e((float) $maxFixedInvestment); ?>"
            data-admin-max-fixed-investment="<?php echo e((float) $adminMaxFixedInvestment); ?>"
            data-plan-max-fixed-investment="<?php echo e(is_null($planMaxFixedInvestment) ? '' : (float) $planMaxFixedInvestment); ?>"
            data-margin-mode-editable="<?php echo e($marginModeEditable ? 'true' : 'false'); ?>"
            data-margin-mode-locked-message="<?php echo e(e($marginModeLockedMessage)); ?>"
            data-max-leverage="<?php echo e((int) $maxLeverage); ?>">
            <?php echo csrf_field(); ?>
            <?php if($isEdit): ?>
                <?php echo method_field('PUT'); ?>
            <?php endif; ?>

            <div class="bot-step-shell">
                <?php if($isLegacyFuturesBot): ?>
                    <div class="bot-callout bot-callout-warning mb-4">
                        <i class="fas fa-triangle-exclamation mt-1"></i>
                        <div>
                            <strong class="d-block mb-1">Legacy futures bot needs review</strong>
                            <span>This bot was created before margin mode was required. Choose isolated or cross and save this bot before it can place new futures trades again.</span>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if($isEdit && !$isSelectedSpotAccount && !$marginModeEditable && $marginModeLockedMessage !== ''): ?>
                    <div class="bot-callout bot-callout-warning mb-4">
                        <i class="fas fa-lock mt-1"></i>
                        <div>
                            <strong class="d-block mb-1">Margin mode is locked right now</strong>
                            <span><?php echo e($marginModeLockedMessage); ?></span>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (! ($isEdit)): ?>
                    <div class="bot-creation-explainer mb-3" role="note">
                        <i class="fas fa-layer-group" aria-hidden="true"></i>
                        <div>
                            <strong>One bot, multiple exchange accounts</strong>
                            <p class="mb-0">One TradingView webhook sends the same bot signal to your selected accounts. Each exchange keeps its own position, investment settings, orders and trading outcome. Execution can succeed on one exchange and fail on another.</p>
                        </div>
                    </div>
                <?php endif; ?>
                <div class="bot-panel bot-step-strip mb-4">
                    <div class="bot-step-nav p-3" aria-label="Bot setup steps">
                        <?php $__currentLoopData = $stepItems; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $step): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <button type="button" class="bot-step-link <?php echo e($index === 0 ? 'active' : ''); ?>"
                                data-step="<?php echo e($index); ?>" data-title="<?php echo e($step[0]); ?>" data-subtitle="<?php echo e($step[1]); ?>"
                                aria-current="<?php echo e($index === 0 ? 'step' : 'false'); ?>" aria-controls="botWizardPanel<?php echo e($index); ?>">
                                <span><?php echo e($index + 1); ?></span>
                                <div>
                                    <?php echo e($step[0]); ?>

                                    <small><?php echo e($step[1]); ?></small>
                                </div>
                            </button>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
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
                                        <label class="form-label bot-label"><?php echo e($isEdit ? 'Primary Exchange Account (locked)' : 'First Exchange Account'); ?></label>
                                        <?php if (! ($isEdit)): ?>
                                            <p class="bot-help mb-2">Choose the first account for symbol and market eligibility. This remains <strong>one logical bot</strong>; the other selected accounts are independent execution targets, not separate bots.</p>
                                        <?php endif; ?>
                                        <select name="exchange_api_key_id" class="form-select form-select-md bot-rich-select" required <?php echo e(($disableCreationInputs || $isEdit) ? 'disabled' : ''); ?>>
                                            <?php $__empty_1 = true; $__currentLoopData = $accounts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $account): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                                <?php
                                                    $exchangeName = $account->exchange->name ?? 'Binance Futures';
                                                    $marketKind = $account->exchange?->isSpotMarket() ? 'spot' : 'futures';
                                                    $exchangeLogo = $account->exchange->logo_url ?? '';
                                                ?>
                                                <option value="<?php echo e($account->id); ?>"
                                                    data-exchange-id="<?php echo e($account->exchange_id); ?>"
                                                    data-exchange-name="<?php echo e($exchangeName); ?>"
                                                    data-logo-url="<?php echo e($exchangeLogo); ?>"
                                                     data-market-kind="<?php echo e($marketKind); ?>"
                                                     data-market-type="<?php echo e($marketKind); ?>"
                                                     data-market-label="<?php echo e($marketKind === 'spot' ? 'Spot' : 'Futures'); ?>"
                                                     data-environment="<?php echo e($account->is_live ? 'live' : 'testnet'); ?>"
                                                     data-allowed-symbols="<?php echo e(implode(',', $account->allowedSymbols())); ?>"
                                                    <?php echo e((int) $selectedAccount === (int) $account->id ? 'selected' : ''); ?>>
                                                    <?php echo e($account->name); ?> (<?php echo e($account->exchange->name ?? 'Binance'); ?> - <?php echo e($account->is_live ? 'Live' : 'Testnet'); ?>)
                                                </option>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                                <option value="">No configured APIs found</option>
                                            <?php endif; ?>
                                        </select>
                                        <?php if($isEdit): ?>
                                            <input type="hidden" name="exchange_api_key_id" value="<?php echo e($bot->exchange_api_key_id); ?>">
                                            <?php if($editExchangeTargets->isNotEmpty()): ?>
                                                <section class="bot-saved-targets mt-3" data-edit-exchange-targets aria-labelledby="botSavedTargetsTitle">
                                                    <div class="bot-saved-targets-heading">
                                                        <div>
                                                            <h6 class="mb-1" id="botSavedTargetsTitle">Connected exchange accounts</h6>
                                                            <p class="bot-help mb-0">All <?php echo e($editExchangeTargets->count()); ?> saved execution targets for this bot. This is a read-only account list.</p>
                                                        </div>
                                                        <span class="bot-allocation-account-pill" data-edit-target-count><?php echo e($editExchangeTargets->count()); ?> <?php echo e($editExchangeTargets->count() === 1 ? 'account' : 'accounts'); ?></span>
                                                    </div>
                                                    <div class="row g-2 bot-saved-targets-grid">
                                                        <?php $__currentLoopData = $editExchangeTargets; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $savedTarget): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                            <?php
                                                                $savedAccount = $savedTarget->exchangeApiKey;
                                                                $savedExchange = $savedAccount?->exchange;
                                                                $savedIsPrimary = (int) $savedTarget->exchange_api_key_id === (int) $bot->exchange_api_key_id;
                                                            ?>
                                                            <div class="col-md-6">
                                                                <div class="bot-saved-target h-100" data-edit-target-id="<?php echo e($savedTarget->id); ?>" data-edit-target-primary="<?php echo e($savedIsPrimary ? 'true' : 'false'); ?>">
                                                                    <div class="bot-saved-target-main">
                                                                        <?php if($savedExchange?->logo_url): ?>
                                                                            <img src="<?php echo e($savedExchange->logo_url); ?>" class="bot-target-icon" width="24" height="24" alt="" loading="lazy">
                                                                        <?php else: ?>
                                                                            <i class="fas fa-building-columns bot-saved-target-fallback-icon" aria-hidden="true"></i>
                                                                        <?php endif; ?>
                                                                        <div class="bot-saved-target-identity">
                                                                            <strong><?php echo e($savedExchange?->displayLabel() ?? $savedExchange?->name ?? 'Exchange unavailable'); ?> — <?php echo e($savedAccount?->name ?? ('Account #' . $savedTarget->exchange_api_key_id . ' unavailable')); ?></strong>
                                                                            <small><?php echo e($savedExchange ? ($savedExchange->isSpotMarket() ? 'Spot' : 'Futures') : 'Market unavailable'); ?> <span aria-hidden="true">·</span> <?php echo e($savedAccount ? ($savedAccount->is_live ? 'LIVE' : 'TESTNET / DEMO') : 'Account unavailable'); ?></small>
                                                                        </div>
                                                                    </div>
                                                                    <div class="bot-saved-target-meta">
                                                                        <span class="bot-saved-target-role"><?php echo e($savedIsPrimary ? 'Primary' : 'Additional'); ?></span>
                                                                        <span class="bot-saved-target-status"><?php echo e($savedTarget->enabled ? 'Enabled' : 'Disabled'); ?></span>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                                    </div>
                                                    <div class="bot-edit-membership-explainer mt-3" role="note">
                                                        <i class="fas fa-lock" aria-hidden="true"></i>
                                                        <div>
                                                            <strong>Why can't I add or remove an exchange here?</strong>
                                                            <p class="mb-0">An exchange target may have open positions, pending orders, copy-trade activity and linked performance history. Adding or removing accounts needs a separate, safely validated membership-change workflow. For now, the saved accounts and trading symbol stay locked; editing shared bot settings does not change trade destinations. Investment and leverage changes have their own independent safety gate.</p>
                                                        </div>
                                                    </div>
                                                </section>
                                            <?php else: ?>
                                                <div class="bot-help mt-2">This legacy bot has no saved execution-target rows. Its primary exchange remains locked.</div>
                                            <?php endif; ?>
                                        <?php elseif($maxExchangeTargets > 1): ?>
                                            <div class="mt-3" data-execution-target-picker data-max-targets="<?php echo e($maxExchangeTargets); ?>">
                                                <label class="form-label bot-label">Other exchange accounts (optional)</label>
                                                <p class="bot-help mb-2">Select additional accounts for the same Spot/Futures market and LIVE or TESTNET/DEMO environment. Each account receives the bot's shared TradingView signals.</p>
                                                <div class="row g-2">
                                                    <?php $__currentLoopData = $accounts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $account): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                        <div class="col-md-6">
                                                            <label class="bot-choice h-100">
                                                                 <input type="checkbox" name="additional_exchange_api_key_ids[]" value="<?php echo e($account->id); ?>"
                                                                 data-market-type="<?php echo e($account->exchange?->isSpotMarket() ? 'spot' : 'futures'); ?>"
                                                                 data-environment="<?php echo e($account->is_live ? 'live' : 'testnet'); ?>"
                                                                 <?php if(in_array((int) $account->id, array_map('intval', old('additional_exchange_api_key_ids', [])), true)): echo 'checked'; endif; ?>>
                                                                <div>
                                                                    <strong class="bot-target-picker-title">
                                                                        <?php if($account->exchange?->logo_url): ?>
                                                                            <img src="<?php echo e($account->exchange->logo_url); ?>" alt="" class="bot-target-icon" width="24" height="24" loading="lazy">
                                                                        <?php endif; ?>
                                                                        <?php echo e($account->exchange->displayLabel() ?? $account->exchange->name ?? 'Exchange'); ?>

                                                                    </strong>
                                                                    <span><?php echo e($account->name); ?> · <?php echo e($account->is_live ? 'LIVE' : 'TESTNET / DEMO'); ?> · <?php echo e($account->exchange?->isSpotMarket() ? 'Spot' : 'Futures'); ?></span>
                                                                    <span class="bot-help" data-execution-target-reason hidden></span>
                                                                </div>
                                                            </label>
                                                        </div>
                                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                                </div>
                                                <div class="bot-target-count mt-2" role="status" aria-live="polite"><strong><span data-execution-target-count>1</span> / <?php echo e($maxExchangeTargets); ?></strong> accounts selected. Investment and P&amp;L remain separate for each.</div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-md-12">
                                        <label class="form-label bot-label">Trading Symbol</label>
                                        <?php if($isEdit): ?>
                                            <select name="symbol" class="form-select form-select-md bot-rich-select" required disabled aria-disabled="true">
                                                <?php $__empty_1 = true; $__currentLoopData = $symbolOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $symbolOption): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                                    <option value="<?php echo e($symbolOption['value']); ?>"
                                                        data-logo-url="<?php echo e($symbolOption['logo_url'] ?? ''); ?>"
                                                        data-ranking="<?php echo e($symbolOption['ranking'] ?? ''); ?>"
                                                        data-name="<?php echo e($symbolOption['name'] ?? $symbolOption['value']); ?>"
                                                        data-exchange-id="<?php echo e($symbolOption['exchange_id'] ?? ''); ?>"
                                                        data-exchange-ids="<?php echo e(implode(',', $symbolOption['exchange_ids'] ?? [])); ?>"
                                                        <?php echo e($selectedSymbol === $symbolOption['value'] ? 'selected' : ''); ?>>
                                                        <?php echo e($symbolOption['value']); ?>

                                                    </option>
                                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                                    <option value="" disabled selected>No symbols available</option>
                                                <?php endif; ?>
                                            </select>
                                            <input type="hidden" name="symbol" value="<?php echo e($bot->symbol); ?>">
                                            <div class="bot-help mt-1">Trading symbol is locked after the bot is created.</div>
                                        <?php else: ?>
                                            <select name="symbol" class="form-select form-select-md bot-rich-select" required <?php if($disableCreationInputs): ?> disabled aria-disabled="true" <?php endif; ?>>
                                                <?php $__empty_1 = true; $__currentLoopData = $symbolOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $symbolOption): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                                    <option value="<?php echo e($symbolOption['value']); ?>"
                                                        data-logo-url="<?php echo e($symbolOption['logo_url'] ?? ''); ?>"
                                                        data-ranking="<?php echo e($symbolOption['ranking'] ?? ''); ?>"
                                                        data-name="<?php echo e($symbolOption['name'] ?? $symbolOption['value']); ?>"
                                                        data-exchange-id="<?php echo e($symbolOption['exchange_id'] ?? ''); ?>"
                                                        data-exchange-ids="<?php echo e(implode(',', $symbolOption['exchange_ids'] ?? [])); ?>"
                                                        <?php echo e($selectedSymbol === $symbolOption['value'] ? 'selected' : ''); ?>>
                                                        <?php echo e($symbolOption['value']); ?>

                                                    </option>
                                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                                    <option value="" disabled selected>No symbols available</option>
                                                <?php endif; ?>
                                            </select>
                                            <div class="bot-help mt-1" id="symbolAvailabilityHelp">Symbols must match your exchange configuration.</div>
                                            <div class="bot-help mt-1">Each exchange account can have only one enabled bot per symbol. Pause the existing bot before creating or enabling another one for the same symbol.</div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label bot-label" for="parent-trade-symbols">Parent Coin Selection (optional)</label>
                                        <?php
                                            $parentCoinSelection = old('trade_symbol_allowlist', $bot->trade_symbol_allowlist ?? []);
                                        ?>
                                        <input type="hidden" name="trade_symbol_allowlist" value="" <?php if($disableCreationInputs): echo 'disabled'; endif; ?>>
                                        <select id="parent-trade-symbols" name="trade_symbol_allowlist[]" class="form-select" multiple size="5" <?php if($disableCreationInputs): ?> disabled <?php endif; ?>>
                                            <?php $__currentLoopData = $symbolOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $option): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <option value="<?php echo e($option['value']); ?>" <?php if(in_array($option['value'], (array) $parentCoinSelection, true)): echo 'selected'; endif; ?>><?php echo e($option['value']); ?></option>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                        </select>
                                        <div class="form-text">Leave empty for the primary symbol only. Include the primary symbol in any selection. Multi-symbol execution is not yet active: until symbol-isolated order execution is implemented, only the primary Trading Symbol above can execute.</div>
                                        <?php $__errorArgs = ['trade_symbol_allowlist'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><small class="text-danger"><?php echo e($message); ?></small><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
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
                                            value="<?php echo e(old('name', $bot->name ?? '')); ?>" placeholder="BTC trading bot" required>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label bot-label">Description</label>
                                        <textarea name="description" class="form-control" rows="3"
                                            placeholder="Optional notes"><?php echo e(old('description', $bot->description ?? '')); ?></textarea>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label bot-label">Bot Type</label>
                                    </div>
                                    <?php $__currentLoopData = $botTypeOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $option): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <div class="col-md-6">
                                            <label class="bot-choice" data-bot-choice="<?php echo e($option['value']); ?>">
                                                <input type="radio" name="bot_type" value="<?php echo e($option['value']); ?>"
                                                    <?php echo e($selectedBotType === $option['value'] ? 'checked' : ''); ?>>
                                                <div>
                                                    <strong><?php echo e($option['label']); ?></strong>
                                                    <span><?php echo e($option['description']); ?></span>
                                                </div>
                                            </label>
                                        </div>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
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
                                        <?php if($isEdit): ?>
                                            <div class="bot-allocation-edit-notice mb-3" role="note">
                                                <i class="fas fa-circle-info" aria-hidden="true"></i>
                                                <span><strong>Editing exchange allocations:</strong> Changes to investment, leverage or compounding require a paused bot, no open or unresolved positions or executions, fully synchronized targets and successful read-only position verification on every selected exchange. If any check fails, the entire allocation update is rejected. Shared settings can still be edited. Exchange accounts and the symbol remain locked.</span>
                                            </div>
                                        <?php endif; ?>
                                        <div class="row g-3">
                                            <?php $__currentLoopData = $accounts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $account): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <?php
                                                    $target = $targetModelsByAccount->get($account->id);
                                                    $marketKind = $account->exchange?->isSpotMarket() ? 'spot' : 'futures';
                                                    $targetLeverage = max(1, (int) old("execution_target_configs.{$account->id}.leverage", $target?->leverage ?? ($account->id == $selectedAccount ? ($bot->leverage ?? 1) : 1)));
                                                    $targetOrderSize = (float) ($target?->order_size ?? ($account->id == $selectedAccount ? ($bot->order_size ?? 25) : 25));
                                                    $targetInvestmentValue = $marketKind === 'spot' ? $targetOrderSize : $targetOrderSize / $targetLeverage;
                                                    $targetInvestmentType = old("execution_target_configs.{$account->id}.investment_type", $target?->investment_type ?? ($account->id == $selectedAccount ? ($bot->investment_type ?? 'Fixed') : 'Fixed'));
                                                    $targetCompoundingPercentage = old("execution_target_configs.{$account->id}.compounding_percentage", $target?->compounding_percentage ?? ($targetInvestmentType === 'Compounding' ? 100 : 0));
                                                    $targetSelected = in_array((int) $account->id, $selectedTargetIds, true);
                                                ?>
                                                <?php if(!$isEdit || $target): ?>
                                                    <div class="col-12 bot-investment-list-item" data-target-investment-card
                                                        data-account-id="<?php echo e($account->id); ?>"
                                                        data-market-kind="<?php echo e($marketKind); ?>"
                                                        data-account-label="<?php echo e($account->exchange->displayLabel() ?? $account->exchange->name ?? 'Exchange'); ?> — <?php echo e($account->name); ?>"
                                                        data-market-label="<?php echo e($marketKind === 'spot' ? 'Spot' : 'Futures'); ?>"
                                                        data-environment="<?php echo e($account->is_live ? 'Live' : 'Testnet'); ?>"
                                                        data-configured="<?php echo e($targetSelected ? 'true' : 'false'); ?>"
                                                        <?php if(!$targetSelected): ?> hidden <?php endif; ?>>
                                                        <section class="bot-investment-account">
                                                            <div class="w-100">
                                                                <div class="bot-target-config-heading bot-investment-account-heading mb-3">
                                                                    <strong class="bot-target-config-name">
                                                                        <?php if($account->exchange?->logo_url): ?>
                                                                            <img src="<?php echo e($account->exchange->logo_url); ?>" alt="" class="bot-target-icon" width="26" height="26" loading="lazy">
                                                                        <?php endif; ?>
                                                                        <?php echo e($account->exchange->displayLabel() ?? $account->exchange->name ?? 'Exchange'); ?> — <?php echo e($account->name); ?>

                                                                    </strong>
                                                                    <span class="bot-investment-account-meta"><?php echo e($marketKind === 'spot' ? 'Spot' : 'Futures'); ?> <span aria-hidden="true">·</span> <?php echo e($account->is_live ? 'LIVE' : 'TESTNET / DEMO'); ?></span>
                                                                </div>
                                                                <?php if (! ($isEdit)): ?>
                                                                    <div class="bot-target-entry-preview mb-3" aria-live="polite">
                                                                        <span>Configured entry notional</span> <strong data-target-entry-notional>—</strong>
                                                                    </div>
                                                                <?php endif; ?>
                                                                <div class="row g-3">
                                                                    <div class="col-md-6">
                                                                        <label class="form-label bot-label">Investment Type</label>
                                                                        <select name="execution_target_configs[<?php echo e($account->id); ?>][investment_type]" class="form-select" data-target-investment-type <?php if(!$targetSelected): echo 'disabled'; endif; ?>>
                                                                            <option value="Fixed" <?php if($targetInvestmentType === 'Fixed'): echo 'selected'; endif; ?>>Fixed</option>
                                                                            <option value="Compounding" <?php if($targetInvestmentType === 'Compounding'): echo 'selected'; endif; ?>>Compounding</option>
                                                                        </select>
                                                                        <?php $__errorArgs = ["execution_target_configs.{$account->id}.investment_type"];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><small class="text-danger"><?php echo e($message); ?></small><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                                                                    </div>
                                                                    <div class="col-md-6">
                                                                        <label class="form-label bot-label"><?php echo e($marketKind === 'spot' ? 'Quote Spend' : 'Initial Margin'); ?> (USDT)</label>
                                                                        <input type="number" step="0.00000001" min="<?php echo e($minParentMargin); ?>" <?php if($maxFixedInvestment > 0): ?> max="<?php echo e($maxFixedInvestment); ?>" <?php endif; ?>
                                                                            name="execution_target_configs[<?php echo e($account->id); ?>][investment_value]"
                                                                            value="<?php echo e(old("execution_target_configs.{$account->id}.investment_value", $targetInvestmentValue)); ?>"
                                                                            class="form-control" data-target-investment-value <?php if(!$targetSelected): echo 'disabled'; endif; ?> required>
                                                                        <?php $__errorArgs = ["execution_target_configs.{$account->id}.investment_value"];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><small class="text-danger"><?php echo e($message); ?></small><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                                                                    </div>
                                                                    <div class="col-md-6" data-target-compounding <?php if($targetInvestmentType !== 'Compounding'): ?> hidden <?php endif; ?>>
                                                                        <label class="form-label bot-label">Compounding Percentage</label>
                                                                        <div class="input-group">
                                                                            <input type="number" step="0.01" min="0" max="100"
                                                                                name="execution_target_configs[<?php echo e($account->id); ?>][compounding_percentage]"
                                                                                value="<?php echo e($targetCompoundingPercentage); ?>" class="form-control"
                                                                                data-target-compounding-percentage <?php if(!$targetSelected): echo 'disabled'; endif; ?>>
                                                                            <span class="input-group-text">%</span>
                                                                        </div>
                                                                        <?php $__errorArgs = ["execution_target_configs.{$account->id}.compounding_percentage"];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><small class="text-danger"><?php echo e($message); ?></small><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                                                                    </div>
                                                                    <div class="col-md-6" data-target-leverage <?php if($marketKind === 'spot'): ?> hidden <?php endif; ?>>
                                                                        <label class="form-label bot-label">Leverage</label>
                                                                        <?php if($marketKind === 'spot'): ?>
                                                                            <input type="hidden" name="execution_target_configs[<?php echo e($account->id); ?>][leverage]" value="1" data-target-leverage-input <?php if(!$targetSelected): echo 'disabled'; endif; ?>>
                                                                            <div class="bot-help">Spot uses fixed 1x sizing.</div>
                                                                        <?php else: ?>
                                                                            <input type="number" min="1" max="<?php echo e($maxLeverage); ?>"
                                                                                name="execution_target_configs[<?php echo e($account->id); ?>][leverage]"
                                                                                value="<?php echo e($targetLeverage); ?>" class="form-control"
                                                                                data-target-leverage-input <?php if(!$targetSelected): echo 'disabled'; endif; ?> required>
                                                                            <?php $__errorArgs = ["execution_target_configs.{$account->id}.leverage"];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><small class="text-danger"><?php echo e($message); ?></small><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                                                                        <?php endif; ?>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </section>
                                                    </div>
                                                <?php endif; ?>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                        </div>
                                    </div>
                                    <div class="col-md-6" id="marginModeSection">
                                        <label class="form-label bot-label">Margin Mode</label>
                                        <select
                                            name="margin_mode"
                                            id="marginModeInput"
                                            class="form-select form-select-md"
                                            <?php echo e((!$marginModeEditable && !$isSelectedSpotAccount) ? 'disabled' : ''); ?>>
                                            <option value="isolated" <?php echo e($selectedMarginMode === 'isolated' ? 'selected' : ''); ?>>Isolated</option>
                                            <option value="cross" <?php echo e($selectedMarginMode === 'cross' ? 'selected' : ''); ?>>Cross</option>
                                        </select>
                                        <?php if(!$marginModeEditable && !$isSelectedSpotAccount): ?>
                                            <input type="hidden" name="margin_mode" value="<?php echo e($selectedMarginMode); ?>">
                                        <?php endif; ?>
                                        <div class="bot-help mt-1" id="marginModeHelp">Choose how this futures bot manages margin on the exchange.</div>
                                    </div>
                                    <div class="d-none" aria-hidden="true">
                                        <label id="investmentValueLabel"></label>
                                        <div id="investmentValueHelp"></div>
                                        <input type="hidden" name="investment_type" value="<?php echo e(old('investment_type', $bot->investment_type ?? 'Fixed')); ?>">
                                        <div id="compoundingPercentageSection">
                                            <input type="number" name="compounding_percentage" id="compoundingPercentageInput" value="<?php echo e(old('compounding_percentage', $bot->compounding_percentage ?? 0)); ?>">
                                            <div id="compoundingPercentageHelp"></div>
                                        </div>
                                        <input type="number" name="investment_value" value="<?php echo e(old('investment_value', 25)); ?>">
                                        <div id="leverageSection">
                                            <input type="number" name="leverage" id="leverageInput" value="<?php echo e(old('leverage', $bot->leverage ?? 1)); ?>">
                                            <div id="leverageHelp"></div>
                                        </div>
                                        <input type="hidden" name="order_size" id="orderSizeInput" value="<?php echo e(old('order_size', $bot->order_size ?? '')); ?>">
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
                                        <input id="webhookUrl" class="form-control form-control-md bot-copy-field" value="<?php echo e($sampleWebhookUrl); ?>" readonly>
                                        <button class="btn btn-light bot-copy" type="button" data-copy-target="webhookUrl">Copy URL</button>
                                    </div>
                                    <?php if($isEdit): ?>
                                        <div class="bot-help mt-1">Use this private webhook URL in your TradingView alert.</div>
                                    <?php else: ?>
                                        <div class="bot-help mt-1">The final private webhook url is generated after saving.</div>
                                    <?php endif; ?>
                                </div>

                                <?php if($isEdit): ?>
                                    <div class="mb-3">
                                        <label class="form-label bot-label">TradingView Message Template (JSON)</label>
                                        <textarea id="samplePayload" class="bot-code-box" rows="6" readonly>{"alert_id":"{{strategy.order.id}}","timestamp":"{{timenow}}","symbol":"{{ticker}}","message":"{{strategy.order.alert_message}}","side":"{{strategy.order.action}}","webhook_id":"<?php echo e($sampleWebhookId); ?>"}</textarea>
                                        <div class="bot-help mt-2">Paste this directly into the message box in your TradingView alert popup.</div>
                                    </div>

                                    <button class="btn btn-light bot-copy" type="button" data-copy-target="samplePayload">Copy Template</button>
                                <?php endif; ?>

                                <div class="bot-callout mt-4">
                                    <i class="fas fa-circle-info mt-1"></i>
                                    <div>
                                        <strong class="d-block mb-1" id="webhookChecklistTitle">TradingView setup checklist</strong>
                                        <ol class="mb-0 ps-3" id="botChecklist">
                                            <li>Use a TradingView plan that supports webhooks.</li>
                                            <li>In Strategy Properties, set the order size to <strong>100</strong> and choose <strong>% of equity</strong>.</li>
                                            <?php if($isEdit): ?>
                                                <li>Create the alert, paste the real webhook URL, then use the sample payloads below for your open and close alerts.</li>
                                                <li>Keep a stable <code>alert_id</code> per TradingView order (example: <code>{{strategy.order.id}}</code>) and always send <code>timestamp</code> using <code>{{timenow}}</code>. Duplicate protection now checks alert_id + timestamp together.</li>
                                            <?php else: ?>
                                                <li>Save the bot first to generate its private webhook URL.</li>
                                                <li>After saving, open Edit Bot to copy the real webhook URL and sample open/close alert JSON.</li>
                                            <?php endif; ?>
                                            <li>The bot accepts TradingView symbols like <code>BINANCE:<?php echo e($selectedSymbol); ?>.P</code> and normalizes them to the exchange symbol.</li>
                                        </ol>
                                    </div>
                                </div>

                                <?php if($isEdit): ?>
                                    <div class="row g-3 mt-1">
                                        <div class="col-md-6">
                                            <label class="form-label bot-label">Example Open Alerts</label>
                                            <textarea id="openAlertExamples" class="bot-code-box" rows="9" readonly><?php echo e($sampleOpenAlert); ?></textarea>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label bot-label">Example Close Alerts</label>
                                            <textarea id="closeAlertExamples" class="bot-code-box" rows="9" readonly><?php echo e($sampleCloseAlert); ?></textarea>
                                        </div>
                                    </div>
                                <?php endif; ?>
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

                                <?php if($isEdit): ?>
                                    <div class="bot-review-confirmation bot-review-confirmation-edit" role="note">
                                        <i class="fas fa-circle-info" aria-hidden="true"></i>
                                        <div><strong>Save changes to this bot</strong><p class="mb-0">The bot keeps its current active or paused status. Allocation changes require a paused, flat, fully synchronized bot and read-only verification of each exchange account. Saving does not place orders or automatically resume a paused bot.</p></div>
                                    </div>
                                <?php else: ?>
                                    <div class="bot-review-confirmation" role="note">
                                        <i class="fas fa-shield-alt" aria-hidden="true"></i>
                                        <div><strong>Save enables the bot</strong><p class="mb-0">After you create the bot, configure its private TradingView webhook. Valid alerts may initiate trades independently on the selected accounts.</p></div>
                                    </div>
                                    <?php echo $__env->make('user.bots.partials.risk-consent', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                                <?php endif; ?>
                            </div>

                            <div class="bot-wizard-actions">
                                <button type="button" class="btn btn-light" id="botPrevStep">Back</button>
                                <div class="bot-card-actions">
                                    <button type="button" class="btn btn-primary" id="botNextStep">Next</button>
                                    <button type="submit" class="btn btn-primary d-none" id="botSubmit"
                                        data-processing-submit
                                        data-default-text="<?php echo e($isEdit ? 'Save Changes' : 'Save Bot'); ?>"
                                        data-processing-text="Processing..."
                                        <?php echo e($disableCreationInputs ? 'disabled' : ''); ?>>
                                        <?php echo e($isEdit ? 'Save Changes' : 'Save Bot'); ?>

                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('user.bots.partials.ui-styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('user.bots.partials.copy-script', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

<?php $__env->startPush('scripts'); ?>
    <?php echo app('Illuminate\Foundation\Vite')('resources/js/bot-create.js'); ?>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\create.blade.php ENDPATH**/ ?>