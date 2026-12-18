@extends('admin.layouts.application')

@section('title', admin_lang('Public Bot Marketplace'))

@section('content')
    <div class="mb-4 d-flex justify-content-between align-items-center">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ admin_lang('Dashboard') }}</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('admin.trading-bots.overview') }}">{{ admin_lang('Trading Bots') }}</a></li>
                    <li class="breadcrumb-item active">{{ admin_lang('Public Marketplace') }}</li>
                </ol>
            </nav>
        </div>
        <a href="{{ route('public-bots.index') }}" target="_blank" class="btn btn-outline-primary">
            {{ admin_lang('View Public Page') }}
        </a>
    </div>

    <div class="card custom-card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.trading-bots.public') }}" class="row g-3 align-items-end">
                <div class="col-md-6">
                    <label class="form-label">{{ admin_lang('Search') }}</label>
                    <input type="text" name="search" class="form-control" value="{{ request('search') }}" placeholder="{{ admin_lang('Bot, owner, or symbol') }}">
                </div>
                <div class="col-md-6">
                    <button class="btn btn-primary">{{ admin_lang('Filter') }}</button>
                    <a href="{{ route('admin.trading-bots.public') }}" class="btn btn-secondary">{{ admin_lang('Reset') }}</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card custom-card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>{{ admin_lang('Bot') }}</th>
                            <th>{{ admin_lang('Owner') }}</th>
                            <th>{{ admin_lang('Exchange') }}</th>
                            <th>{{ admin_lang('Performance') }}</th>
                            <th>{{ admin_lang('Metrics Access') }}</th>
                            <th>{{ admin_lang('Copiers') }}</th>
                            <th>{{ admin_lang('Status') }}</th>
                            <th class="text-end">{{ admin_lang('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($bots as $bot)
                            @php
                                $pnl = (float) ($bot->cumulative_pnl ?? 0);
                                $pnlClass = $pnl > 0 ? 'text-success' : ($pnl < 0 ? 'text-danger' : 'text-muted');
                            @endphp
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $bot->public_title ?: $bot->name }}</div>
                                    <div class="text-muted small">{{ $bot->symbol }} &middot; {{ ucfirst($bot->bot_type) }}</div>
                                    @if ($bot->public_slug)
                                        <a href="{{ route('public-bots.show', $bot->public_slug) }}" target="_blank" class="small">{{ $bot->public_slug }}</a>
                                    @endif
                                </td>
                                <td>
                                    <div>{{ $bot->user?->name ?: '-' }}</div>
                                    <div class="text-muted small">{{ $bot->user?->email ?: '-' }}</div>
                                </td>
                                <td>
                                    <div>{{ $bot->exchangeApiKey?->exchange?->displayLabel() ?: '-' }}</div>
                                    <div class="text-muted small">{{ $bot->is_live ? 'Live' : 'Testnet' }}</div>
                                </td>
                                <td>
                                    <div class="fw-semibold {{ $pnlClass }}">{{ $pnl > 0 ? '+' : '' }}{{ number_format($pnl, 2) }} USDT</div>
                                    <div class="small text-muted">{{ (int) $bot->total_trades }} trades</div>
                                </td>
                                <td>
                                    <form
                                        action="{{ route('admin.trading-bots.public.metrics-visibility', $bot) }}"
                                        method="POST"
                                        class="d-flex align-items-center gap-2">
                                        @csrf
                                        <input type="hidden" name="public_metrics_require_auth" value="0">
                                        <div class="form-check form-switch mb-0">
                                            <input
                                                class="form-check-input"
                                                type="checkbox"
                                                role="switch"
                                                name="public_metrics_require_auth"
                                                value="1"
                                                id="publicMetricsRequireAuth{{ $bot->id }}"
                                                onchange="this.form.submit()"
                                                @checked($bot->public_metrics_require_auth)>
                                            <label
                                                class="form-check-label small text-nowrap"
                                                for="publicMetricsRequireAuth{{ $bot->id }}">
                                                {{ $bot->public_metrics_require_auth ? admin_lang('Sign-in required') : admin_lang('Public') }}
                                            </label>
                                        </div>
                                    </form>
                                </td>
                                <td>{{ (int) $bot->active_copiers_count }}</td>
                                <td>
                                    <span class="badge {{ $bot->is_public ? 'bg-success' : 'bg-secondary' }}">
                                        {{ $bot->is_public ? admin_lang('Public') : admin_lang('Private') }}
                                    </span>
                                    @if ($bot->is_public)
                                        <div class="small text-muted mt-1">
                                            {{ $bot->isActive() ? admin_lang('Running') : admin_lang('Not running — copy unavailable') }}
                                        </div>
                                        <div class="small text-muted">
                                            {{ $bot->isPublicAccessAvailableToAllPlans() ? admin_lang('All-plan listing') : admin_lang('Selected plans only — hidden from guests') }}
                                        </div>
                                        @if (trim((string) $bot->public_slug) === '')
                                            <div class="small text-danger">{{ admin_lang('Missing public slug') }}</div>
                                        @endif
                                    @endif
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('admin.trading-bots.public.edit', $bot) }}" class="btn btn-sm btn-primary">{{ admin_lang('Edit') }}</a>
                                    @if ($bot->is_public)
                                        <form action="{{ route('admin.trading-bots.public.unlist', $bot) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button class="btn btn-sm btn-warning">{{ admin_lang('Unlist') }}</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">{{ admin_lang('No parent bots found.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="mt-3">
        {{ $bots->links() }}
    </div>
@endsection
