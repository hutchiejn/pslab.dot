@extends('admin.layouts.grid')
@section('title', admin_lang('Expired TradingView Access'))

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/vendor/admin/css/script-access-modal.css') }}">
@endpush

@section('content')

    <div class="card">
        <table class="datatable50 table w-100">
            <thead>
                <tr>
                    <th class="tb-w-2x">{{ admin_lang('#') }}</th>
                    <th class="tb-w-3x">{{ admin_lang('User') }}</th>
                    <th class="tb-w-3x">{{ admin_lang('TradingView Username') }}</th>
                    <th class="tb-w-3x">{{ admin_lang('Expired Usernames') }}</th>
                    <th class="tb-w-3x">{{ admin_lang('Subscription Status') }}</th>
                    <th class="tb-w-3x">{{ admin_lang('Expiry Date') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tradingviewUsernames as $tradingviewUsername)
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
                            <span class="badge bg-danger">
                                {{ $tradingviewUsername->user->tradingview_usernames->where('status', \App\Models\TradingviewUsername::STATUS_EXPIRED)->count() }}
                            </span>
                        </td>
                        <td>
                            <span class="badge bg-danger">{{ admin_lang('Expired') }}</span>
                            @if($tradingviewUsername->user->subscription)
                                <small class="d-block text-muted">{{ $tradingviewUsername->user->subscription->plan->name ?? 'N/A' }}</small>
                            @endif
                        </td>
                        <td>
                            @if($tradingviewUsername->user->subscription)
                                {{ $tradingviewUsername->user->subscription->expiry_at ? dateFormat($tradingviewUsername->user->subscription->expiry_at) : 'N/A' }}
                            @else
                                <span class="text-muted">{{ admin_lang('No subscription') }}</span>
                            @endif
                        </td>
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
                                            <i class="fas fa-code me-2"></i>{{ admin_lang('View Pinescripts Access') }}
                                        </button>
                                    </li>
                                    <li>
                                        <hr class="dropdown-divider" />
                                    </li>
                                    <li>
                                        <form action="{{ route('admin.tradingview.remove', $tradingviewUsername) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="dropdown-item text-danger" 
                                                    onclick="return confirm('{{ admin_lang('Are you sure you want to remove this access?') }}')">
                                                <i class="fas fa-trash me-2"></i>{{ admin_lang('Remove Access') }}
                                            </button>
                                        </form>
                                    </li>
                                </ul>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-5">
                            <i class="fas fa-clock fa-3x text-muted mb-3 d-block"></i>
                            <h5 class="text-muted">{{ admin_lang('No expired TradingView access') }}</h5>
                            <p class="text-muted">{{ admin_lang('No TradingView access has expired yet.') }}</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('admin.tradingview.partials.script-access-modal')
@endsection

@push('scripts')
    <script src="{{ asset('assets/vendor/admin/js/script-access-manager.js') }}"></script>
@endpush
