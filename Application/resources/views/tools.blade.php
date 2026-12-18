@extends('layouts.front')
@php
    // Resolve the same public catalog if a caller renders this view without data.
    $tools = $tools ?? app(\App\Services\ToolsDirectoryService::class)->catalog();
@endphp
@section('title', 'Free Crypto Tools, Calculators and Strategy Backtesting')
@section('description', 'Plan a trade, compare exchange costs, track Bitcoin sentiment and test a strategy with free crypto calculators and market tools.')
@section('canonical', route('tools'))
@push('head')
<x-seo.structured-data type="webpage-list" :data="['name' => 'Free crypto tools', 'url' => route('tools'), 'items' => $tools->values()->all()]" />
<x-seo.structured-data type="breadcrumb" :data="[['name' => 'Home', 'url' => route('home')], ['name' => 'Tools', 'url' => route('tools')]]" />
@endpush
@push('styles')
<link rel="stylesheet" href="{{ asset('assets/vendor/libs/bootstrap/bootstrap-icons/bootstrap-icons.min.css') }}">
<link rel="stylesheet" href="{{ asset('assets/landing/css/crypto-tools.css') }}">
@endpush
@push('scripts')
<script type="module" src="{{ asset('assets/extra/js/tools-directory.js') }}"></script>
@endpush
@section('content')
<main id="main-content" class="ct-page ct-directory container py-5">
    @include('tools.partials.breadcrumb', ['current' => 'Tools'])
    @php
        $groups = $tools->groupBy('group');
        $showPerformanceTable = canAccessStrategyPerformanceTable();
        $totalTools = $tools->count() + (int) $showPerformanceTable;
        $groupDescriptions = [
            'Trade planning' => 'Plan position size, potential returns and trade risk.',
            'Costs & holdings' => 'Understand fees, conversions and portfolio value.',
            'Market research' => 'Explore market conditions and test trading ideas.',
            'Strategy analysis' => 'Review historical strategy and marketplace performance.',
        ];
    @endphp
    <header class="ct-hero ct-directory-hero">
        <span class="ct-eyebrow">Trading workspace</span>
        <h1>Free crypto tools</h1>
        <p>Plan trades, calculate costs, explore market data and analyze strategies — all in one place.</p>
        <div class="ct-directory-meta">
            <span><i class="bi bi-grid" aria-hidden="true"></i> {{ $totalTools }} available tools</span>
            <span>{{ $groups->count() }} categories</span>
        </div>
    </header>
    <div class="ct-filter-shell" id="tool-filters" hidden>
        <div class="ct-toolbar">
            <label class="ct-search"><i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden">Search tools</span><input type="search" id="tool-search" placeholder="Search by name or purpose…" autocomplete="off"></label>
            <label class="ct-category-select"><span class="visually-hidden" id="tool-category-label">Category</span><select id="tool-category" aria-labelledby="tool-category-label" class="form-select">
                <option value="">All categories</option>
                @foreach ($groups as $group => $items)
                    <option value="{{ Str::slug($group) }}">{{ $group }}</option>
                @endforeach
            </select></label>
            <span class="ct-scale" id="tool-count" role="status"></span>
        </div>
        <div class="ct-category-chips" role="group" aria-label="Filter by category">
            <button type="button" data-category="" aria-pressed="true">All tools <span>{{ $totalTools }}</span></button>
            @foreach ($groups as $group => $items)
                <button type="button" data-category="{{ Str::slug($group) }}" aria-pressed="false">{{ $group }} <span>{{ $items->count() + (int) ($group === 'Strategy analysis' && $showPerformanceTable) }}</span></button>
            @endforeach
        </div>
    </div>
    <div id="tool-empty" class="ct-empty" hidden>
        <i class="bi bi-search" aria-hidden="true"></i>
        <h2>No matching tools</h2>
        <p>Try a different search or category.</p>
        <button type="button" class="btn btn-outline-secondary">Clear filters</button>
    </div>
    @foreach ($groups as $group => $items)
        <section class="ct-group" id="{{ Str::slug($group) }}">
            <header class="ct-group-head">
                <div><h2>{{ $group }}</h2><p>{{ $groupDescriptions[$group] ?? '' }}</p></div>
                <span class="ct-group-count">{{ $items->count() + (int) ($group === 'Strategy analysis' && $showPerformanceTable) }} tools</span>
            </header>
            <div class="ct-grid">
                @foreach ($items as $item)
                    <a class="ct-card" href="{{ $item['url'] }}">
                        <span class="ct-card-icon"><i class="bi bi-{{ ['coins'=>'cash-coin','balance-scale'=>'rulers','bullseye'=>'bullseye','shield-alt'=>'shield','percent'=>'percent','calendar-alt'=>'calendar3','exchange-alt'=>'arrow-left-right','chart-pie'=>'pie-chart','columns'=>'layout-split','chart-line'=>'graph-up','cube'=>'box','tachometer-alt'=>'speedometer2','file-import'=>'file-earmark-spreadsheet'][$item['icon']] ?? 'grid' }}" aria-hidden="true"></i></span>
                        <h3>{{ $item['name'] }}</h3>
                        <p>{{ $item['description'] }}</p>
                        <span class="ct-card-action">Open tool <span aria-hidden="true">→</span></span>
                    </a>
                @endforeach
                @if ($group === 'Strategy analysis' && $showPerformanceTable)
                    <a class="ct-card" href="{{ route('tools.strategy-performance-table') }}">
                        <span class="ct-card-icon"><i class="bi bi-table" aria-hidden="true"></i></span>
                        <h3>Marketplace Bot Performance Table</h3>
                        <p>Compare marketplace bots over a shared date range.</p>
                        <span class="ct-card-action">Open tool <span aria-hidden="true">→</span></span>
                    </a>
                @endif
            </div>
        </section>
    @endforeach
</main>
@endsection
