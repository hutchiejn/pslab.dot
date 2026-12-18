@extends('admin.layouts.grid')
@section('title', admin_lang('Affiliate Payout Requests'))
@section('content')
    <div class="card custom-card">
        <div class="card-header">{{ admin_lang('Payout Requests') }}</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ admin_lang('Affiliate') }}</th>
                            <th>{{ admin_lang('Amount') }}</th>
                            <th>{{ admin_lang('Method') }}</th>
                            <th>{{ admin_lang('Commissions') }}</th>
                            <th>{{ admin_lang('Requested') }}</th>
                            <th>{{ admin_lang('Status') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($payoutRequests as $payoutRequest)
                            <tr>
                                <td>{{ $payoutRequest->id }}</td>
                                <td>
                                    <div>{{ $payoutRequest->affiliateUser->name ?? '--' }}</div>
                                    <small class="text-muted">{{ $payoutRequest->affiliateUser->email ?? '' }}</small>
                                </td>
                                <td>{{ priceCode($payoutRequest->total_amount) }}</td>
                                <td>{{ ucfirst(str_replace('_', ' ', $payoutRequest->payout_method)) }}</td>
                                <td>{{ $payoutRequest->commissions->count() }}</td>
                                <td>{{ $payoutRequest->requested_at ? dateFormat($payoutRequest->requested_at) : dateFormat($payoutRequest->created_at) }}</td>
                                <td><span class="badge bg-secondary text-uppercase">{{ $payoutRequest->status }}</span></td>
                                <td>
                                    <a href="{{ route('admin.affiliates.payout-requests.show', $payoutRequest->id) }}"
                                        class="btn btn-sm btn-primary">{{ admin_lang('View') }}</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">{{ admin_lang('No payout requests found') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer">
            {{ $payoutRequests->links() }}
        </div>
    </div>
@endsection
