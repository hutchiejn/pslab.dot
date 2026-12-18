@extends('admin.layouts.application')

@section('title', admin_lang('Testing Access'))

@section('content')
    <div class="card custom-card">
        <div class="card-header">
            <h5 class="card-title mb-0">{{ admin_lang('Testing Access') }}</h5>
        </div>
        <div class="card-body">
            @if ($errors->any())
                <div class="alert alert-danger">
                    <strong>{{ admin_lang('Settings were not saved.') }}</strong>
                    <ul class="mb-0 mt-2">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form action="{{ route('admin.trading-bots.testing-access.update') }}" method="POST">
                @csrf
                @php
                    $selectedBotUsers = collect(old('testing_user_allowlist_ids', $botSettings['testing_user_allowlist_ids'] ?? []))
                        ->map(fn ($id) => (int) $id)
                        ->all();

                    $selectedExchangeUsers = collect(old('exchange_development_stage_user_ids', $botSettings['exchange_development_stage_user_ids'] ?? []))
                        ->map(fn ($id) => (int) $id)
                        ->all();
                @endphp

                <div class="row g-4">
                    <div class="col-12">
                        <h6 class="mb-2">{{ admin_lang('Bot Pages Allowlist') }}</h6>
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" name="testing_user_allowlist_enabled" value="1"
                                {{ old('testing_user_allowlist_enabled', !empty($botSettings['testing_user_allowlist_enabled'])) ? 'checked' : '' }}>
                            <label class="form-check-label">{{ admin_lang('Enable Testing User Allowlist') }}</label>
                            <small class="d-block text-muted">When enabled, only selected users can access bot pages.</small>
                        </div>
                        <label class="form-label">{{ admin_lang('Testing Users (Allowed)') }}</label>
                        <select name="testing_user_allowlist_ids[]" class="form-select" multiple size="10">
                            @foreach ($testingUsers as $testingUser)
                                @php
                                    $userLabel = trim(($testingUser->firstname ?? '') . ' ' . ($testingUser->lastname ?? ''));
                                    $userLabel = $userLabel !== '' ? $userLabel : ('User #' . $testingUser->id);
                                @endphp
                                <option value="{{ $testingUser->id }}"
                                    {{ in_array((int) $testingUser->id, $selectedBotUsers, true) ? 'selected' : '' }}>
                                    #{{ $testingUser->id }} - {{ $userLabel }} ({{ $testingUser->email }})
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text">Required when the allowlist toggle is enabled.</div>
                    </div>

                    <div class="col-12">
                        <hr class="my-4">
                        <h6 class="mb-2">{{ admin_lang('Exchange Access (Development Stage)') }}</h6>
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" name="exchange_development_stage_enabled" value="1"
                                {{ old('exchange_development_stage_enabled', !empty($botSettings['exchange_development_stage_enabled'])) ? 'checked' : '' }}>
                            <label class="form-check-label">{{ admin_lang('Enable Exchange Development Stage') }}</label>
                            <small class="d-block text-muted">When enabled, only selected users can access the Exchange API Keys pages on the user side.</small>
                        </div>
                        <label class="form-label">{{ admin_lang('Allowed Users (Exchange)') }}</label>
                        <select name="exchange_development_stage_user_ids[]" class="form-select" multiple size="10">
                            @foreach ($testingUsers as $testingUser)
                                @php
                                    $userLabel = trim(($testingUser->firstname ?? '') . ' ' . ($testingUser->lastname ?? ''));
                                    $userLabel = $userLabel !== '' ? $userLabel : ('User #' . $testingUser->id);
                                @endphp
                                <option value="{{ $testingUser->id }}"
                                    {{ in_array((int) $testingUser->id, $selectedExchangeUsers, true) ? 'selected' : '' }}>
                                    #{{ $testingUser->id }} - {{ $userLabel }} ({{ $testingUser->email }})
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text">Required when exchange development stage is enabled.</div>
                    </div>
                </div>

                <div class="mt-4">
                    <button class="btn btn-primary">{{ admin_lang('Save Settings') }}</button>
                    <a href="{{ route('admin.trading-bots.settings') }}" class="btn btn-secondary">{{ admin_lang('Back to Settings') }}</a>
                </div>
            </form>
        </div>
    </div>
@endsection

