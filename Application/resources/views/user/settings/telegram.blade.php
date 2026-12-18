@extends('user.layouts.app')
@section('title', 'Telegram Settings')
@section('container', 'dash-container-small')
@section('content')
    @php($isConnected = $connection && $connection->is_active)
    <div class="settings telegram-settings">
        <div class="row g-3">
            @include('user.includes.settings-sidebar')
            <div class="col-lg-8 col-xxl-9">
                <div class="card-v p-0">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <h6 class="mb-0">Telegram Notifications</h6>
                        </div>
                        <div class="settings-box-body p-4">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                                <div>
                                    <div class="small text-muted mb-1">Status</div>
                                    @if ($isConnected)
                                        <span class="badge bg-success">Connected</span>
                                    @else
                                        <span class="badge bg-secondary">Not Connected</span>
                                    @endif
                                </div>
                                @if ($isConnected && $connection->telegram_username)
                                    <div class="text-end">
                                        <div class="small text-muted mb-1">Telegram account</div>
                                        <div class="fw-semibold">{{ '@' . $connection->telegram_username }}</div>
                                    </div>
                                @endif
                            </div>

                            <p class="text-muted mb-4">
                                Connect your Telegram account securely through the Tradeless Telegram Bot. You will
                                never be asked for your Telegram password or Telegram API credentials.
                            </p>

                            <div class="alert alert-info mb-4">
                                Bot activity notifications are delivered asynchronously through the application queue.
                            </div>

                            @if ($isConnected)
                                <form action="{{ route('user.settings.telegram.preferences') }}" method="POST"
                                    class="telegram-preferences-panel border rounded p-3 mb-4">
                                    @csrf
                                    <div class="d-flex align-items-start justify-content-between gap-3 mb-3">
                                        <div>
                                            <div class="telegram-preference-title fw-semibold">Master notifications</div>
                                            <div class="small text-muted">Immediately pause or resume all Telegram delivery.</div>
                                        </div>
                                        <div class="form-check form-switch m-0">
                                            <input type="hidden" name="notifications_enabled" value="0">
                                            <input class="form-check-input" type="checkbox" role="switch"
                                                id="telegram-notifications-enabled" name="notifications_enabled" value="1"
                                                @checked(old('notifications_enabled', $connection->notifications_enabled))>
                                            <label class="visually-hidden" for="telegram-notifications-enabled">
                                                Enable Telegram notifications
                                            </label>
                                        </div>
                                    </div>

                                    <div class="row g-3">
                                        @foreach ($notificationPreferenceLabels as $key => $label)
                                            <div class="col-md-6">
                                                <div class="telegram-preference-card d-flex align-items-center justify-content-between gap-3 border rounded p-3 h-100">
                                                    <label class="telegram-preference-label mb-0" for="telegram-preference-{{ $key }}">{{ $label }}</label>
                                                    <div class="form-check form-switch m-0">
                                                        <input type="hidden" name="preferences[{{ $key }}]" value="0">
                                                        <input class="form-check-input" type="checkbox" role="switch"
                                                            id="telegram-preference-{{ $key }}"
                                                            name="preferences[{{ $key }}]" value="1"
                                                            @checked(old('preferences.' . $key, $notificationPreferences[$key]))>
                                                    </div>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>

                                    <button type="submit" class="btn btn-primary ldp-btn-gradient btn-md mt-3">
                                        Save Notification Preferences
                                    </button>
                                </form>
                            @endif

                            <div class="d-flex flex-wrap gap-2">
                                <form action="{{ route('user.settings.telegram.connect') }}" method="POST"
                                    target="_blank" rel="noopener">
                                    @csrf
                                    <button type="submit" class="btn btn-primary ldp-btn-gradient btn-md"
                                        @disabled(!$telegramAvailable)>
                                        {{ $isConnected ? 'Reconnect Telegram' : 'Connect Telegram' }}
                                    </button>
                                </form>

                                @if ($isConnected)
                                    <form action="{{ route('user.settings.telegram.test') }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-primary btn-md">Send Test Message</button>
                                    </form>
                                    <form action="{{ route('user.settings.telegram.disconnect') }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-danger btn-md">Disconnect</button>
                                    </form>
                                @endif
                            </div>

                            @unless ($telegramAvailable)
                                <p class="small text-muted mt-3 mb-0">
                                    Telegram connection is not configured yet.
                                </p>
                            @endunless
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
