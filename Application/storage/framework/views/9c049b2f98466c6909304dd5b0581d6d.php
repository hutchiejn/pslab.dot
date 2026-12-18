<?php
    $account = $exchangeApiKey ?? null;
    $isEdit = $account instanceof \App\Models\ExchangeApiKey;
    $creatableExchanges = $creatableExchanges ?? collect();
    $availableExchanges = $isEdit ? ($exchanges ?? collect()) : $creatableExchanges;
    $exchangeModeOptions = $exchangeModeOptions ?? [];
    $passphraseRequiredExchangeIds = $passphraseRequiredExchangeIds ?? [];
    $exchangeApiKeyWhitelistText = trim((string) ($exchangeApiKeyWhitelistText ?? ''));
    $hasCreatableExchangeChoices = $creatableExchanges->isNotEmpty();
    $hasAnyExchangeCreationMode = $creatableExchanges
        ->map(fn ($exchange) => $exchangeModeOptions[(string) $exchange->id] ?? [])
        ->filter(fn ($modes) => is_array($modes) && count($modes) > 0)
        ->isNotEmpty();
    $selectedAllowedSymbols = collect(old('allowed_symbols', $isEdit ? $account->allowedSymbols() : []))
        ->map(fn ($symbol) => strtoupper(trim((string) $symbol)))
        ->filter()
        ->values()
        ->all();
    $selectedExchangeId = (string) old('exchange_id', $isEdit ? $account->exchange_id : '');
    $selectedMode = old('mode', $isEdit && $account->is_live ? 'live' : 'testnet');
    $modeOptions = $exchangeModeOptions[$selectedExchangeId] ?? [];
    $isReadOnlyDisabledMode = $isEdit
        && !collect($modeOptions)->contains(fn ($option) => ($option['value'] ?? null) === $selectedMode);
    $selectedModeLabel = $selectedMode === 'live' ? 'Live' : 'Testnet';
    $pageTitle = $isEdit ? 'Edit Exchange API Key' : 'Add Exchange API Key';
    $whitelistInputId = $isEdit ? 'exchangeApiWhitelistEdit' : 'exchangeApiWhitelistCreate';
?>

<?php $__env->startSection('title', $pageTitle); ?>
<?php $__env->startSection('back', route('user.exchange-accounts.index')); ?>

<?php $__env->startSection('content'); ?>
    <div class="bot-ui">
        <div class="bot-hero">
            <div>
                <span class="bot-eyebrow"><i class="fas fa-shield-alt"></i> Exchange Account Setup</span>
                <h5 class="mb-2"><?php echo e($pageTitle); ?></h5>
                <p class="mb-0"><?php echo e($isEdit ? 'Update account settings or rotate its API credentials.' : 'Connect and verify the exchange account your TradingView bots will trade from.'); ?></p>
            </div>
            <a href="<?php echo e(route('user.exchange-accounts.index')); ?>" class="btn btn-light btn-md">Manage Exchange API Keys</a>
        </div>

        <?php if($errors->any()): ?>
            <div class="alert alert-danger">
                <strong>Check the form</strong>
                <ul class="mb-0 mt-2">
                    <?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <li><?php echo e($error); ?></li>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if(!$isEdit && !$hasAnyExchangeCreationMode): ?>
            <div class="bot-callout bot-callout-warning mb-4">
                <i class="fas fa-tools mt-1"></i>
                <div>
                    <strong class="d-block mb-1"><?php echo e($hasCreatableExchangeChoices ? 'Coming soon' : 'No exchange available for this plan'); ?></strong>
                    <span>
                        <?php echo e($hasCreatableExchangeChoices
                            ? 'Exchange account creation is currently under development. Please check back soon.'
                            : 'Your current subscription plan does not include any exchange for bot account creation yet.'); ?>

                    </span>
                </div>
            </div>
        <?php endif; ?>

        <form
            action="<?php echo e($isEdit ? route('user.exchange-accounts.update', $account) : route('user.exchange-accounts.store')); ?>"
            method="POST"
            autocomplete="off"
            data-exchange-account-fields="true"
            data-passphrase-required-exchange-ids='<?php echo json_encode($passphraseRequiredExchangeIds, 15, 512) ?>'>
            <?php echo csrf_field(); ?>
            <?php if($isEdit): ?>
                <?php echo method_field('PUT'); ?>
            <?php endif; ?>

            <div class="bot-panel">
                <div class="bot-panel-header">
                    <div>
                        <h6 class="bot-panel-title mb-1">Connection Details</h6>
                        <p class="bot-panel-subtitle mb-0"><?php echo e($isEdit ? 'Changes apply to every bot using this account.' : 'The connection is tested before its encrypted credentials are saved.'); ?></p>
                    </div>
                </div>

                <div class="bot-panel-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="exchangeAccountName">Connection Name</label>
                            <input id="exchangeAccountName" type="text" name="name" class="form-control"
                                value="<?php echo e(old('name', $isEdit ? $account->name : '')); ?>" placeholder="Binance Futures" required>
                            <div class="form-text">Use a name you will recognize in the bot setup page.</div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="exchangeAccountDescription">Description</label>
                            <input id="exchangeAccountDescription" type="text" name="description" class="form-control"
                                value="<?php echo e(old('description', $isEdit ? $account->description : '')); ?>" placeholder="Optional notes">
                        </div>
                    </div>

                    <div class="row g-3 mt-1" data-exchange-mode-options='<?php echo json_encode($exchangeModeOptions, 15, 512) ?>'>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="exchangeAccountExchange">Exchange Type</label>
                            <?php if($isReadOnlyDisabledMode): ?>
                                <input type="hidden" name="exchange_id" value="<?php echo e($selectedExchangeId); ?>">
                                <input id="exchangeAccountExchange" type="text" class="form-control"
                                    value="<?php echo e(optional($account->exchange)->name); ?>" readonly>
                            <?php else: ?>
                                <select id="exchangeAccountExchange" name="exchange_id" class="form-select bot-rich-select"
                                    required data-exchange-select="true" <?php if(!$isEdit && !$hasAnyExchangeCreationMode): echo 'disabled'; endif; ?>>
                                    <option value="" disabled data-name="Select Exchange Type" data-market-label="Required"
                                        <?php echo e($selectedExchangeId === '' ? 'selected' : ''); ?>>Select Exchange Type</option>
                                    <?php $__currentLoopData = $availableExchanges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $exchange): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <?php
                                            $exchangeModeCount = count($exchangeModeOptions[(string) $exchange->id] ?? []);
                                            $isComingSoonExchange = $exchangeModeCount === 0;
                                        ?>
                                        <option value="<?php echo e($exchange->id); ?>"
                                            data-logo-url="<?php echo e($exchange->logo_url ?? ''); ?>"
                                            <?php if(!$isComingSoonExchange): ?> data-name="<?php echo e($exchange->name); ?>" <?php endif; ?>
                                            data-market-label="<?php echo e($isComingSoonExchange ? 'Coming soon' : 'Available'); ?>"
                                            data-requires-passphrase="<?php echo e(in_array((int) $exchange->id, $passphraseRequiredExchangeIds, true) ? 'true' : 'false'); ?>"
                                            <?php echo e($selectedExchangeId === (string) $exchange->id ? 'selected' : ''); ?>

                                            <?php if($isComingSoonExchange): ?> data-coming-soon="true" <?php endif; ?>>
                                            <?php echo e($exchange->name); ?>

                                        </option>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </select>
                            <?php endif; ?>
                            <div class="form-text"><?php echo e($isEdit ? 'Choose where these credentials will trade.' : 'Use a different exchange account or sub-account for every additional connection.'); ?></div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="exchangeAccountMode">Mode</label>
                            <?php if($isReadOnlyDisabledMode): ?>
                                <input type="hidden" name="mode" value="<?php echo e($selectedMode); ?>" data-mode-readonly="true">
                                <input id="exchangeAccountMode" type="text" class="form-control"
                                    value="<?php echo e($selectedModeLabel); ?> (Disabled by admin)" readonly>
                                <div class="form-text mt-2">This account stays visible, but <?php echo e(strtolower($selectedModeLabel)); ?> trading is currently disabled.</div>
                            <?php else: ?>
                                <select id="exchangeAccountMode" name="mode" class="form-select bot-rich-select"
                                    required data-mode-select="true" data-rich-select-search="false"
                                    data-rich-select-empty-text="No modes available" <?php if(!$isEdit && !$hasAnyExchangeCreationMode): echo 'disabled'; endif; ?>>
                                    <?php $__empty_1 = true; $__currentLoopData = $modeOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $modeOption): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                        <option value="<?php echo e($modeOption['value']); ?>"
                                            data-name="<?php echo e(($modeOption['value'] ?? '') === 'live' ? 'Real exchange endpoint' : 'Sandbox exchange endpoint'); ?>"
                                            <?php echo e($selectedMode === ($modeOption['value'] ?? '') ? 'selected' : ''); ?>>
                                            <?php echo e($modeOption['label']); ?>

                                        </option>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                        <option value="" disabled selected><?php echo e($isEdit ? 'No modes available' : 'Select Exchange Type First'); ?></option>
                                    <?php endif; ?>
                                </select>
                                <div class="form-text mt-2" data-mode-help-text="true">Only modes enabled by admin are available.</div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mt-4">
                        <label class="form-label fw-semibold" for="exchangeAccountSymbols">Allowed Symbols</label>
                        <select id="exchangeAccountSymbols" name="allowed_symbols[]"
                            class="form-select bot-symbol-multiselect" multiple
                            size="<?php echo e(min(max(count($enabledSymbols), 4), 6)); ?>"
                            data-symbol-multiselect="true"
                            data-symbol-rich-multiselect="true"
                            data-any-label="Any admin-enabled symbol">
                            <?php $__currentLoopData = $symbolOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $symbolOption): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($symbolOption['value']); ?>"
                                    data-logo-url="<?php echo e($symbolOption['logo_url'] ?? ''); ?>"
                                    data-name="<?php echo e($symbolOption['name'] ?? $symbolOption['value']); ?>"
                                    data-ranking="<?php echo e($symbolOption['ranking'] ?? ''); ?>"
                                    data-exchange-id="<?php echo e($symbolOption['exchange_id'] ?? ''); ?>"
                                    data-exchange-ids="<?php echo e(implode(',', $symbolOption['exchange_ids'] ?? [])); ?>"
                                    <?php echo e(in_array($symbolOption['value'], $selectedAllowedSymbols, true) ? 'selected' : ''); ?>>
                                    <?php echo e($symbolOption['value']); ?>

                                </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <div class="form-text mt-2">Leave empty to allow any symbol enabled by admin bot settings.</div>
                        <?php if(count($enabledSymbols) === 0): ?>
                            <div class="form-text text-warning mt-2">No symbols are enabled by admin bot settings yet.</div>
                        <?php endif; ?>
                        <div class="bot-symbol-chip-list mt-2" data-symbol-chip-target="true" aria-live="polite"></div>
                    </div>

                    <div class="mt-4">
                        <label class="form-label fw-semibold" for="<?php echo e($whitelistInputId); ?>">IP Address to Whitelist</label>
                        <div class="input-group">
                            <input id="<?php echo e($whitelistInputId); ?>" type="text" class="form-control"
                                value="<?php echo e($exchangeApiKeyWhitelistText !== '' ? $exchangeApiKeyWhitelistText : 'Admin has not configured whitelist IP yet'); ?>"
                                readonly>
                            <button type="button" class="btn btn-light" title="Copy IP Address to Whitelist"
                                aria-label="Copy IP Address to Whitelist"
                                data-exchange-api-whitelist-copy="true"
                                data-copy-target="<?php echo e($whitelistInputId); ?>"
                                <?php echo e($exchangeApiKeyWhitelistText === '' ? 'disabled' : ''); ?>>
                                <i class="fas fa-copy"></i>
                            </button>
                        </div>
                        <div class="form-text">
                            <?php if($exchangeApiKeyWhitelistText !== ''): ?>
                                <?php echo e($isEdit
                                    ? 'Keep this IP address in the exchange API key whitelist, including before rotating credentials.'
                                    : 'Add this IP address to the exchange API key whitelist before creating the API key.'); ?>

                            <?php else: ?>
                                Ask admin to add whitelist IPs in Trading Bot Settings before <?php echo e($isEdit ? 'rotating' : 'creating'); ?> API credentials.
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="row g-3 mt-1">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="exchangeAccountApiKey">API Key</label>
                            <input id="exchangeAccountApiKey" type="password" name="api_key" class="form-control"
                                placeholder="<?php echo e($isEdit ? 'Leave blank to keep the current API key' : 'Paste API key'); ?>"
                                <?php if(!$isEdit): ?> required <?php endif; ?>>
                            <?php if($isEdit): ?>
                                <div class="form-text">Enter both the API key and secret only when rotating credentials.</div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="exchangeAccountApiSecret">API Secret</label>
                            <input id="exchangeAccountApiSecret" type="password" name="api_secret" class="form-control"
                                placeholder="<?php echo e($isEdit ? 'Leave blank to keep the current API secret' : 'Paste API secret'); ?>"
                                <?php if(!$isEdit): ?> required <?php endif; ?>>
                        </div>
                    </div>

                    <div class="mt-3" data-passphrase-field="true">
                        <label class="form-label fw-semibold" for="exchangeAccountPassphrase">API Passphrase</label>
                        <input id="exchangeAccountPassphrase" type="password" name="passphrase" class="form-control"
                            data-passphrase-input="true"
                            placeholder="<?php echo e($isEdit ? 'Leave blank to keep the current passphrase' : 'Paste API passphrase'); ?>">
                        <div class="form-text">
                            <?php echo e($isEdit
                                ? 'Only enter a passphrase when rotating credentials for an exchange that requires one.'
                                : 'Only required for exchanges that use API passphrase authentication.'); ?>

                        </div>
                    </div>

                    <div class="alert alert-info d-flex gap-2 mt-4">
                        <i class="fas fa-circle-info mt-1"></i>
                        <div>
                            <strong class="d-block mb-1"><?php echo e($isEdit ? 'Existing bots keep using this account' : 'Your credentials stay on the server'); ?></strong>
                            <span>
                                <?php echo e($isEdit
                                    ? 'Account updates apply to every bot connected to this saved exchange account.'
                                    : 'TradingView only receives the bot webhook. Exchange credentials are encrypted before storage.'); ?>

                            </span>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="<?php echo e(route('user.exchange-accounts.index')); ?>" class="btn btn-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary"
                            data-processing-submit
                            data-processing-text="Processing..."
                            <?php if(!$isEdit && !$hasAnyExchangeCreationMode): echo 'disabled'; endif; ?>>
                            <i class="fas fa-save me-2"></i><?php echo e($isEdit ? 'Update Account' : 'Save and Test Connection'); ?>

                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('user.bots.partials.ui-styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\exchange-accounts\create.blade.php ENDPATH**/ ?>