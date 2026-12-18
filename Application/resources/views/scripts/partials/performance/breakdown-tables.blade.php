@php
    $hasTradeBreakdown = isset($metrics['trade_breakdown']) && count($metrics['trade_breakdown']) > 0;
    $hasPeakDrawdown = $hasTradeBreakdown;
    $hasMonthly = isset($metrics['monthly_breakdown']) && count($metrics['monthly_breakdown']) > 0;
    $hasYearly = isset($metrics['yearly_breakdown']) && count($metrics['yearly_breakdown']) > 0;

    $firstTab = null;
    if ($hasPeakDrawdown) {
        $firstTab = 'peak-drawdown';
    } elseif ($hasMonthly) {
        $firstTab = 'monthly-breakdown';
    } elseif ($hasYearly) {
        $firstTab = 'yearly-breakdown';
    }
@endphp

@if($hasPeakDrawdown || $hasMonthly || $hasYearly)
<div class="performance-section mb-4">
    <h5 class="mb-3 text-dark">
        <i class="fa-solid fa-table text-purple me-2"></i>{{ lang('Performance Breakdown') }}
    </h5>
    
    {{-- Breakdown Tab Navigation --}}
    <ul class="nav nav-tabs nav-tabs-purple mb-3" id="breakdownTabNav" role="tablist">
        @if($hasPeakDrawdown)
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $firstTab === 'peak-drawdown' ? 'active' : '' }}" id="peak-drawdown-tab" data-bs-toggle="tab" data-bs-target="#peak-drawdown-content" type="button" role="tab" aria-controls="peak-drawdown-content" aria-selected="{{ $firstTab === 'peak-drawdown' ? 'true' : 'false' }}">
                <i class="fa-solid fa-chart-area me-2"></i>{{ lang('Peak & Drawdown') }}
            </button>
        </li>
        @endif
        @if($hasMonthly)
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $firstTab === 'monthly-breakdown' ? 'active' : '' }}" id="monthly-breakdown-tab" data-bs-toggle="tab" data-bs-target="#monthly-breakdown-content" type="button" role="tab" aria-controls="monthly-breakdown-content" aria-selected="{{ $firstTab === 'monthly-breakdown' ? 'true' : 'false' }}">
                <i class="fa-solid fa-calendar me-2"></i>{{ lang('Monthly') }}
            </button>
        </li>
        @endif
        @if($hasYearly)
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $firstTab === 'yearly-breakdown' ? 'active' : '' }}" id="yearly-breakdown-tab" data-bs-toggle="tab" data-bs-target="#yearly-breakdown-content" type="button" role="tab" aria-controls="yearly-breakdown-content" aria-selected="{{ $firstTab === 'yearly-breakdown' ? 'true' : 'false' }}">
                <i class="fa-solid fa-calendar-alt me-2"></i>{{ lang('Yearly') }}
            </button>
        </li>
        @endif
    </ul>

    {{-- Breakdown Tab Content --}}
    <div class="tab-content" id="breakdownTabContent">
        @if($hasPeakDrawdown)
        {{-- Peak & Drawdown Tab --}}
        <div class="tab-pane fade {{ $firstTab === 'peak-drawdown' ? 'show active' : '' }}" id="peak-drawdown-content" role="tabpanel" aria-labelledby="peak-drawdown-tab">
            @include('scripts.partials.performance.peak-drawdown-table', ['metrics' => $metrics])
        </div>
        @endif
        
        @if($hasMonthly)
        {{-- Monthly Breakdown --}}
        <div class="tab-pane fade {{ $firstTab === 'monthly-breakdown' ? 'show active' : '' }}" id="monthly-breakdown-content" role="tabpanel" aria-labelledby="monthly-breakdown-tab">
            @include('scripts.partials.performance.monthly-table', ['metrics' => $metrics])
        </div>
        @endif

        @if($hasYearly)
        {{-- Yearly Breakdown --}}
        <div class="tab-pane fade {{ $firstTab === 'yearly-breakdown' ? 'show active' : '' }}" id="yearly-breakdown-content" role="tabpanel" aria-labelledby="yearly-breakdown-tab">
            @include('scripts.partials.performance.yearly-table', ['metrics' => $metrics])
        </div>
        @endif
    </div>
</div>
@endif
