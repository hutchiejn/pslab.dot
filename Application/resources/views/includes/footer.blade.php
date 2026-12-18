@php
   
    $sharedSettings = $settings ?? null;
    $footerSiteName = data_get($sharedSettings, 'general.site_name', config('app.name', 'Tradeless'));
    $contactPageEnabled = (bool) data_get(settings('actions'), 'contact_page', false);
@endphp
<footer class="ldp-footer-container">
    <div class="container">
        @if(request()->routeIs('affiliates', 'affiliates.terms'))
            <a href="{{ route('home') }}" class="logo d-inline-block mb-4" aria-label="{{ $footerSiteName }} home">@include('includes.brand')</a>
        @endif
        <div class="footer-disclaimer mb-4">
            <p class="ldp-tiny text-muted mb-3">
                Trading carries significant risks, and many individuals may incur losses through their trading activities. The material provided on this site is not intended as, nor should it be interpreted as, financial advice. Decisions to buy, sell, hold, or trade securities, commodities, or other market instruments carry inherent risks and should ideally be made with the guidance of qualified financial professionals. It is important to note that past performance is not indicative of future results.
            </p>
            <p class="ldp-tiny text-muted mb-3">
                Hypothetical or simulated performance outcomes have inherent limitations. Unlike actual trading records, simulated outcomes do not reflect real trading activity. Additionally, since these trades have not been executed, the results might have either overestimated or underestimated the effects of various market factors, such as liquidity constraints. Simulated trading models typically benefit from hindsight and rely on historical data. There is no guarantee that any account will achieve results similar to those demonstrated.
            </p>
            <p class="ldp-tiny text-muted mb-3">
                As providers of technical analysis tools for charting platforms, we do not have access to our customers&apos; personal trading accounts or brokerage statements. Consequently, we cannot assess whether our customers perform better or worse than the average trader based on the tools or content we offer.
            </p>
            <p class="ldp-tiny text-muted mb-0">
                TradingView logo and charts used on this site are by TradingView in which our tools are built on. TradingView&reg; is a registered trademark of TradingView, Inc. <a href="{{ tradingviewAffiliateUrl('https://www.tradingview.com') }}" target="_blank" rel="noopener noreferrer" class="ldp-footer-link">https://www.TradingView.com</a>.
            </p>
        </div>
        
        <div class="ldp-footer-divider"></div>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-3 ldp-footer-text">
            <div>© <span id="year"></span> {{ $footerSiteName }} - All rights reserved.</div>
            <div class="d-flex flex-wrap gap-3 align-items-center">
                <a href="{{ route('learn.index') }}" class="ldp-footer-link">Learn</a>
                <span class="ldp-footer-separator">|</span>
                <a href="{{ route('about') }}" class="ldp-footer-link">About Us</a>
                <span class="ldp-footer-separator">|</span>
                <a href="{{ route('affiliates') }}" class="ldp-footer-link">Affiliates</a>
                @if(request()->routeIs('affiliates', 'affiliates.terms'))
                    <span class="ldp-footer-separator">|</span><a href="{{ route('pricing') }}" class="ldp-footer-link">Pricing</a>
                    <span class="ldp-footer-separator">|</span><a href="{{ route('affiliates.terms') }}" class="ldp-footer-link">Affiliate Terms</a>
                    <span class="ldp-footer-separator">|</span><a href="{{ route('disclaimer') }}" class="ldp-footer-link">Risk Disclosure</a>
                @endif
                @if ($contactPageEnabled)
                    <span class="ldp-footer-separator">|</span>
                    <a href="{{ route('contact') }}" class="ldp-footer-link">Contact Us</a>
                @endif
                <span class="ldp-footer-separator">|</span>
                <a href="{{ route('terms') }}" class="ldp-footer-link">Terms of Service</a>
                <span class="ldp-footer-separator">|</span>
                <a href="{{ route('privacy') }}" class="ldp-footer-link">Privacy Policy</a>
                <span class="ldp-footer-separator">|</span>
                <a href="{{ route('refund') }}" class="ldp-footer-link">Refund Policy</a>
                <span class="ldp-footer-separator">|</span>
                <a href="{{ route('disclaimer') }}" class="ldp-footer-link">Disclaimer</a>
            </div>
        </div>
    </div>
</footer>

{{-- Initialize current year for copyright --}}
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const yearEl = document.getElementById('year');
        if (yearEl) {
            yearEl.textContent = new Date().getFullYear();
        }
    });
</script>
