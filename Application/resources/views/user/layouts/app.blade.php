<!DOCTYPE html>
<html lang="{{ getLang() }}" class="dash-page">

<head>
    @include('global.head')
    @push('styles')
        @vite('resources/css/main.css')
        <link rel="stylesheet"
            href="{{ asset('assets/extra/css/user-light-mode.css') }}?v={{ filemtime(public_path('assets/extra/css/user-light-mode.css')) }}">
        <style>
            [data-subscription-cancellation-notice] .btn-warning.text-white {
                background-color: #8a5a00;
                border-color: #8a5a00;
            }
            [data-subscription-cancellation-notice] .btn-warning.text-white:hover,
            [data-subscription-cancellation-notice] .btn-warning.text-white:focus {
                background-color: #754c00;
                border-color: #754c00;
            }
            [data-subscription-cancellation-notice] .btn-warning.text-white:active {
                background-color: #654200;
                border-color: #654200;
            }
            [data-subscription-cancellation-notice] .btn-warning.text-white:focus-visible {
                outline: 2px solid #b77900;
                outline-offset: 2px;
            }
        </style>
    @endpush
    @include('global.styles')
</head>

<body class="dash">
    @include('user.includes.navbar')
    @php
        $showFeatureChangesNotice = request()->routeIs('user.dashboard.index')
            || request()->routeIs('user.bots.*')
            || request()->routeIs('user.exchange-accounts.*');
        $needsAccountSubscriptionPayload = auth()->check() && !isset($accountSubscriptionDisplay);
        $accountSubscriptionPayload = $needsAccountSubscriptionPayload
            ? app(\App\Services\AccountSubscriptionDisplayService::class)->buildForUser(auth()->user())
            : null;
        $accountSubscriptionDisplay = $accountSubscriptionDisplay
            ?? data_get($accountSubscriptionPayload, 'display');
        $featureChangesNotice = $featureChangesNotice
            ?? data_get($accountSubscriptionPayload, 'pending_feature_changes_notice');
        $accountSubscriptionAction = $accountSubscriptionDisplay['action'] ?? null;
        $impersonationService = app(\App\Services\Impersonation\ImpersonationService::class);
        $isImpersonatingSession = $impersonationService->isImpersonating(request());
    @endphp
    <div class="dash-shell">
        <main class="dash-content px-0">
            <div class="container-xxl">
                <div class="row row-cols-auto justify-content-between align-items-center g-2 mb-4 dash-page-header @if (request()->routeIs('checkout.index')) checkout-page-header @endif">
                    <div class="col">
                        @if (!request()->routeIs('checkout.proccess'))
                            <h4 class="mb-2">@yield('title')</h4>
                            @include('user.includes.breadcrumb')
                        @endif
                    </div>
                    @hasSection('back')
                        <div class="col">
                            <a href="@yield('back')" class="btn btn-light ldp-btn-gradient btn-md px-3"><i
                                    class="fas fa-arrow-left me-2"></i>{{ lang('back', 'account') }}</a>
                        </div>
                    @endif
                    @if (request()->routeIs('user.dashboard.index'))
                        <div class="col">
                            @php
                                $dashboardSubscriptionState = $accountSubscriptionDisplay['state'] ?? null;
                                @endphp
                            <div class="d-flex gap-2 flex-wrap">
                                @if ($user->isSubscribed() && $dashboardSubscriptionState === 'cancel-scheduled')
                                <span class="badge-soft badge-warn">Subscription: Active</span>
                                @elseif ($user->isSubscribed() && $dashboardSubscriptionState === 'action-required')
                                <span class="badge-soft badge-warn">Subscription: Action required</span>
                                @elseif ($user->isSubscribed() && $dashboardSubscriptionState === 'expired')
                                <span class="badge-soft badge-warn">Subscription: Expired</span>
                                @elseif ($user->isSubscribed() && $dashboardSubscriptionState === 'overdue')
                                <span class="badge-soft badge-warn">Subscription: Overdue</span>
                                @elseif ($user->isSubscribed() && $user->subscription->isActive())
                                <span class="badge-soft badge-ok">Subscription: Active</span>
                                @else
                                <span class="badge-soft badge-warn">Subscription: Inactive</span>
                                @endif

                              </div>
                        </div>
                    @endif
                </div>
                <div class="dash-content-body">
                    @if ($isImpersonatingSession && authAdmin())
                        <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <p class="mb-0">
                                <i class="fa-solid fa-user-secret me-2"></i>
                                You are impersonating <strong>{{ authUser()->email }}</strong> as admin <strong>{{ authAdmin()->email }}</strong>.
                            </p>
                            <form action="{{ route('user.impersonation.leave') }}" method="POST" class="mb-0" data-ajax-submit>
                                @csrf
                                <button type="submit" class="btn btn-sm btn-dark" data-processing-submit data-processing-text="Leaving...">Leave impersonation</button>
                            </form>
                        </div>
                    @endif

                    @if (!empty($featureChangesNotice) && $showFeatureChangesNotice)
                        @include('user.includes.feature-changes-notice', [
                            'featureChangesNotice' => $featureChangesNotice,
                        ])
                    @endif

                    @if (!request()->routeIs('checkout.index') && auth()->user()->isSubscribed())
                        @if (($accountSubscriptionDisplay['state'] ?? null) === 'cancel-scheduled')
                            @php
                                $cancellationDate = dateFormat($accountSubscriptionDisplay['date'] ?? null);
                                $isCancelledTrial = ($accountSubscriptionDisplay['reason'] ?? null) === 'trial_cancel_scheduled';
                            @endphp
                            <div class="alert alert-warning d-flex flex-column flex-md-row align-items-md-center gap-3"
                                data-subscription-cancellation-notice>
                                <div class="flex-grow-1">
                                    <p class="fw-bold mb-1 text-dark"><i class="fa-solid fa-triangle-exclamation me-2 text-warning" aria-hidden="true"></i>{{ lang('Action Required!', 'account') }}</p>
                                    <p class="mb-0 text-dark">
                                        {{ lang('Auto-renew is off.', 'account') }}
                                        @if ($cancellationDate)
                                            {{ $isCancelledTrial ? lang('Trial access ends on', 'account') : lang('Access ends on', 'account') }} <strong>{{ $cancellationDate }}</strong>.
                                        @else
                                            {{ lang('Resume your plan to keep access.', 'account') }}
                                        @endif
                                    </p>
                                </div>
                                @if (($accountSubscriptionAction['type'] ?? null) === 'post')
                                    <form action="{{ $accountSubscriptionAction['url'] }}" method="POST" class="d-grid flex-shrink-0 mb-0">
                                        @csrf
                                        <button type="button"
                                            class="btn btn-warning text-white fw-bold py-2 action-confirm-modal"
                                            data-confirm-title="{{ $accountSubscriptionAction['confirm']['title'] ?? '' }}"
                                            data-confirm-text="{{ $accountSubscriptionAction['confirm']['text'] ?? '' }}"
                                            data-confirm-button="{{ $accountSubscriptionAction['confirm']['confirm_button'] ?? '' }}"
                                            data-cancel-button="{{ $accountSubscriptionAction['confirm']['cancel_button'] ?? '' }}"><i class="{{ $accountSubscriptionAction['icon'] ?? 'fa-solid fa-rotate-left' }} me-2" aria-hidden="true"></i>{{ $accountSubscriptionAction['label'] }}</button>
                                    </form>
                                @elseif (!empty($accountSubscriptionAction['url']))
                                    <div class="d-grid flex-shrink-0">
                                        <a href="{{ $accountSubscriptionAction['url'] }}"
                                            class="btn btn-warning text-white fw-bold py-2"><i class="{{ $accountSubscriptionAction['icon'] ?? 'fa-solid fa-rotate-left' }} me-2" aria-hidden="true"></i>{{ $accountSubscriptionAction['label'] }}</a>
                                    </div>
                                @endif
                            </div>
                        @elseif (auth()->user()->subscription->isActive())
                            @if (auth()->user()->subscription->isPaymentActionRequired())
                                <div class="alert alert-warning">
                                    <h5 class="mb-3"><i
                                            class="fa-solid fa-triangle-exclamation me-2"></i>{{ lang('Action Required!', 'account') }}
                                    </h5>
                                    <p class="mb-0">Stripe needs additional card authentication before the latest invoice can be collected. Open Billing Center and complete the verification step.</p>
                                </div>
                            @elseif (auth()->user()->subscription->isOverdue())
                                <div class="alert alert-warning">
                                    <h5 class="mb-3"><i
                                            class="fa-solid fa-triangle-exclamation me-2"></i>{{ lang('Action Required!', 'account') }}
                                    </h5>
                                    <p class="mb-0">{{ $accountSubscriptionDisplay['notice']['message'] }}</p>
                                </div>
                            @elseif (auth()->user()->subscription->isAboutToExpire())
                                <div class="alert alert-warning">
                                    <h5 class="mb-3"><i
                                            class="fa-solid fa-triangle-exclamation me-2"></i>{{ lang('Action Required!', 'account') }}
                                    </h5>
                                    <p class="mb-0">{{ lang('subscription about to expire notice', 'account') }}
                                    </p>
                                </div>
                            @elseif(auth()->user()->subscription->isExpired())
                                <div class="alert alert-danger">
                                    <h5 class="mb-3"><i
                                        class="fa-solid fa-triangle-exclamation me-2"></i>{{ lang('Action Required!', 'account') }}
                                </h5>
                                    <p class="mb-0">
                                        {{ $accountSubscriptionDisplay['notice']['message'] }}
                                    </p>
                                </div>
                            @endif
                        @elseif (auth()->user()->subscription->isExpired())
                            <div class="alert alert-danger d-flex flex-column flex-md-row align-items-md-center gap-3"
                                data-subscription-expired-notice>
                                <div class="flex-grow-1">
                                    <p class="fw-bold mb-1"><i class="fa-solid fa-triangle-exclamation me-2" aria-hidden="true"></i>{{ lang('Action Required!', 'account') }}</p>
                                    <p class="mb-0">Your subscription access expired after the billing grace period. Resubscribe to restore your subscription.</p>
                                </div>
                                <div class="d-grid flex-shrink-0">
                                    <a href="{{ route('user.settings.billing') }}"
                                        class="btn btn-danger fw-bold py-2"><i class="fa-solid fa-credit-card me-2" aria-hidden="true"></i>{{ lang('Resubscribe', 'account') }}</a>
                                </div>
                            </div>
                        @else
                            <div class="{{ data_get($accountSubscriptionDisplay, 'notice.class', 'alert alert-danger') }}">
                                <p class="mb-0"><i
                                        class="fa-solid fa-triangle-exclamation me-2"></i>{{ data_get($accountSubscriptionDisplay, 'notice.message', lang('subscription cancelled notice', 'account')) }}
                                    @if (($accountSubscriptionAction['type'] ?? null) === 'post')
                                        <form action="{{ $accountSubscriptionAction['url'] }}" method="POST" class="d-inline-block ms-1">
                                            @csrf
                                            <button type="button"
                                                class="alert-link account-alert-link fw-semibold text-decoration-underline bg-transparent border-0 p-0 action-confirm-modal"
                                                data-confirm-title="{{ $accountSubscriptionAction['confirm']['title'] ?? '' }}"
                                                data-confirm-text="{{ $accountSubscriptionAction['confirm']['text'] ?? '' }}"
                                                data-confirm-button="{{ $accountSubscriptionAction['confirm']['confirm_button'] ?? '' }}"
                                                data-cancel-button="{{ $accountSubscriptionAction['confirm']['cancel_button'] ?? '' }}">{{ $accountSubscriptionAction['label'] }}</button>
                                        </form>
                                    @elseif (!empty($accountSubscriptionAction['url']))
                                        <a href="{{ $accountSubscriptionAction['url'] }}"
                                            class="alert-link account-alert-link fw-semibold text-decoration-underline ms-1">{{ $accountSubscriptionAction['label'] }}</a>
                                    @endif
                                </p>
                            </div>
                        @endif
                    @endif
                    @yield('content')
                </div>
            </div>
        </main>
        @stack('modals')
        @include('user.includes.footer')
    </div>
    @push('scripts')
        {{-- Main bundle includes: main/app.js --}}
        @vite('resources/js/main.js')
    @endpush
    @include('configurations.config')
    @include('configurations.widgets')
    @include('global.scripts')
</body>

</html>
