@extends($testerLayout ?? 'layouts.front')
@push('styles')
<link rel="stylesheet" href="{{ asset('assets/landing/css/crypto-tools.css') }}">
@endpush
@section('title', 'TradingView Strategy Tester - Upload and Analyze Backtest Results')
@section('description', 'Upload your TradingView strategy backtest Excel file and analyze comprehensive performance metrics. Calculate real profit/loss with custom order size and leverage. Get detailed insights on max drawdown, profit factor, win rate, and more.')
@section('keywords', 'TradingView analyzer, TradingView backtest, strategy tester, backtest analyzer, TradingView Excel upload, trading performance calculator, backtest metrics, TradingView strategy analysis, profit calculator, drawdown calculator')
@section('canonical', $testerCurrentUrl ?? route('tools.tradingview-strategy-tester'))

@push('head')
<x-seo.structured-data type="software" :data="[
    'name' => 'TradingView Strategy Tester',
    'description' => 'Upload and analyze TradingView strategy backtest Excel files with custom order size and leverage settings. Calculate comprehensive performance metrics including profit factor, max drawdown, win rate, and capital requirements.',
    'features' => [
        'TradingView Excel file upload (xlsx, xls, csv)',
        'Custom order size and leverage configuration',
        'Real-time profit/loss calculation',
        'Max drawdown analysis',
        'Profit factor calculation',
        'Win rate statistics',
        'Trade-by-trade analysis',
        'Capital requirement estimation',
        'Performance charts and visualizations',
        'Exportable reports'
    ],
    'url' => $testerCurrentUrl ?? route('tools.tradingview-strategy-tester')
]" />
@if (empty($toolOnlyShell))
    <x-seo.structured-data type="breadcrumb" :data="[
        ['name' => 'Home', 'url' => route('home')],
        ['name' => 'Tools', 'url' => route('tools')],
        ['name' => 'TradingView Strategy Tester', 'url' => route('tools.tradingview-strategy-tester')]
    ]" />
@endif
@endpush

@push('scripts_libs')
<script src="{{ asset('assets/vendor/libs/chartjs/chart.min.js') }}"></script>
{{-- User bundle includes: performance-tables.js, tradingview-analyzer-integration.js --}}
{{-- App bundle includes: fingerprint-tracker.js, tool-usage-handler.js, landing.js --}}
@vite('resources/js/user.js')
@endpush



@section('content')
<main id="main-content" class="ct-legacy">
    <section class="ldp-section py-5">
        <div class="container" id="tradingviewTesterApp"
            data-tool-only-mode="{{ !empty($toolOnlyShell) ? '1' : '0' }}"
            data-uses-shared-session-auth="{{ !empty($usesSharedSessionAuth) ? '1' : '0' }}"
            data-initial-authenticated="{{ !empty($initiallyAuthenticated) ? '1' : '0' }}"
            data-auth-status-url="{{ $toolAuthStatusUrl ?? route('api.tool-auth-status', 'tradingview-analyzer') }}"
            data-usage-url="{{ $toolUsageInfoUrl ?? route('api.tool-usage-info', 'tradingview-analyzer') }}"
            data-main-login-url="{{ $mainLoginUrl ?? route('login') }}"
            data-main-register-url="{{ $mainRegisterUrl ?? route('register') }}"
            data-main-home-url="{{ $mainHomeUrl ?? route('home') }}"
            data-guest-access-copy="Sign in on {{ $settings->general->site_name ?? 'Tradeless' }} to use this tester. Your daily usage status will appear above after login."
            data-authenticated-access-copy="Upload your TradingView backtest Excel file and enter your order size and leverage to calculate performance metrics. Your current daily usage status is shown above.">
            @if (empty($toolOnlyShell))
                {{-- Breadcrumb Navigation --}}
                @include('tools.partials.breadcrumb', ['current' => 'TradingView Strategy Tester'])
            @endif

            {{-- Page Header --}}
            <header class="ct-hero ct-detail-hero">
                <span class="ct-eyebrow">Strategy analysis</span>
                <h1 class="ldp-section-title h2 mb-3">TradingView Strategy Tester</h1>
                <p class="ldp-section-sub mb-3">
                    Import a TradingView backtest, set your order size and leverage, and review the impact on profit factor, drawdown and capital requirements.
                </p>
                @if (empty($toolOnlyShell))
                    <a href="{{ route('tools.crypto', 'strategy-backtester') }}">Run a moving-average backtest from closing prices</a>
                @endif
            </header>

            {{-- Upload & Calculation Form --}}
            <div class="ldp-glass p-3 p-md-4 mb-4 ct-legacy-workspace">
                <div class="ct-panel-head"><span class="ct-step" aria-hidden="true">01</span><div><h2>Upload &amp; configure</h2><p>Choose an exported report and set the trade assumptions.</p></div></div>
                <div id="toolUsageInfo" class="mb-3"></div>
                <div id="loginRequiredNotice" class="ldp-soft p-3 mb-3 d-none" style="border-left: 3px solid var(--ldp-accent);">
                    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                        <div>
                            <strong class="ldp-tiny d-block mb-1">Sign in required</strong>
                            <span class="ldp-tiny" id="loginRequiredMessage">Please sign in on the main site to use the TradingView Strategy Tester.</span>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <a href="{{ $mainLoginUrl ?? route('login') }}" id="loginRequiredLoginLink" class="btn ldp-btn-outline btn-sm">Sign In</a>
                            <a href="{{ $mainRegisterUrl ?? route('register') }}" id="loginRequiredRegisterLink" class="btn ldp-btn-gradient btn-sm">Sign Up</a>
                        </div>
                    </div>
                </div>
                <p class="ldp-section-sub mb-3" id="testerAccessCopy">
                    @if (!empty($toolOnlyShell) && !empty($initiallyAuthenticated))
                        Upload your TradingView backtest Excel file and enter your order size and leverage to calculate performance metrics. Your current daily usage status is shown above.
                    @else
                        Upload your TradingView backtest Excel file and enter your order size and leverage to calculate performance metrics.
                        @if (!empty($toolOnlyShell))
                            Sign in on {{ $settings->general->site_name ?? 'Tradeless' }} to use this tester. Your daily usage status will appear above after login.
                        @endif
                    @endif
                </p>
                
                {{-- File Upload with Custom Styling --}}
                <div class="mb-3">
                    <label for="tvExcelFile" class="form-label ldp-tiny mb-2">TradingView Excel File <span class="text-danger">*</span></label>
                    <div class="custom-file-upload ct-upload-surface">
                        <input type="file" id="tvExcelFile" class="d-none" accept=".xlsx,.xls,.csv" />
                        <button type="button" class="btn btn-outline-primary ldp-btn-gradient" id="fileSelectBtn">
                            <i class="fa fa-file-excel me-2"></i>Choose File
                        </button>
                        <span id="fileNameDisplay" role="status" class="ldp-tiny" style="color: var(--ldp-muted);">No file selected</span>
                    </div>
                    <small class="ldp-tiny mt-2 d-block" style="color: var(--ldp-muted);">
                        <i class="fa fa-info-circle me-1"></i>Export your strategy backtest from TradingView as Excel format (xlsx, xls, or csv)
                    </small>
                </div>
                
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="userOrderSize" class="form-label ldp-tiny mb-1">Order Size (USDT) <span class="text-danger">*</span></label>
                        <input type="number" id="userOrderSize" class="form-control form-control-lg ldp-input" 
                            value="1000" 
                            placeholder="e.g. 1000" step="0.01" min="0.01" required autocomplete="off" />
                        <small class="ldp-tiny mt-1 d-block" style="color: var(--ldp-muted);">Base amount for each trade</small>
                    </div>
                    <div class="col-md-6">
                        <label for="userLeverage" class="form-label ldp-tiny mb-1">Leverage <span class="text-danger">*</span></label>
                        <input type="number" id="userLeverage" class="form-control form-control-lg ldp-input" 
                            value="10" 
                            placeholder="e.g. 10" step="0.1" min="1" max="125" required autocomplete="off" />
                        <small class="ldp-tiny mt-1 d-block" style="color: var(--ldp-muted);">Multiplier applied to order size</small>
                    </div>
                </div>
                
                <div class="mt-3 ct-legacy-actions">
                    <button type="button" id="uploadAnalyzeBtn" class="btn ldp-btn-gradient btn-lg" 
                        data-upload-url="{{ $uploadUrl ?? route('tools.tradingview-strategy-tester.upload') }}">
                        <i class="fa fa-upload me-2"></i>Upload & Analyze
                    </button>
                    <button type="button" id="recalculateBtn" class="btn ldp-btn-gradient-secondary btn-lg" disabled
                        data-calculate-url="{{ $calculateUrl ?? route('tools.tradingview-strategy-tester.calculate') }}">
                        <i class="fa fa-calculator me-2"></i>Recalculate
                    </button>
                </div>
                
                {{-- Loading Indicator --}}
                <div id="performanceLoading" class="ldp-soft p-3 mt-3 d-none">
                    <div class="d-flex align-items-center">
                        <div class="spinner-border spinner-border-sm me-2" role="status" style="color: var(--ldp-accent);">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <span id="loadingMessage" class="ldp-tiny">Uploading and analyzing file...</span>
                    </div>
                </div>
                
                {{-- Error Display --}}
                <div id="performanceError" role="alert" class="ldp-soft p-3 mt-3 d-none" style="border-left: 3px solid var(--ldp-error);">
                    <div class="d-flex align-items-start gap-2">
                        <i class="fas fa-exclamation-circle" style="color: var(--ldp-error); margin-top: 2px;"></i>
                        <div>
                            <strong class="ldp-tiny">Error:</strong>
                            <span id="performanceErrorMessage" class="ldp-tiny d-block mt-1"></span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Performance Results Container --}}
            <div id="performanceResults" class="performance-metrics d-none" 
                role="region" aria-label="Strategy performance results"
                data-render-url="{{ $renderUrl ?? route('tools.tradingview-strategy-tester.render') }}">
                {{-- Results will be dynamically inserted here by JavaScript --}}
            </div>

            @if (empty($toolOnlyShell))
                {{-- Related Tools Section --}}
                <div class="ldp-glass p-4 mt-4">
                    <h2 class="h5 mb-3">Related Trading Tools</h2>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <a href="{{ route('tools.strategy-analyzer') }}" class="text-decoration-none">
                                <div class="ldp-soft p-3 h-100">
                                    <div class="d-flex align-items-start gap-3">
                                        <i class="fas fa-chart-line fa-2x" style="color: var(--ldp-accent);" aria-hidden="true"></i>
                                        <div>
                                            <h3 class="h6 mb-1">Strategy Analyzer</h3>
                                            <p class="ldp-tiny mb-0" style="color: var(--ldp-muted);">Analyze pre-loaded strategies with custom settings</p>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>
                        <div class="col-md-6">
                            <a href="{{ route('tools') }}" class="text-decoration-none">
                                <div class="ldp-soft p-3 h-100">
                                    <div class="d-flex align-items-start gap-3">
                                        <i class="fas fa-tools fa-2x" style="color: var(--ldp-accent);" aria-hidden="true"></i>
                                        <div>
                                            <h3 class="h6 mb-1">All Trading Tools</h3>
                                            <p class="ldp-tiny mb-0" style="color: var(--ldp-muted);">Browse all available trading analysis tools</p>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </section>
</main>

@endsection
