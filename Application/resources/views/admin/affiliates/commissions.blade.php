@extends('admin.layouts.grid')
@section('title', admin_lang('Affiliate Commissions'))
@section('content')
    <div class="card custom-card">
        <div class="card-header">{{ admin_lang('Commission Records') }}</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ admin_lang('Affiliate') }}</th>
                            <th>{{ admin_lang('Referred User') }}</th>
                            <th>{{ admin_lang('Amount Paid') }}</th>
                            <th>{{ admin_lang('Commission') }}</th>
                            <th>{{ admin_lang('Period') }}</th>
                            <th>{{ admin_lang('Payout Request') }}</th>
                            <th>{{ admin_lang('Status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($commissions as $commission)
                            <tr>
                                <td>{{ $commission->id }}</td>
                                <td>
                                    <div>{{ $commission->affiliateUser->name ?? '--' }}</div>
                                    <small class="text-muted">{{ $commission->affiliateUser->email ?? '' }}</small>
                                </td>
                                <td>
                                    <div>{{ $commission->referredUser->name ?? '--' }}</div>
                                    <small class="text-muted">{{ $commission->referredUser->email ?? '' }}</small>
                                </td>
                                <td>{{ priceCode($commission->amount_paid) }}</td>
                                <td>{{ priceCode($commission->commission_amount) }} ({{ $commission->commission_percentage }}%)</td>
                                <td>{{ str_replace('_', ' ', $commission->eligible_period) }}</td>
                                <td>
                                    @if ($commission->payoutRequest)
                                        <a href="{{ route('admin.affiliates.payout-requests.show', $commission->payoutRequest->id) }}"
                                            class="btn btn-sm btn-outline-primary">
                                            #{{ $commission->payoutRequest->id }} - {{ ucfirst($commission->payoutRequest->status) }}
                                        </a>
                                    @else
                                        <span class="text-muted">{{ admin_lang('Not requested') }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($commission->affiliate_payout_request_id)
                                        <span class="badge bg-light text-dark border text-uppercase">{{ $commission->status }}</span>
                                    @else
                                        <form action="{{ route('admin.affiliates.commissions.status', $commission->id) }}" method="POST" class="d-flex gap-2">
                                            @csrf
                                            <select name="status" class="form-select form-select-sm">
                                                @foreach (['pending', 'approved', 'rejected', 'cancelled'] as $status)
                                                    <option value="{{ $status }}" {{ $commission->status === $status ? 'selected' : '' }}>{{ ucfirst($status) }}</option>
                                                @endforeach
                                            </select>
                                            <button class="btn btn-sm btn-primary">{{ admin_lang('Save') }}</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">{{ admin_lang('No commission records found') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer border-top">
            <small class="text-muted">{{ admin_lang('Approve commissions here, but fulfill affiliate payouts from the dedicated payout requests page.') }}</small>
        </div>
        <div class="card-footer">
            {{ $commissions->links() }}
        </div>
    </div>
@endsection
