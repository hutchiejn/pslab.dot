@extends('user.layouts.app')
@section('title', 'Billing Center')
@section('container', 'dash-container-small')
@section('content')
    @php
        $subscription = $user->subscription;
        $subscriptionDisplay = $accountSubscriptionDisplay ?? null;
        $stripeSubscription = $billing['subscription'] ?? null;
        $paymentMethod = $billing['payment_method'] ?? null;
        $actionRequiredInvoice = $billing['action_required_invoice'] ?? null;
        $billingInvoices = $billing['invoices'] ?? [];
        $hasPaymentActionRequired = $subscription && $subscription->isPaymentActionRequired();
        $billingDateLabel = data_get($subscriptionDisplay, 'date_label', 'Next billing date');
        $resumePlanAction = data_get($subscriptionDisplay, 'action');
        $billingCenterActionUrl = ($subscription && $subscription->isExpired() && !$actionRequiredInvoice)
            ? route('pricing')
            : data_get($resumePlanAction, 'url');
    @endphp

    <div class="settings billing-center">
        <div class="row g-3">
            @include('user.includes.settings-sidebar')
            <div class="col-lg-8 col-xxl-9">
                <div class="card-v p-0">
                    <div class="settings-box">
                        <div class="settings-box-body p-4">
                            @if ($billingError)
                                <div class="alert alert-danger mb-4">
                                    {{ $billingError }}
                                </div>
                            @endif

                            <div class="billing-topbar">
                                <div class="billing-topbar-copy">
                                    <h2 class="billing-page-title mb-2">Billing Center</h2>
                                    <p class="billing-page-subtitle mb-0">
                                        Manage your subscription, payment method, and invoice history from Tradeless.
                                    </p>
                                </div>
                                <a href="{{ route('user.settings.subscription') }}" class="btn btn-primary ldp-btn-gradient billing-top-btn">
                                    <i class="fa-solid fa-arrow-left me-1"></i>
                                    <span>Back to Subscription</span>
                                </a>
                            </div>

                            @if ($stripeSubscription)
                                <div class="row g-3 billing-overview-grid">
                                    <div class="col-12 col-lg-4">
                                        <section class="billing-card-panel h-100">
                                            <div class="billing-card-head">
                                                <h3>Subscription Status</h3>
                                            </div>
                                            <div class="billing-card-body">
                                                <span class="billing-mini-label">Current Plan</span>
                                                <h4 class="billing-plan-name">{{ data_get($subscriptionDisplay, 'plan_name', $stripeSubscription['plan_name']) }}</h4>
                                                <p class="billing-plan-price">{{ $stripeSubscription['formatted_price'] }} per {{ $stripeSubscription['plan_interval'] }}</p>

                                                @if ($stripeSubscription['next_billing_at'])
                                                    <p class="billing-card-copy">
                                                        {{ $billingDateLabel }}: {{ dateFormat(data_get($subscriptionDisplay, 'date', ($subscription?->getEffectiveAccessEndDate()) ?? $stripeSubscription['next_billing_at'])) }}.
                                                    </p>
                                                @endif

                                                @if (data_get($subscriptionDisplay, 'reason') === 'trial_ended')
                                                    <p class="billing-card-note is-warning mb-0">{{ $subscriptionDisplay['description'] }}</p>
                                                @elseif ($subscription && $subscription->isExpired())
                                                    <p class="billing-card-note is-warning mb-0">
                                                        {{ $actionRequiredInvoice
                                                            ? 'Your subscription has expired. Stripe still needs additional card authentication before the latest invoice can be collected.'
                                                            : 'Your subscription has expired. Update your payment method so Stripe can confirm payment and reactivate your subscription.' }}
                                                    </p>
                                                @elseif ($hasPaymentActionRequired)
                                                    <p class="billing-card-note is-warning mb-0">
                                                        Stripe needs additional card authentication before the latest invoice can be paid. Complete the verification step so billing can recover cleanly.
                                                    </p>
                                                @elseif ($subscription && $subscription->isCancelScheduled())
                                                    <p class="billing-card-note is-warning mb-0">
                                                        {{ data_get($subscriptionDisplay, 'description', 'Auto-renew is off. Access stays active until the current billing period ends.') }}
                                                    </p>
                                                @elseif ($subscription && $subscription->isOverdue())
                                                    <p class="billing-card-note is-warning mb-0">
                                                        Payment is overdue. Update your card before {{ dateFormat($subscription->grace_ends_at ?? $subscription->current_period_end_at ?? $subscription->expiry_at) }} so Stripe can retry the latest invoice.
                                                    </p>
                                                @endif
                                            </div>
                                            <div class="billing-card-action">
                                                @if ($actionRequiredInvoice && ($actionRequiredInvoice['hosted_invoice_url'] || $actionRequiredInvoice['invoice_pdf']))
                                                    <a href="{{ $actionRequiredInvoice['hosted_invoice_url'] ?: $actionRequiredInvoice['invoice_pdf'] }}"
                                                       target="_blank"
                                                       rel="noopener"
                                                       class="btn btn-secondary ldp-btn-gradient-secondary billing-action-btn w-100 mb-2">
                                                        <i class="fa-solid fa-shield-halved me-1"></i>
                                                        <span>Complete verification</span>
                                                    </a>
                                                @endif
                                                @if ($subscription && $subscription->isCancelScheduled())
                                                    <form action="{{ route('user.settings.billing.resume') }}" method="POST">
                                                        @csrf
                                                        <button type="button"
                                                                class="btn btn-primary ldp-btn-gradient billing-action-btn w-100 action-confirm-modal"
                                                                data-confirm-title="{{ lang('Resume Plan Confirm Title', 'account') }}"
                                                                data-confirm-text="{{ lang('Resume Plan Confirm Text', 'account') }}"
                                                                data-confirm-button="{{ lang('Resume Plan Confirm Button', 'account') }}"
                                                                data-cancel-button="{{ lang('Close', 'account') }}">
                                                            <i class="fa-solid fa-rotate-left me-1"></i>
                                                            <span>{{ lang('Resume Plan', 'account') }}</span>
                                                        </button>
                                                    </form>
                                                @elseif ($subscription && $subscription->isActive() && !$subscription->isBillingRecoveryRequired() && !$subscription->isPaymentActionRequired())
                                                    <form action="{{ route('user.settings.billing.cancel') }}" method="POST">
                                                        @csrf
                                                        <button class="btn btn-secondary ldp-btn-gradient-secondary billing-action-btn w-100 action-confirm">
                                                            <i class="fa-regular fa-circle-xmark me-1"></i>
                                                            <span>Cancel subscription</span>
                                                        </button>
                                                    </form>
                                                @elseif (!empty($billingCenterActionUrl))
                                                    <a href="{{ $billingCenterActionUrl }}"
                                                       class="btn btn-primary ldp-btn-gradient billing-action-btn w-100">
                                                        <i class="{{ $resumePlanAction['icon'] ?? 'fa-solid fa-credit-card' }} me-1"></i>
                                                        <span>{{ $resumePlanAction['label'] }}</span>
                                                    </a>
                                                @endif
                                            </div>
                                        </section>
                                    </div>

                                    <div class="col-12 col-lg-4">
                                        <section class="billing-card-panel h-100">
                                            <div class="billing-card-head">
                                                <h3>Payment Method</h3>
                                            </div>
                                            <div class="billing-card-body">
                                                <span class="billing-mini-label">Card on file</span>

                                                @if ($paymentMethod)
                                                    <div class="billing-payment-row">
                                                        <div class="billing-card-brand">{{ $paymentMethod['brand'] }}</div>
                                                        <div class="billing-payment-stack">
                                                            <strong class="billing-payment-number">{{ $paymentMethod['brand'] }} •••• {{ $paymentMethod['last4'] }}</strong>
                                                            <span class="billing-card-copy">Expires {{ $paymentMethod['display_expiry'] }}</span>
                                                        </div>
                                                    </div>
                                                @else
                                                    <p class="billing-card-copy mb-0">
                                                        No default payment method is attached yet. Add one to keep renewals uninterrupted.
                                                    </p>
                                                @endif
                                            </div>
                                            @if ($billingPublishableKey)
                                                <div class="billing-card-action">
                                                    <button type="button" class="btn btn-primary ldp-btn-gradient billing-action-btn w-100" data-billing-card-open>
                                                        <i class="fa-solid fa-plus me-1"></i>
                                                        <span>{{ $paymentMethod ? 'Update payment method' : 'Add payment method' }}</span>
                                                    </button>
                                                </div>
                                                <div class="billing-card-editor d-none" data-billing-card-editor
                                                    data-publishable-key="{{ $billingPublishableKey }}"
                                                    data-setup-intent-url="{{ route('user.settings.billing.setup-intent') }}"
                                                    data-return-url="{{ route('user.settings.billing') }}"
                                                    data-billing-name="{{ $user->name }}"
                                                    data-billing-email="{{ $user->email }}"
                                                    data-csrf-token="{{ csrf_token() }}">
                                                    <div class="alert alert-danger d-none mb-3" data-billing-card-error></div>
                                                    <form action="{{ route('user.settings.billing.payment-method') }}" method="POST" data-billing-card-form>
                                                        @csrf
                                                        <input type="hidden" name="setup_intent_id" data-billing-setup-intent>
                                                        <div class="mb-3">
                                                            <label class="form-label">Secure card details</label>
                                                            <p class="billing-card-copy mb-3">
                                                                This encrypted payment form is hosted by Stripe, so Tradeless never receives or stores your full card number.
                                                            </p>
                                                            <div class="billing-card-element" data-billing-card-element></div>
                                                        </div>
                                                        <div class="d-flex flex-wrap gap-2">
                                                            <button type="submit" class="btn btn-primary ldp-btn-gradient billing-action-btn" data-billing-card-submit>
                                                                Save securely with Stripe
                                                            </button>
                                                            <button type="button" class="btn btn-secondary ldp-btn-gradient-secondary billing-action-btn" data-billing-card-close>Close</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            @endif
                                        </section>
                                    </div>

                                    <div class="col-12 col-lg-4">
                                        <section class="billing-card-panel h-100">
                                            <div class="billing-card-head">
                                                <h3>Account Identity</h3>
                                            </div>
                                            <div class="billing-card-body">
                                                <div class="billing-identity-list">
                                                    <div class="billing-identity-item">
                                                        <span>Name</span>
                                                        <strong>{{ data_get($billing, 'customer.name', $user->name) }}</strong>
                                                    </div>
                                                    <div class="billing-identity-item">
                                                        <span>Email</span>
                                                        <strong>{{ data_get($billing, 'customer.email', $user->email) }}</strong>
                                                    </div>
                                                    <div class="billing-identity-item">
                                                        <span>Country</span>
                                                        <strong>{{ data_get($billing, 'customer.country', $user->country_name ?: 'Not set') }}</strong>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="billing-card-action">
                                                <a href="{{ route('user.settings.index') }}" class="btn btn-primary ldp-btn-gradient billing-action-btn w-100">
                                                    <i class="fa-regular fa-pen-to-square me-1"></i>
                                                    <span>Update information</span>
                                                </a>
                                            </div>
                                        </section>
                                    </div>
                                </div>
                            @else
                                <section class="billing-card-panel billing-card-panel-empty">
                                    <div class="billing-card-head">
                                        <h3>Billing Status</h3>
                                    </div>
                                    <div class="billing-card-body">
                                        <p class="billing-card-copy mb-0">
                                            No Stripe-managed billing session is active yet. Once a paid Stripe subscription is live, this page will show its card, renewal, and invoice controls here.
                                        </p>
                                    </div>
                                </section>
                            @endif

                            <section class="billing-table-panel">
                                <div class="billing-card-head">
                                    <h3>Invoice History</h3>
                                </div>

                                @if (count($billingInvoices))
                                    <div class="table-responsive">
                                        <table class="table billing-invoice-table mb-0">
                                            <thead>
                                                <tr>
                                                    <th>Date</th>
                                                    <th>Amount</th>
                                                    <th>Status</th>
                                                    <th>Invoice</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($billingInvoices as $invoice)
                                                    <tr>
                                                        <td>{{ $invoice['date'] ? dateFormat($invoice['date']) : 'Pending' }}</td>
                                                        <td>{{ $invoice['formatted_amount'] }}</td>
                                                        <td>
                                                            <span class="billing-status-text billing-status-{{ strtolower(str_replace(' ', '-', $invoice['status'])) }}">
                                                                {{ $invoice['status'] }}
                                                            </span>
                                                        </td>
                                                        <td>
                                                            @if ($invoice['invoice_pdf'])
                                                                <a href="{{ $invoice['invoice_pdf'] }}" target="_blank" rel="noopener" class="billing-invoice-link">PDF</a>
                                                            @elseif ($invoice['hosted_invoice_url'])
                                                                <a href="{{ $invoice['hosted_invoice_url'] }}" target="_blank" rel="noopener" class="billing-invoice-link">View</a>
                                                            @else
                                                                <span class="text-muted">-</span>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @elseif ($recentTransactions->count())
                                    <div class="table-responsive">
                                        <table class="table billing-invoice-table mb-0">
                                            <thead>
                                                <tr>
                                                    <th>Date</th>
                                                    <th>Amount</th>
                                                    <th>Status</th>
                                                    <th>Invoice</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($recentTransactions as $transaction)
                                                    <tr>
                                                        <td>{{ dateFormat($transaction->created_at) }}</td>
                                                        <td>{{ priceFormat($transaction->total) }}</td>
                                                        <td>
                                                            <span class="billing-status-text billing-status-{{ $transaction->isPaid() ? 'paid' : 'cancelled' }}">
                                                                {{ $transaction->isPaid() ? 'Paid' : 'Cancelled' }}
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <a href="{{ route('user.settings.payment-history') }}" class="billing-invoice-link">View</a>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @else
                                    <div class="billing-empty-state">
                                        <p class="mb-0">No invoices have been generated yet.</p>
                                    </div>
                                @endif

                                <div class="billing-table-footer">
                                    <a href="{{ route('user.settings.payment-history') }}" class="btn btn-secondary ldp-btn-gradient-secondary billing-action-btn w-100">
                                        View all invoices
                                    </a>
                                </div>
                            </section>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@if ($billingPublishableKey)
    @push('top_scripts')
        <script src="https://js.stripe.com/v3/"></script>
    @endpush

    @push('scripts')
        <script src="{{ asset('assets/extra/js/billing-center.js') }}"></script>
    @endpush
@endif
