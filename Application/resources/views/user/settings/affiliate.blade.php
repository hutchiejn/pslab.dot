@extends('user.layouts.app')
@section('title', 'Affiliate')
@section('container', 'dash-container-small')
@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/extra/css/affiliate-center.css') }}?v={{ filemtime(public_path('assets/extra/css/affiliate-center.css')) }}">
@endpush
@section('content')
    @php
        $selectedPayoutMethod = old('payout_method', optional($user->affiliatePayoutDetail)->payout_method);
        $savedPayoutDetails = (array) optional($user->affiliatePayoutDetail)->payout_details;
    @endphp
    <div class="settings affiliate-ui">
        <div class="row g-3">
            @include('user.includes.settings-sidebar')
            <div class="col-lg-8 col-xxl-9">
                @include('user.settings.partials.affiliate-tabs')
                <div class="card-v p-0 mb-3">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <h6 class="mb-0">Affiliate Center</h6>
                        </div>
                        <div class="settings-box-body p-4">
                            <div class="mb-3">
                                <label class="form-label" for="affiliateReferralUrl">Your Referral URL</label>
                                <div class="input-group">
                                    <input id="affiliateReferralUrl" type="text" class="form-control form-control-lg"
                                        value="{{ $referralUrl }}" readonly>
                                    <button type="button" class="btn btn-primary btn-copy"
                                        data-clipboard-target="#affiliateReferralUrl" title="Copy referral URL"
                                        aria-label="Copy referral URL">Copy</button>
                                </div>
                                <small class="text-muted">Share this link to attribute new registrations to your affiliate account.</small>
                            </div>
                            <div class="affiliate-stats">
                                <div>
                                    <div class="subscription-box h-100">
                                        <small class="text-muted d-block mb-2">Referred Users</small>
                                        <h4 class="mb-0">{{ $stats['total_referred_users'] }}</h4>
                                    </div>
                                </div>
                                <div>
                                    <div class="subscription-box h-100">
                                        <small class="text-muted d-block mb-2">Pending Commission</small>
                                        <h4 class="mb-0">{{ priceCode($stats['total_pending_commission']) }}</h4>
                                    </div>
                                </div>
                                <div>
                                    <div class="subscription-box h-100">
                                        <small class="text-muted d-block mb-2">Paid Commission</small>
                                        <h4 class="mb-0">{{ priceCode($stats['total_paid_commission']) }}</h4>
                                    </div>
                                </div>
                                <div>
                                    <div class="subscription-box h-100">
                                        <small class="text-muted d-block mb-2">Total Earned</small>
                                        <h4 class="mb-0">{{ priceCode($stats['total_commission_earned']) }}</h4>
                                    </div>
                                </div>
                                <div>
                                    <div class="subscription-box h-100">
                                        <small class="text-muted d-block mb-2">Available For Payout</small>
                                        <h4 class="mb-0">{{ priceCode($stats['available_for_payout']) }}</h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-v p-0 mb-3">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <h6 class="mb-0">Recent Referrals</h6>
                        </div>
                        <div class="settings-box-body p-4">
                            @forelse($referrals as $referral)
                                <div class="d-flex justify-content-between gap-3 py-2"><span class="text-muted">{{ trim($referral->firstname . ' ' . $referral->lastname) ?: 'New referral' }}</span><span class="text-muted small">{{ $referral->referred_at ? dateFormat($referral->referred_at) : 'Date unavailable' }}</span></div>
                            @empty
                                <p class="text-muted mb-0">No referrals yet. Share your unique link to invite your first customer.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
                <div class="card-v p-0 mb-3">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <h6 class="mb-0">Payout Requests</h6>
                        </div>
                        <div class="settings-box-body p-4">
                            <div class="row g-3 align-items-start">
                                <div class="col-lg-8">
                                    <div class="subscription-box h-100">
                                        <small class="text-muted d-block mb-2">Eligible balance</small>
                                        <h4 class="mb-2">{{ priceCode($payoutState['available_balance']) }}</h4>
                                        <div class="text-muted small">
                                            Minimum request amount:
                                            <strong>{{ priceCode($payoutState['minimum_amount']) }}</strong>
                                        </div>
                                        @if (!empty($payoutState['blocked_reason']))
                                            <div class="alert alert-warning mt-3 mb-0 py-2 px-3 small">
                                                {{ $payoutState['blocked_reason'] }}
                                            </div>
                                        @endif
                                        @if ($payoutState['active_request'])
                                            <div class="alert alert-info mt-3 mb-0 py-2 px-3 small">
                                                Current request #{{ $payoutState['active_request']->id }} is {{ $payoutState['active_request']->status }}.
                                            </div>
                                        @endif
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <form action="{{ route('user.settings.affiliate.request-payout') }}" method="POST">
                                        @csrf
                                        <button class="btn btn-primary ldp-btn-gradient w-100"
                                            {{ $payoutState['can_request'] ? '' : 'disabled' }}>
                                            Request Payout
                                        </button>
                                    </form>
                                    <small class="text-muted d-block mt-2">
                                        We will use your currently saved payout method and details when you submit this request.
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-v p-0 mb-3">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <h6 class="mb-0">Payout Method</h6>
                        </div>
                        <div class="settings-box-body p-4">
                            <form action="{{ route('user.settings.affiliate.payout') }}" method="POST">
                                @csrf
                                <div class="mb-3">
                                    <label class="form-label" for="affiliatePayoutMethod">Allowed Payout Methods</label>
                                    <select id="affiliatePayoutMethod" name="payout_method"
                                        class="form-select form-control-lg @error('payout_method') is-invalid @enderror" required>
                                        <option value="" disabled {{ empty($selectedPayoutMethod) ? 'selected' : '' }}>Choose a payout method</option>
                                        @foreach ($allowedPayoutMethods as $method)
                                            <option value="{{ $method }}"
                                                {{ $selectedPayoutMethod === $method ? 'selected' : '' }}>
                                                {{ $payoutLabels[$method] ?? ucfirst(str_replace('_', ' ', $method)) }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('payout_method')
                                        <div class="invalid-feedback d-block">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div class="mb-3">
                                    <label class="form-label mb-2">Payout Details</label>
                                    <div class="affiliate-payout-methods">
                                        @foreach ($allowedPayoutMethods as $method)
                                            @php
                                                $schema = $payoutMethodSchemas[$method] ?? null;
                                            @endphp
                                            @continue(empty($schema))

                                            <div class="affiliate-payout-method-card border rounded-3 p-3 p-lg-4 {{ $selectedPayoutMethod === $method ? '' : 'd-none' }}"
                                                data-payout-method-fields="{{ $method }}">
                                                <div class="mb-3">
                                                    <div class="fw-semibold text-dark">
                                                        {{ $payoutLabels[$method] ?? ucfirst(str_replace('_', ' ', $method)) }} details
                                                    </div>
                                                    <div class="text-muted small mt-1">{{ $schema['description'] }}</div>
                                                    @if (!empty($savedPayoutDetails['details']) && empty(collect($schema['fields'])->first(fn ($field) => !empty($savedPayoutDetails[$field['key']]))))
                                                        <div class="alert alert-warning mt-3 mb-0 py-2 px-3 small">
                                                            You have older saved payout details for this method. Please review and re-save them using the new fields below.
                                                        </div>
                                                    @endif
                                                </div>

                                                <div class="row g-3">
                                                    @foreach ($schema['fields'] as $field)
                                                        @php
                                                            $fieldErrorKey = 'payout_details.' . $field['key'];
                                                            $fieldValue = old(
                                                                $fieldErrorKey,
                                                                data_get($savedPayoutDetails, $field['key'])
                                                            );
                                                        @endphp
                                                        <div class="col-md-6">
                                                            <label class="form-label" for="payoutField{{ ucfirst($method) }}{{ ucfirst($field['key']) }}">
                                                                {{ $field['label'] }}
                                                                @if (!empty($field['required']))
                                                                    <span class="text-danger">*</span>
                                                                @endif
                                                            </label>
                                                            <input
                                                                id="payoutField{{ ucfirst($method) }}{{ ucfirst($field['key']) }}"
                                                                type="{{ $field['type'] ?? 'text' }}"
                                                                name="payout_details[{{ $field['key'] }}]"
                                                                value="{{ $fieldValue }}"
                                                                class="form-control form-control-lg @error($fieldErrorKey) is-invalid @enderror"
                                                                placeholder="{{ $field['placeholder'] ?? '' }}"
                                                                autocomplete="{{ $field['autocomplete'] ?? 'off' }}"
                                                                @if (!empty($field['inputmode'])) inputmode="{{ $field['inputmode'] }}" @endif
                                                                data-affiliate-required="{{ !empty($field['required']) ? '1' : '0' }}">
                                                            @error($fieldErrorKey)
                                                                <div class="invalid-feedback">{{ $message }}</div>
                                                            @enderror
                                                            @if (!empty($field['help']))
                                                                <small class="text-muted d-block mt-1">{{ $field['help'] }}</small>
                                                            @endif
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                    <small class="text-muted d-block mt-2">Only the methods allowed by admin can be selected and saved here.</small>
                                </div>
                                <button class="btn btn-primary ldp-btn-gradient">Save Payout Details</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="card-v p-0 mb-3">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <h6 class="mb-0">Payout Request History</h6>
                        </div>
                        <div class="settings-box-body p-0">
                            <div class="table-responsive">
                                <table class="table table-striped mb-0">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Amount</th>
                                            <th>Method</th>
                                            <th>Status</th>
                                            <th>Requested</th>
                                            <th>Paid</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($payoutRequests as $payoutRequest)
                                            <tr>
                                                <td>#{{ $payoutRequest->id }}</td>
                                                <td>{{ priceCode($payoutRequest->total_amount) }}</td>
                                                <td>{{ $payoutLabels[$payoutRequest->payout_method] ?? ucfirst(str_replace('_', ' ', $payoutRequest->payout_method)) }}</td>
                                                <td><span class="badge bg-secondary text-uppercase">{{ $payoutRequest->status }}</span></td>
                                                <td>{{ $payoutRequest->requested_at ? dateFormat($payoutRequest->requested_at) : dateFormat($payoutRequest->created_at) }}</td>
                                                <td>{{ $payoutRequest->paid_at ? dateFormat($payoutRequest->paid_at) : '--' }}</td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="6" class="text-center py-4 text-muted">No payout requests yet.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                            <div class="p-4">
                                {{ $payoutRequests->links() }}
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-v p-0">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <h6 class="mb-0">Recent Commissions</h6>
                        </div>
                        <div class="settings-box-body p-0">
                            <div class="table-responsive">
                                <table class="table table-striped mb-0">
                                    <thead>
                                        <tr>
                                            <th>Referred User</th>
                                            <th>Amount Paid</th>
                                            <th>Commission</th>
                                            <th>Status</th>
                                            <th>Created</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($commissions as $commission)
                                            <tr>
                                                <td>{{ $commission->referredUser->name ?? $commission->referredUser->email }}</td>
                                                <td>{{ priceCode($commission->amount_paid) }}</td>
                                                <td>{{ priceCode($commission->commission_amount) }}</td>
                                                <td><span class="badge bg-secondary text-uppercase">{{ $commission->status }}</span></td>
                                                <td>{{ dateFormat($commission->created_at) }}</td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="5" class="text-center py-4 text-muted">No affiliate commissions yet.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                            <div class="p-4">
                                {{ $commissions->links() }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts_libs')
    <script src="{{ asset('assets/vendor/libs/clipboard/clipboard.min.js') }}"></script>
@endpush

@push('scripts')
    <script>
        (function () {
            const methodSelect = document.getElementById('affiliatePayoutMethod');

            if (!methodSelect) {
                return;
            }

            const methodSections = document.querySelectorAll('[data-payout-method-fields]');

            function syncPayoutMethodFields() {
                const selectedMethod = methodSelect.value;

                methodSections.forEach(function (section) {
                    const isActive = section.getAttribute('data-payout-method-fields') === selectedMethod;

                    section.classList.toggle('d-none', !isActive);

                    section.querySelectorAll('input, textarea, select').forEach(function (field) {
                        const shouldRequire = isActive && field.getAttribute('data-affiliate-required') === '1';

                        field.disabled = !isActive;
                        field.required = shouldRequire;
                    });
                });
            }

            syncPayoutMethodFields();
            methodSelect.addEventListener('change', syncPayoutMethodFields);
        })();
    </script>
@endpush
