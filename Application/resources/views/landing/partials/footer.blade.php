<footer class="ldp-footer-container">
    <div class="container">
        @if (request()->routeIs('home'))
            <div class="tl-home-footer">
                <strong>{{ $settings->general->site_name ?? 'Tradeless' }}</strong>
                <p>Cryptocurrency education, exchange reviews, trading tools and automation.</p>
                <nav aria-label="Explore footer resources">
                    <a href="{{ route('learn.index') }}" class="ldp-footer-link">Learn</a>
                    <a href="{{ route('crypto-exchanges.index') }}" class="ldp-footer-link">Exchanges</a>
                    <a href="{{ route('tools') }}" class="ldp-footer-link">Tools</a>
                    <a href="{{ route('affiliates.terms') }}" class="ldp-footer-link">Affiliate terms</a>
                </nav>
            </div>
        @endif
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

