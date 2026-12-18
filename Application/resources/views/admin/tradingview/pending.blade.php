@extends('admin.layouts.grid')
@section('title', admin_lang('Pending TradingView Requests'))

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/vendor/admin/css/script-access-modal.css') }}">
@endpush

@section('content')

    <div class="card">
        @if($tradingviewUsernames->isEmpty())
            <div class="card-body text-center py-5">
                <i class="fas fa-inbox fa-3x text-muted mb-3 d-block"></i>
                <h5 class="text-muted">{{ admin_lang('No pending TradingView requests') }}</h5>
                <p class="text-muted">{{ admin_lang('All TradingView access requests have been processed.') }}</p>
            </div>
        @else
            <table class="datatable50 table w-100">
                <thead>
                    <tr>
                        <th class="tb-w-2x">{{ admin_lang('#') }}</th>
                        <th class="tb-w-3x">{{ admin_lang('User') }}</th>
                        <th class="tb-w-3x">{{ admin_lang('TradingView Username') }}</th>
                        <th class="tb-w-3x">{{ admin_lang('Subscription') }}</th>
                        <th class="tb-w-3x">{{ admin_lang('Request Date') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tradingviewUsernames as $tradingviewUsername)
                        <tr class="item">
                            <td>{{ $tradingviewUsername->id }}</td>
                            <td>
                                <div class="d-flex align-items-center">
                                    <img src="{{ asset($tradingviewUsername->user->avatar ?? 'images/avatars/default.png') }}" 
                                         alt="{{ $tradingviewUsername->user->name }}" 
                                         class="rounded-circle me-2" 
                                         width="32" height="32">
                                    <div>
                                        <div class="fw-bold">{{ $tradingviewUsername->user->name }}</div>
                                        <small class="text-muted">{{ $tradingviewUsername->user->email }}</small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <strong>{{ $tradingviewUsername->username }}</strong>
                            </td>
                            <td>
                                @if($tradingviewUsername->user->subscription && $tradingviewUsername->user->subscription->isActive())
                                    <span class="badge bg-success">{{ admin_lang('Active') }}</span>
                                    <small class="d-block text-muted">{{ $tradingviewUsername->user->subscription->plan->name ?? 'N/A' }}</small>
                                @elseif($tradingviewUsername->user->subscription)
                                    <span class="badge bg-warning">{{ admin_lang('Inactive') }}</span>
                                    <small class="d-block text-muted">{{ $tradingviewUsername->user->subscription->plan->name ?? 'N/A' }}</small>
                                @else
                                    <span class="badge bg-danger">{{ admin_lang('No Subscription') }}</span>
                                @endif
                            </td>
                            <td>{{ dateFormat($tradingviewUsername->created_at) }}</td>
                            <td>
                                <div class="text-end">
                                    <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                        aria-expanded="true">
                                        <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                        <li>
                                            <button type="button" class="dropdown-item text-info view-script-access-btn" 
                                                    data-tradingview-id="{{ $tradingviewUsername->id }}">
                                                <i class="fas fa-code me-2"></i>{{ admin_lang('View to approve access') }}
                                            </button>
                                        </li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @include('admin.tradingview.partials.script-access-modal')
@endsection

@push('scripts')
    <script src="{{ asset('assets/vendor/admin/js/script-access-manager.js') }}"></script>
@endpush
