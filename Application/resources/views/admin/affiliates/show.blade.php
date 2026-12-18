@extends('admin.layouts.grid')
@section('title', $affiliate->name . ' | ' . admin_lang('Affiliate Details'))
@section('back', route('admin.affiliates.index'))
@section('content')
    @php
        $payoutMethod = optional($affiliate->affiliatePayoutDetail)->payout_method;
        $referredUsersCount = (int) ($affiliate->referred_users_count ?? 0);
        $totalCommissionAmount = (float) ($affiliate->affiliate_commissions_sum_commission_amount ?? 0);
    @endphp

    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3 mb-3">
        <div class="col">
            <div class="vironeer-counter-card bg-c17">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-user-plus"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title">{{ admin_lang('Referred Users') }}</p>
                    <p class="vironeer-counter-card-number">{{ number_format($referredUsersCount) }}</p>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="vironeer-counter-card bg-c23">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-coins"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title">{{ admin_lang('Total Commission') }}</p>
                    <p class="vironeer-counter-card-number">{{ priceCode($totalCommissionAmount) }}</p>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="vironeer-counter-card bg-c10">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-hourglass-half"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title">{{ admin_lang('Pending') }}</p>
                    <p class="vironeer-counter-card-number">{{ priceCode($summary['pending_commissions']) }}</p>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="vironeer-counter-card bg-c11">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title">{{ admin_lang('Paid') }}</p>
                    <p class="vironeer-counter-card-number">{{ priceCode($summary['paid_commissions']) }}</p>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-5">
            <div class="card custom-card h-100">
                <div class="card-header">{{ admin_lang('Affiliate Summary') }}</div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label">{{ admin_lang('User') }} :</label>
                        <input type="text" class="form-control form-control-lg" value="{{ $affiliate->name }}" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ admin_lang('Email') }} :</label>
                        <input type="text" class="form-control form-control-lg" value="{{ $affiliate->email }}" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ admin_lang('Referral Code') }} :</label>
                        <input type="text" class="form-control form-control-lg" value="{{ $affiliate->referral_code }}" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ admin_lang('Saved Payout Method') }} :</label>
                        <input type="text" class="form-control form-control-lg"
                            value="{{ $payoutMethod ? ucfirst(str_replace('_', ' ', $payoutMethod)) : admin_lang('Not set') }}" readonly>
                    </div>
                    <div class="mb-0">
                        <label class="form-label">{{ admin_lang('Referral URL') }} :</label>
                        <input type="text" class="form-control form-control-lg" value="{{ $affiliate->referral_url }}" readonly>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card custom-card h-100">
                <div class="card-header">{{ admin_lang('Recent Commissions') }}</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>{{ admin_lang('Referred User') }}</th>
                                    <th>{{ admin_lang('Amount Paid') }}</th>
                                    <th>{{ admin_lang('Commission') }}</th>
                                    <th>{{ admin_lang('Status') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($commissions as $commission)
                                    <tr>
                                        <td>
                                            <div>{{ $commission->referredUser->name ?? $commission->referredUser->email }}</div>
                                            <small class="text-muted">{{ $commission->referredUser->email ?? '' }}</small>
                                        </td>
                                        <td>{{ priceCode($commission->amount_paid) }}</td>
                                        <td>{{ priceCode($commission->commission_amount) }}</td>
                                        <td>
                                            @php
                                                $statusClass = match (strtolower($commission->status)) {
                                                    'paid' => 'bg-success',
                                                    'approved' => 'bg-primary',
                                                    'rejected', 'cancelled' => 'bg-danger',
                                                    default => 'bg-warning text-dark',
                                                };
                                            @endphp
                                            <span class="badge {{ $statusClass }}">{{ ucfirst($commission->status) }}</span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center py-5 text-muted">{{ admin_lang('No commissions yet') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <strong class="d-block">{{ admin_lang('Approved Balance') }}</strong>
                            <span class="text-muted">{{ priceCode($summary['approved_commissions']) }}</span>
                        </div>
                        <div class="col-md-4">
                            <strong class="d-block">{{ admin_lang('Pending Balance') }}</strong>
                            <span class="text-muted">{{ priceCode($summary['pending_commissions']) }}</span>
                        </div>
                        <div class="col-md-4">
                            <strong class="d-block">{{ admin_lang('Paid Balance') }}</strong>
                            <span class="text-muted">{{ priceCode($summary['paid_commissions']) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card custom-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>{{ admin_lang('Referred Users') }}</span>
            <span class="badge bg-light text-dark">{{ number_format($referredUsersCount) }}</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>{{ admin_lang('User') }}</th>
                            <th>{{ admin_lang('Registered') }}</th>
                            <th>{{ admin_lang('Plan') }}</th>
                            <th class="text-end">{{ admin_lang('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($referredUsers as $referredUser)
                            <tr>
                                <td>
                                    <div>{{ $referredUser->name }}</div>
                                    <small class="text-muted">{{ $referredUser->email }}</small>
                                </td>
                                <td>{{ $referredUser->referred_at ? dateFormat($referredUser->referred_at) : '--' }}</td>
                                <td>
                                    @if (optional(optional($referredUser->subscription)->plan)->name)
                                        <span class="badge bg-primary">{{ optional(optional($referredUser->subscription)->plan)->name }}</span>
                                    @else
                                        <span class="text-muted">--</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('admin.users.edit', $referredUser->id) }}" class="btn btn-sm btn-outline-primary">
                                        {{ admin_lang('Open User') }}
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center py-5 text-muted">{{ admin_lang('No referred users yet') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer">
            {{ $referredUsers->links() }}
        </div>
    </div>
@endsection
