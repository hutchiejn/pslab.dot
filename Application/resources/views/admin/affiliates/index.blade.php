@extends('admin.layouts.grid')
@section('title', admin_lang('Affiliates'))
@section('content')
    <div class="card custom-card">
        <div class="card-header">{{ admin_lang('Affiliate Users') }}</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ admin_lang('User') }}</th>
                            <th>{{ admin_lang('Referral Code') }}</th>
                            <th>{{ admin_lang('Custom %') }}</th>
                            <th>{{ admin_lang('Referred Users') }}</th>
                            <th>{{ admin_lang('Commission Total') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($affiliates as $affiliate)
                            <tr>
                                <td>{{ $affiliate->id }}</td>
                                <td>
                                    <div>{{ $affiliate->name }}</div>
                                    <small class="text-muted">{{ $affiliate->email }}</small>
                                </td>
                                <td>{{ $affiliate->referral_code }}</td>
                                <td>{{ is_null($affiliate->affiliate_commission_percentage) ? 'Default' : $affiliate->affiliate_commission_percentage . '%' }}</td>
                                <td>{{ $affiliate->referred_users_count }}</td>
                                <td>{{ priceCode((float) ($affiliate->affiliate_commissions_sum_commission_amount ?? 0)) }}</td>
                                <td>
                                    <a href="{{ route('admin.affiliates.show', $affiliate->id) }}" class="btn btn-sm btn-primary">{{ admin_lang('View') }}</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">{{ admin_lang('No affiliate users found') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer">
            {{ $affiliates->links() }}
        </div>
    </div>
@endsection
