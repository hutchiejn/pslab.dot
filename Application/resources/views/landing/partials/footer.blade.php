<footer class="ldp-footer-container">
    <div class="container">
        @if (request()->routeIs('home'))
            <div class="tl-home-footer">
                <div class="tl-footer-brand">
                    <strong>{{ $settings->general->site_name ?? 'Tradeless' }}</strong>
                    <p>Trading automation, cryptocurrency education, exchange reviews and risk planning tools.</p>
                </div>
                <nav class="tl-footer-column" aria-label="Platform">
                    <h2>Platform</h2>
                    <a href="#features" class="ldp-footer-link">Features</a>
                    <a href="#how" class="ldp-footer-link">How it works</a>
                    <a href="{{ route('copy-trading') }}" class="ldp-footer-link">Copy trading</a>
                    @if ($marketplaceAvailable)
                        <a href="{{ route('public-bots.index') }}" class="ldp-footer-link">Marketplace</a>
                    @endif
                    <a href="{{ route('pricing') }}" class="ldp-footer-link">Pricing</a>
                </nav>
                <nav class="tl-footer-column" aria-label="Resources">
                    <h2>Resources</h2>
                    <a href="{{ route('learn.index') }}" class="ldp-footer-link">Learn</a>
                    <a href="{{ route('crypto-exchanges.index') }}" class="ldp-footer-link">Exchanges</a>
                    <a href="{{ route('tools') }}" class="ldp-footer-link">Tools</a>
                </nav>
                <nav class="tl-footer-column" aria-label="Company">
                    <h2>Company</h2>
                    <a href="{{ route('about') }}" class="ldp-footer-link">About Us</a>
                    <a href="{{ route('affiliates') }}" class="ldp-footer-link">Affiliates</a>
                    <a href="{{ route('affiliates.terms') }}" class="ldp-footer-link">Affiliate terms</a>
                    @if (settings('actions')->contact_page)
                        <a href="{{ route('contact') }}" class="ldp-footer-link">Contact Us</a>
                    @endif
                </nav>
            </div>
            <div class="ldp-footer-divider"></div>
            <div class="tl-footer-bottom ldp-footer-text">
                <div>© <span id="year"></span> {{ $settings->general->site_name ?? 'Tradeless' }}</div>
                <nav aria-label="Legal">
                    <a href="{{ route('terms') }}" class="ldp-footer-link">Terms of Service</a>
                    <a href="{{ route('privacy') }}" class="ldp-footer-link">Privacy Policy</a>
                    <a href="{{ route('refund') }}" class="ldp-footer-link">Refund Policy</a>
                    <a href="{{ route('disclaimer') }}" class="ldp-footer-link">Disclaimer</a>
                </nav>
            </div>
        @else
            <div class="ldp-footer-divider"></div>
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-3 ldp-footer-text">
                <div>© <span id="year"></span> {{ $settings->general->site_name ?? 'Tradeless' }}</div>
                <div class="d-flex flex-wrap gap-3 align-items-center">
                    <a href="{{ route('about') }}" class="ldp-footer-link">About Us</a>
                    <span class="ldp-footer-separator">|</span>
                    <a href="{{ route('affiliates') }}" class="ldp-footer-link">Affiliates</a>
                    @if (settings('actions')->contact_page)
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
        @endif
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

