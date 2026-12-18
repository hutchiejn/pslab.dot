@extends('user.layouts.app')

@php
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
@endphp

@section('title', $pageTitle)
@section('back', route('user.exchange-accounts.index'))

@section('content')
    <div class="bot-ui">
        <div class="bot-hero">
            <div>
                <span class="bot-eyebrow"><i class="fas fa-shield-alt"></i> Exchange Account Setup</span>
                <h5 class="mb-2">{{ $pageTitle }}</h5>
                <p class="mb-0">{{ $isEdit ? 'Update account settings or rotate its API credentials.' : 'Connect and verify the exchange account your TradingView bots will trade from.' }}</p>
            </div>
            <a href="{{ route('user.exchange-accounts.index') }}" class="btn btn-light btn-md">Manage Exchange API Keys</a>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger">
                <strong>Check the form</strong>
                <ul class="mb-0 mt-2">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (!$isEdit && !$hasAnyExchangeCreationMode)
            <div class="bot-callout bot-callout-warning mb-4">
                <i class="fas fa-tools mt-1"></i>
                <div>
                    <strong class="d-block mb-1">{{ $hasCreatableExchangeChoices ? 'Coming soon' : 'No exchange available for this plan' }}</strong>
                    <span>
                        {{ $hasCreatableExchangeChoices
                            ? 'Exchange account creation is currently under development. Please check back soon.'
                            : 'Your current subscription plan does not include any exchange for bot account creation yet.' }}
                    </span>
                </div>
            </div>
        @endif

        <form
            action="{{ $isEdit ? route('user.exchange-accounts.update', $account) : route('user.exchange-accounts.store') }}"
            method="POST"
            autocomplete="off"
            data-exchange-account-fields="true"
            data-passphrase-required-exchange-ids='@json($passphraseRequiredExchangeIds)'>
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <div class="bot-panel">
                <div class="bot-panel-header">
                    <div>
                        <h6 class="bot-panel-title mb-1">Connection Details</h6>
                        <p class="bot-panel-subtitle mb-0">{{ $isEdit ? 'Changes apply to every bot using this account.' : 'The connection is tested before its encrypted credentials are saved.' }}</p>
                    </div>
                </div>

                <div class="bot-panel-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="exchangeAccountName">Connection Name</label>
                            <input id="exchangeAccountName" type="text" name="name" class="form-control"
                                value="{{ old('name', $isEdit ? $account->name : '') }}" placeholder="Binance Futures" required>
                            <div class="form-text">Use a name you will recognize in the bot setup page.</div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="exchangeAccountDescription">Description</label>
                            <input id="exchangeAccountDescription" type="text" name="description" class="form-control"
                                value="{{ old('description', $isEdit ? $account->description : '') }}" placeholder="Optional notes">
                        </div>
                    </div>

                    <div class="row g-3 mt-1" data-exchange-mode-options='@json($exchangeModeOptions)'>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="exchangeAccountExchange">Exchange Type</label>
                            @if ($isReadOnlyDisabledMode)
                                <input type="hidden" name="exchange_id" value="{{ $selectedExchangeId }}">
                                <input id="exchangeAccountExchange" type="text" class="form-control"
                                    value="{{ optional($account->exchange)->name }}" readonly>
                            @else
                                <select id="exchangeAccountExchange" name="exchange_id" class="form-select bot-rich-select"
                                    required data-exchange-select="true" @disabled(!$isEdit && !$hasAnyExchangeCreationMode)>
                                    <option value="" disabled data-name="Select Exchange Type" data-market-label="Required"
                                        {{ $selectedExchangeId === '' ? 'selected' : '' }}>Select Exchange Type</option>
                                    @foreach ($availableExchanges as $exchange)
                                        @php
                                            $exchangeModeCount = count($exchangeModeOptions[(string) $exchange->id] ?? []);
                                            $isComingSoonExchange = $exchangeModeCount === 0;
                                        @endphp
                                        <option value="{{ $exchange->id }}"
                                            data-logo-url="{{ $exchange->logo_url ?? '' }}"
                                            @if (!$isComingSoonExchange) data-name="{{ $exchange->name }}" @endif
                                            data-market-label="{{ $isComingSoonExchange ? 'Coming soon' : 'Available' }}"
                                            data-requires-passphrase="{{ in_array((int) $exchange->id, $passphraseRequiredExchangeIds, true) ? 'true' : 'false' }}"
                                            {{ $selectedExchangeId === (string) $exchange->id ? 'selected' : '' }}
                                            @if ($isComingSoonExchange) data-coming-soon="true" @endif>
                                            {{ $exchange->name }}
                                        </option>
                                    @endforeach
                                </select>
                            @endif
                            <div class="form-text">{{ $isEdit ? 'Choose where these credentials will trade.' : 'Use a different exchange account or sub-account for every additional connection.' }}</div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="exchangeAccountMode">Mode</label>
                            @if ($isReadOnlyDisabledMode)
                                <input type="hidden" name="mode" value="{{ $selectedMode }}" data-mode-readonly="true">
                                <input id="exchangeAccountMode" type="text" class="form-control"
                                    value="{{ $selectedModeLabel }} (Disabled by admin)" readonly>
                                <div class="form-text mt-2">This account stays visible, but {{ strtolower($selectedModeLabel) }} trading is currently disabled.</div>
                            @else
                                <select id="exchangeAccountMode" name="mode" class="form-select bot-rich-select"
                                    required data-mode-select="true" data-rich-select-search="false"
                                    data-rich-select-empty-text="No modes available" @disabled(!$isEdit && !$hasAnyExchangeCreationMode)>
                                    @forelse ($modeOptions as $modeOption)
                                        <option value="{{ $modeOption['value'] }}"
                                            data-name="{{ ($modeOption['value'] ?? '') === 'live' ? 'Real exchange endpoint' : 'Sandbox exchange endpoint' }}"
                                            {{ $selectedMode === ($modeOption['value'] ?? '') ? 'selected' : '' }}>
                                            {{ $modeOption['label'] }}
                                        </option>
                                    @empty
                                        <option value="" disabled selected>{{ $isEdit ? 'No modes available' : 'Select Exchange Type First' }}</option>
                                    @endforelse
                                </select>
                                <div class="form-text mt-2" data-mode-help-text="true">Only modes enabled by admin are available.</div>
                            @endif
                        </div>
                    </div>

                    <div class="mt-4">
                        <label class="form-label fw-semibold" for="exchangeAccountSymbols">Allowed Symbols</label>
                        <select id="exchangeAccountSymbols" name="allowed_symbols[]"
                            class="form-select bot-symbol-multiselect" multiple
                            size="{{ min(max(count($enabledSymbols), 4), 6) }}"
                            data-symbol-multiselect="true"
                            data-symbol-rich-multiselect="true"
                            data-any-label="Any admin-enabled symbol">
                            @foreach ($symbolOptions as $symbolOption)
                                <option value="{{ $symbolOption['value'] }}"
                                    data-logo-url="{{ $symbolOption['logo_url'] ?? '' }}"
                                    data-name="{{ $symbolOption['name'] ?? $symbolOption['value'] }}"
                                    data-ranking="{{ $symbolOption['ranking'] ?? '' }}"
                                    data-exchange-id="{{ $symbolOption['exchange_id'] ?? '' }}"
                                    data-exchange-ids="{{ implode(',', $symbolOption['exchange_ids'] ?? []) }}"
                                    {{ in_array($symbolOption['value'], $selectedAllowedSymbols, true) ? 'selected' : '' }}>
                                    {{ $symbolOption['value'] }}
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text mt-2">Leave empty to allow any symbol enabled by admin bot settings.</div>
                        @if (count($enabledSymbols) === 0)
                            <div class="form-text text-warning mt-2">No symbols are enabled by admin bot settings yet.</div>
                        @endif
                        <div class="bot-symbol-chip-list mt-2" data-symbol-chip-target="true" aria-live="polite"></div>
                    </div>

                    <div class="mt-4">
                        <label class="form-label fw-semibold" for="{{ $whitelistInputId }}">IP Address to Whitelist</label>
                        <div class="input-group">
                            <input id="{{ $whitelistInputId }}" type="text" class="form-control"
                                value="{{ $exchangeApiKeyWhitelistText !== '' ? $exchangeApiKeyWhitelistText : 'Admin has not configured whitelist IP yet' }}"
                                readonly>
                            <button type="button" class="btn btn-light" title="Copy IP Address to Whitelist"
                                aria-label="Copy IP Address to Whitelist"
                                data-exchange-api-whitelist-copy="true"
                                data-copy-target="{{ $whitelistInputId }}"
                                {{ $exchangeApiKeyWhitelistText === '' ? 'disabled' : '' }}>
                                <i class="fas fa-copy"></i>
                            </button>
                        </div>
                        <div class="form-text">
                            @if ($exchangeApiKeyWhitelistText !== '')
                                {{ $isEdit
                                    ? 'Keep this IP address in the exchange API key whitelist, including before rotating credentials.'
                                    : 'Add this IP address to the exchange API key whitelist before creating the API key.' }}
                            @else
                                Ask admin to add whitelist IPs in Trading Bot Settings before {{ $isEdit ? 'rotating' : 'creating' }} API credentials.
                            @endif
                        </div>
                    </div>

                    <div class="row g-3 mt-1">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="exchangeAccountApiKey">API Key</label>
                            <input id="exchangeAccountApiKey" type="password" name="api_key" class="form-control"
                                placeholder="{{ $isEdit ? 'Leave blank to keep the current API key' : 'Paste API key' }}"
                                @if (!$isEdit) required @endif>
                            @if ($isEdit)
                                <div class="form-text">Enter both the API key and secret only when rotating credentials.</div>
                            @endif
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="exchangeAccountApiSecret">API Secret</label>
                            <input id="exchangeAccountApiSecret" type="password" name="api_secret" class="form-control"
                                placeholder="{{ $isEdit ? 'Leave blank to keep the current API secret' : 'Paste API secret' }}"
                                @if (!$isEdit) required @endif>
                        </div>
                    </div>

                    <div class="mt-3" data-passphrase-field="true">
                        <label class="form-label fw-semibold" for="exchangeAccountPassphrase">API Passphrase</label>
                        <input id="exchangeAccountPassphrase" type="password" name="passphrase" class="form-control"
                            data-passphrase-input="true"
                            placeholder="{{ $isEdit ? 'Leave blank to keep the current passphrase' : 'Paste API passphrase' }}">
                        <div class="form-text">
                            {{ $isEdit
                                ? 'Only enter a passphrase when rotating credentials for an exchange that requires one.'
                                : 'Only required for exchanges that use API passphrase authentication.' }}
                        </div>
                    </div>

                    <div class="alert alert-info d-flex gap-2 mt-4">
                        <i class="fas fa-circle-info mt-1"></i>
                        <div>
                            <strong class="d-block mb-1">{{ $isEdit ? 'Existing bots keep using this account' : 'Your credentials stay on the server' }}</strong>
                            <span>
                                {{ $isEdit
                                    ? 'Account updates apply to every bot connected to this saved exchange account.'
                                    : 'TradingView only receives the bot webhook. Exchange credentials are encrypted before storage.' }}
                            </span>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('user.exchange-accounts.index') }}" class="btn btn-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary"
                            data-processing-submit
                            data-processing-text="Processing..."
                            @disabled(!$isEdit && !$hasAnyExchangeCreationMode)>
                            <i class="fas fa-save me-2"></i>{{ $isEdit ? 'Update Account' : 'Save and Test Connection' }}
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection

@include('user.bots.partials.ui-styles')
