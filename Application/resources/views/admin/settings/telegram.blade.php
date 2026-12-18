@extends('admin.layouts.form')
@section('section', admin_lang('Settings'))
@section('title', admin_lang('Telegram'))
@section('container', 'container-max-lg')
@section('content')
    <form id="vironeer-submited-form" action="{{ route('admin.settings.telegram.update') }}" method="POST">
        @csrf

        <div class="card mb-4">
            <div class="card-header">
                {{ admin_lang('Telegram details') }}
            </div>
            <div class="card-body">
                @if ($telegramSettings['source'] === 'environment' && $telegramSettings['bot_token_configured'])
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2" aria-hidden="true"></i>
                        {{ admin_lang('Environment fallback is active. Saving this form migrates the current Telegram credentials into encrypted database settings.') }}
                    </div>
                @endif

                <div class="mb-3 row">
                    <label class="form-label col-12 col-lg-3 col-form-label" for="telegram-enabled">
                        {{ admin_lang('Status') }}
                    </label>
                    <div class="col col-lg-3">
                        <input type="hidden" name="telegram[enabled]" value="0">
                        <input id="telegram-enabled" type="checkbox" name="telegram[enabled]" value="1"
                            data-toggle="toggle" data-on="{{ admin_lang('Enabled') }}"
                            data-off="{{ admin_lang('Disabled') }}" data-onstyle="success" data-offstyle="secondary"
                            {{ $telegramSettings['enabled'] ? 'checked' : '' }}>
                    </div>
                </div>

                <div class="mb-3 row">
                    <label class="form-label col-12 col-lg-3 col-form-label" for="telegram-bot-token">
                        {{ admin_lang('Bot token') }}
                    </label>
                    <div class="col">
                        <input id="telegram-bot-token" type="password" name="telegram[bot_token]"
                            class="form-control remove-spaces" value="" autocomplete="new-password"
                            aria-describedby="telegram-bot-token-help"
                            placeholder="{{ $telegramSettings['bot_token_configured'] ? admin_lang('Stored securely - leave blank to keep it') : admin_lang('Paste the token provided by BotFather') }}">
                        <small id="telegram-bot-token-help" class="text-muted d-block mt-1">
                            @if ($telegramSettings['bot_token_stored'])
                                <i class="fas fa-lock me-1" aria-hidden="true"></i>
                                {{ admin_lang('Stored encrypted. Leave this field blank to keep the current token.') }}
                            @else
                                {{ admin_lang('The token is encrypted when saved and is never displayed again.') }}
                            @endif
                        </small>
                    </div>
                </div>

                <div class="mb-3 row">
                    <label class="form-label col-12 col-lg-3 col-form-label" for="telegram-bot-username">
                        {{ admin_lang('Bot username') }}
                    </label>
                    <div class="col">
                        <div class="input-group">
                            <span class="input-group-text">@</span>
                            <input id="telegram-bot-username" type="text" name="telegram[bot_username]"
                                class="form-control remove-spaces" value="{{ $telegramSettings['bot_username'] }}"
                                maxlength="32" placeholder="TradelessBot">
                        </div>
                    </div>
                </div>

                <div class="mb-3 row">
                    <label class="form-label col-12 col-lg-3 col-form-label" for="telegram-pairing-ttl">
                        {{ admin_lang('Pairing link lifetime') }}
                    </label>
                    <div class="col">
                        <div class="input-group">
                            <input id="telegram-pairing-ttl" type="number" name="telegram[pairing_ttl_minutes]"
                                class="form-control" min="1" max="60"
                                value="{{ $telegramSettings['pairing_ttl_minutes'] }}" required>
                            <span class="input-group-text">{{ admin_lang('minutes') }}</span>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <label class="form-label col-12 col-lg-3 col-form-label">
                        {{ admin_lang('Configuration source') }}
                    </label>
                    <div class="col d-flex align-items-center">
                        <span class="badge bg-light text-dark border">
                            {{ $telegramSettings['source'] === 'database' ? admin_lang('Encrypted database settings') : admin_lang('Environment settings') }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                {{ admin_lang('Webhook security') }}
            </div>
            <div class="card-body">
                <div class="mb-3 row">
                    <label class="form-label col-12 col-lg-3 col-form-label" for="telegram-webhook-url">
                        {{ admin_lang('Webhook URL') }}
                    </label>
                    <div class="col">
                        <input id="telegram-webhook-url" type="text" class="form-control"
                            value="{{ $telegramSettings['webhook_url'] }}" readonly>
                        <small class="text-muted d-block mt-1">
                            {{ admin_lang('Saving enabled settings registers this HTTPS endpoint with Telegram automatically.') }}
                        </small>
                    </div>
                </div>

                <div class="mb-3 row">
                    <label class="form-label col-12 col-lg-3 col-form-label" for="telegram-secret-fingerprint">
                        {{ admin_lang('Secret fingerprint') }}
                    </label>
                    <div class="col">
                        <div class="input-group">
                            <input id="telegram-secret-fingerprint" type="text" class="form-control"
                                value="{{ $telegramSettings['webhook_secret_configured'] ? $telegramSettings['webhook_secret_fingerprint'] : admin_lang('Not created') }}"
                                readonly>
                            <span class="input-group-text">
                                {{ $telegramSettings['webhook_secret_configured'] ? admin_lang('Protected') : admin_lang('Pending') }}
                            </span>
                        </div>
                        <small class="text-muted d-block mt-1">
                            {{ admin_lang('The actual webhook secret is never displayed.') }}
                        </small>
                    </div>
                </div>

                @if ($telegramSettings['webhook_secret_configured'])
                    <input type="hidden" name="telegram[regenerate_webhook_secret]" value="0">
                    <div class="row">
                        <label class="form-label col-12 col-lg-3 col-form-label" for="telegram-rotate-secret">
                            {{ admin_lang('Rotate webhook secret') }}
                        </label>
                        <div class="col">
                            <div class="form-check">
                                <input id="telegram-rotate-secret" class="form-check-input" type="checkbox"
                                    name="telegram[regenerate_webhook_secret]" value="1"
                                    aria-describedby="telegram-rotate-secret-help">
                                <label class="form-check-label" for="telegram-rotate-secret">
                                    {{ admin_lang('Generate a new secret when settings are saved') }}
                                </label>
                            </div>
                            <small id="telegram-rotate-secret-help" class="text-muted d-block mt-1">
                                {{ admin_lang('Rotation requires Telegram to remain enabled. Telegram receives the new secret first; Tradeless stores it only after Telegram accepts the webhook update.') }}
                            </small>
                        </div>
                    </div>
                @else
                    <div class="alert alert-info mb-0">
                        <i class="fas fa-info-circle me-2" aria-hidden="true"></i>
                        {{ admin_lang('A secure webhook secret will be generated when Telegram is enabled and saved.') }}
                    </div>
                @endif
            </div>
        </div>
    </form>
@endsection
