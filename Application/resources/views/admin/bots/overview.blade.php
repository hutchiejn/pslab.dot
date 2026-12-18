@extends('admin.layouts.application')

@section('title', admin_lang('Trading Bots'))

@section('content')
    <div class="row g-3 mb-4">
        @foreach ($stats as $label => $value)
            <div class="col-md-4 col-xl-2">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <p class="text-muted mb-1">{{ ucwords(str_replace('_', ' ', $label)) }}</p>
                        <h4 class="mb-0">{{ $value }}</h4>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card custom-card h-100">
                <div class="card-header">
                    <h5 class="card-title mb-0">{{ admin_lang('Recent Webhooks') }}</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>{{ admin_lang('Bot') }}</th>
                                    <th>{{ admin_lang('User') }}</th>
                                    <th>{{ admin_lang('Signal') }}</th>
                                    <th>{{ admin_lang('Status') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($recentEvents as $event)
                                    <tr>
                                        <td>{{ optional($event->bot)->name }}</td>
                                        <td>{{ optional(optional($event->bot)->user)->name }}</td>
                                        <td>{{ strtoupper($event->symbol ?: '-') }} / {{ $event->action ?: '-' }}</td>
                                        <td><span class="badge bg-secondary">{{ ucfirst($event->status) }}</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-center text-muted py-4">{{ admin_lang('No records found') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card custom-card h-100">
                <div class="card-header">
                    <h5 class="card-title mb-0">{{ admin_lang('Recent Trade Logs') }}</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>{{ admin_lang('Bot') }}</th>
                                    <th>{{ admin_lang('User') }}</th>
                                    <th>{{ admin_lang('Event') }}</th>
                                    <th>{{ admin_lang('PNL') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($recentOrders as $order)
                                    <tr>
                                        <td>{{ optional($order->bot)->name }}</td>
                                        <td>{{ optional(optional($order->bot)->user)->name }}</td>
                                        <td>{{ str_replace('_', ' ', ucfirst($order->name)) }}</td>
                                        <td>{{ is_null($order->pnl) ? '-' : number_format($order->pnl, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-center text-muted py-4">{{ admin_lang('No records found') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
