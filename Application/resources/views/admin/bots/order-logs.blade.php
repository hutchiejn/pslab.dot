@extends('admin.layouts.application')

@section('title', admin_lang('Order Logs'))

@section('content')
    <div class="card custom-card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.trading-bots.order-logs') }}" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">{{ admin_lang('Status') }}</label>
                    <select name="status" class="form-select">
                        <option value="">{{ admin_lang('All') }}</option>
                        @foreach (['success', 'failed', 'ignored'] as $status)
                            <option value="{{ $status }}" {{ request('status') === $status ? 'selected' : '' }}>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button class="btn btn-primary me-2">{{ admin_lang('Filter') }}</button>
                    <a href="{{ route('admin.trading-bots.order-logs') }}" class="btn btn-secondary">{{ admin_lang('Reset') }}</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card custom-card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>{{ admin_lang('Time') }}</th>
                            <th>{{ admin_lang('Bot') }}</th>
                            <th>{{ admin_lang('User') }}</th>
                            <th>{{ admin_lang('Event') }}</th>
                            <th>{{ admin_lang('PNL') }}</th>
                            <th>{{ admin_lang('Details') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($orders as $order)
                            <tr>
                                <td>{{ $order->created_at->format('M d, Y H:i:s') }}</td>
                                <td>{{ optional($order->bot)->name }}</td>
                                <td>{{ optional(optional($order->bot)->user)->name }}</td>
                                <td>{{ str_replace('_', ' ', ucfirst($order->name)) }}</td>
                                <td>{{ is_null($order->pnl) ? '-' : number_format($order->pnl, 2) }}</td>
                                <td class="text-muted small">{{ $order->description ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">{{ admin_lang('No records found') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $orders->appends(request()->query())->links() }}
        </div>
    </div>
@endsection
