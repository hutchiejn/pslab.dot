@extends('admin.layouts.grid')
@section('title', admin_lang('Payout Request') . ' #' . $payoutRequest->id)
@section('back', route('admin.affiliates.payout-requests'))
@section('content')
    @php
        $statusOptions = match ($payoutRequest->status) {
            'processing' => ['pending', 'processing', 'paid', 'rejected'],
            'paid' => ['paid'],
            'rejected' => ['rejected'],
            default => ['pending', 'processing', 'rejected'],
        };
        $statusBadgeClass = match ($payoutRequest->status) {
            'paid' => 'bg-success',
            'processing' => 'bg-primary',
            'rejected' => 'bg-danger',
            default => 'bg-warning text-dark',
        };
        $methodLabel = ucfirst(str_replace('_', ' ', $payoutRequest->payout_method));
        $includedCommissionsCount = $payoutRequest->commissions->count();
        $firstRequestedAt = $payoutRequest->requested_at ? dateFormat($payoutRequest->requested_at) : dateFormat($payoutRequest->created_at);
    @endphp

    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3 mb-3">
        <div class="col">
            <div class="vironeer-counter-card bg-c17">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-sack-dollar"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title">{{ admin_lang('Request Amount') }}</p>
                    <p class="vironeer-counter-card-number">{{ priceCode($payoutRequest->total_amount) }}</p>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="vironeer-counter-card bg-c23">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-wallet"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title">{{ admin_lang('Payout Method') }}</p>
                    <p class="vironeer-counter-card-number fs-5">{{ $methodLabel }}</p>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="vironeer-counter-card bg-c10">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-receipt"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title">{{ admin_lang('Commissions') }}</p>
                    <p class="vironeer-counter-card-number">{{ number_format($includedCommissionsCount) }}</p>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="vironeer-counter-card bg-c11">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-clipboard-check"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title">{{ admin_lang('Status') }}</p>
                    <p class="vironeer-counter-card-number fs-5">{{ ucfirst($payoutRequest->status) }}</p>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card custom-card mb-3">
                <div class="card-header">{{ admin_lang('Request Summary') }}</div>
                <ul class="custom-list-group list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong>{{ admin_lang('Affiliate') }}</strong></span>
                        <span>{{ $payoutRequest->affiliateUser->name ?? '--' }}</span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong>{{ admin_lang('Email') }}</strong></span>
                        <span>{{ $payoutRequest->affiliateUser->email ?? '--' }}</span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong>{{ admin_lang('Amount') }}</strong></span>
                        <span><strong>{{ priceCode($payoutRequest->total_amount) }}</strong></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong>{{ admin_lang('Payout Method') }}</strong></span>
                        <span>{{ $methodLabel }}</span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong>{{ admin_lang('Requested') }}</strong></span>
                        <span>{{ $firstRequestedAt }}</span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong>{{ admin_lang('Status') }}</strong></span>
                        <span class="badge {{ $statusBadgeClass }}">{{ ucfirst($payoutRequest->status) }}</span>
                    </li>
                    @if ($payoutRequest->payout_reference)
                        <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                            <span><strong>{{ admin_lang('Payout Reference') }}</strong></span>
                            <span>{{ $payoutRequest->payout_reference }}</span>
                        </li>
                    @endif
                    @if ($payoutRequest->paid_at)
                        <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                            <span><strong>{{ admin_lang('Paid At') }}</strong></span>
                            <span>{{ dateFormat($payoutRequest->paid_at) }}</span>
                        </li>
                    @endif
                </ul>
            </div>

            <div class="card custom-card mb-3">
                <div class="card-header">{{ admin_lang('Payout Details Snapshot') }}</div>
                <div class="card-body p-0">
                    @php
                        $snapshot = collect((array) $payoutRequest->payout_details_snapshot)
                            ->reject(fn ($value, $key) => $key === 'details' || blank($value));
                    @endphp
                    @if ($snapshot->isNotEmpty())
                        <ul class="custom-list-group list-group list-group-flush">
                            @foreach ($snapshot as $key => $value)
                                <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                                    <span><strong>{{ ucwords(str_replace(['_', '-'], ' ', $key)) }}</strong></span>
                                    <span>{{ is_array($value) ? json_encode($value) : $value }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <div class="card-body">
                            <p class="text-muted mb-0">{{ admin_lang('No payout details snapshot stored') }}</p>
                        </div>
                    @endif
                </div>
            </div>

            <div class="card custom-card">
                <div class="card-header">{{ admin_lang('Update Request') }}</div>
                <div class="card-body">
                    <form action="{{ route('admin.affiliates.payout-requests.status', $payoutRequest->id) }}" method="POST">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">{{ admin_lang('Status') }}</label>
                            <select name="status" class="form-select form-control-lg">
                                @foreach ($statusOptions as $status)
                                    <option value="{{ $status }}" {{ $payoutRequest->status === $status ? 'selected' : '' }}>{{ ucfirst($status) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ admin_lang('Payout Reference') }}</label>
                            <input type="text" name="payout_reference" class="form-control form-control-lg"
                                value="{{ old('payout_reference', $payoutRequest->payout_reference) }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ admin_lang('Admin Notes') }}</label>
                            <textarea name="admin_notes" rows="5" class="form-control form-control-lg">{{ old('admin_notes', $payoutRequest->admin_notes) }}</textarea>
                        </div>
                        <button class="btn btn-primary">{{ admin_lang('Save') }}</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card custom-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>{{ admin_lang('Included Commissions') }}</span>
                    <span class="badge bg-light text-dark">{{ number_format($includedCommissionsCount) }}</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>{{ admin_lang('Referred User') }}</th>
                                    <th>{{ admin_lang('Amount Paid') }}</th>
                                    <th>{{ admin_lang('Commission') }}</th>
                                    <th>{{ admin_lang('Status') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($payoutRequest->commissions as $commission)
                                    <tr>
                                        <td>{{ $commission->id }}</td>
                                        <td>
                                            <div>{{ $commission->referredUser->name ?? $commission->referredUser->email }}</div>
                                            <small class="text-muted">{{ $commission->referredUser->email ?? '' }}</small>
                                        </td>
                                        <td>{{ priceCode($commission->amount_paid) }}</td>
                                        <td>{{ priceCode($commission->commission_amount) }}</td>
                                        <td>
                                            @php
                                                $commissionStatusClass = match (strtolower($commission->status)) {
                                                    'paid' => 'bg-success',
                                                    'approved' => 'bg-primary',
                                                    'rejected', 'cancelled' => 'bg-danger',
                                                    default => 'bg-warning text-dark',
                                                };
                                            @endphp
                                            <span class="badge {{ $commissionStatusClass }}">{{ ucfirst($commission->status) }}</span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center py-5 text-muted">{{ admin_lang('No linked commissions found') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @if ($payoutRequest->admin_notes)
                    <div class="card-footer">
                        <strong class="d-block mb-1">{{ admin_lang('Current Admin Notes') }}</strong>
                        <span class="text-muted">{{ $payoutRequest->admin_notes }}</span>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
