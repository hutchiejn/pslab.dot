@extends('user.layouts.app')

@section('title', 'Multi-Coin Manager - ' . $bot->name)
@section('back', route('user.bots.show', $bot))

@section('content')
<div class="bot-ui pslab-mc-workspace">
    <div class="bot-hero d-flex justify-content-between align-items-start flex-wrap gap-3">
        <div>
            <a href="{{ route('user.bots.show', $bot) }}" class="text-decoration-none d-inline-flex align-items-center gap-2 mb-3 pslab-mc-back">
                <i class="fas fa-arrow-left" aria-hidden="true"></i> Back to Bot Details
            </a>
            <span class="bot-eyebrow d-block mb-2"><i class="fas fa-layer-group me-1" aria-hidden="true"></i> Manual trading configuration</span>
            <h4 class="mb-2">Multi-Coin Manager</h4>
            <p class="mb-0">{{ $bot->name }} · Configure exchange-specific coins, margin, and leverage.</p>
        </div>
        <span class="badge text-bg-secondary align-self-start">{{ $manualCoinDemoEnabled ? 'DEMO operator access' : 'Configuration only · No orders' }}</span>
    </div>
    <div class="d-flex justify-content-end mb-2">
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('user.bots.manual-coins.scope-audit', $bot) }}" target="_blank" rel="noopener noreferrer">
            <i class="fas fa-search me-1" aria-hidden="true"></i>Read-only position ownership audit
        </a>
    </div>
    @include('user.bots.partials.manual-coin-targets')
    @include('user.bots.partials.manual-coin-demo-lifecycle')
</div>
@endsection
