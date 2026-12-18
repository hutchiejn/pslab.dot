<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="psl-modal-stable psl-public-modal-theme">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="Automate TradingView alerts, connect exchanges and privately share trading bots. Explore cryptocurrency guides and free calculators with {{ $settings->general->site_name ?? 'Tradeless' }}.">
    <meta name="keywords" content="cryptocurrency guides, crypto exchange reviews, trading calculators, TradingView automation, copy trading">
    <meta name="author" content="{{ $settings->general->site_name ?? 'Tradeless' }}">
    <meta name="google-site-verification" content="erF7wF3FDNm2Rra4V0OhZODMZ9eeNT49fodpsl3x3mw" />
    
    <!-- Open Graph meta tags -->
    <meta property="og:title" content="{{ $settings->general->site_name ?? 'Tradeless' }} - Automated Trading &amp; Crypto Resources">
    <meta property="og:description" content="Turn TradingView alerts into automated exchange orders, privately share bots, and explore crypto guides and tools.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">
    @if(isset($settings->media->og_image))
    <meta property="og:image" content="{{ asset($settings->media->og_image) }}">
    @endif
    
    <!-- Twitter Card meta tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $settings->general->site_name ?? 'Tradeless' }} - Automated Trading &amp; Crypto Resources">
    <meta name="twitter:description" content="Turn TradingView alerts into automated exchange orders, privately share bots, and explore crypto guides and tools.">
    
    <title>{{ $settings->general->site_name ?? 'Tradeless' }} - Automated Trading &amp; Crypto Resources</title>
    
    <!-- Preconnect to external domains -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://cdnjs.cloudflare.com">
    
    <!-- DNS Prefetch -->
    <link rel="dns-prefetch" href="https://fonts.googleapis.com">
    <link rel="dns-prefetch" href="https://cdnjs.cloudflare.com">
    
    <!-- Favicon -->
    @if(isset($settings->media->favicon))
    <link rel="icon" href="{{ asset($settings->media->favicon) }}">
    @endif

    <script>
        (function() {
            var storageKey = 'pscriptlab.theme';
            var stored = null;
            var theme = null;

            try {
                stored = window.localStorage ? window.localStorage.getItem(storageKey) : null;
            } catch (error) {
                stored = null;
            }

            if (stored === 'dark' || stored === 'light') {
                theme = stored;
            } else {
                var cookieMatch = document.cookie.match(/(?:^|;\s*)Theme=(dark|light)(?:;|$)/);
                theme = cookieMatch
                    ? cookieMatch[1]
                    : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            }

            document.documentElement.dataset.theme = theme;
            document.documentElement.classList.toggle('dark', theme === 'dark');
            document.documentElement.classList.toggle('light', theme === 'light');
        })();
    </script>
    
    <!-- Bootstrap 5 (required for layout) -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome (required for icons) -->
    <link rel="stylesheet" href="{{ asset('assets/vendor/libs/fontawesome/fontawesome.min.css') }}">

    <!-- Toast notifications -->
    <link rel="stylesheet" href="{{ asset('assets/vendor/libs/vironeer/toastr/css/vironeer-toastr.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/extra/css/toasts.css') }}?v={{ filemtime(public_path('assets/extra/css/toasts.css')) }}">
    
    <!-- Global CSS Bundle: Bootstrap, FontAwesome, Toastr, AOS, Colors, Extra, Custom -->
    @vite('resources/css/app.css')
    
    <!-- Main app styles (required for navbar) -->
    @vite('resources/css/main.css')

    <!-- Homepage layout; colors continue to come from the configured site theme -->
    <link rel="stylesheet" href="{{ asset('assets/landing/css/home.css') }}?v={{ filemtime(public_path('assets/landing/css/home.css')) }}">
    
    <!-- Structured Data - WebSite -->
    <script type="application/ld+json">
    {
        "@@context": "https://schema.org",
        "@type": "WebSite",
        "name": "{{ $settings->general->site_name ?? 'Tradeless' }}",
        "url": "{{ url('/') }}"@if($marketplaceAvailable),
        "potentialAction": {
            "@type": "SearchAction",
            "target": "{{ route('public-bots.index') }}?search={{ rawurlencode('{search_term_string}') }}",
            "query-input": "required name=search_term_string"
        }@endif
    }
    </script>
    
    <!-- Structured Data - Organization -->
    <script type="application/ld+json">
    {
        "@@context": "https://schema.org",
        "@type": "Organization",
        "name": "{{ $settings->general->site_name ?? 'Tradeless' }}",
        "url": "{{ url('/') }}"
    }
    </script>
@include('global.apple-touch-icon')
</head>
<body class="psl-landing psl-automation-home">
    <!-- Skip to main content link for accessibility -->
    <a href="#main-content" class="ldp-skip-link">Skip to main content</a>
    
    <!-- Old Navbar -->
    @include('includes.navbar')
    

    <!-- Background grid -->
    <div class="ldp-bg-grid" aria-hidden="true"></div>
    
    <!-- Floating blobs -->
    <div class="ldp-blob ldp-blob-1" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-2" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-3" aria-hidden="true"></div>
    
    <!-- Main content -->
    <main id="main-content">
        @include('landing.partials.automation-home')
    </main>
    
    <!-- Footer -->
    @include('landing.partials.footer')
    
    <!-- Mobile Sticky CTA -->
    @include('landing.partials.mobile-cta')
    

    <!-- Subscription Required Modal -->
    @include('landing.components.subscription-modal')
    

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Global scripts (jQuery, toastr, etc.) -->
    @include('global.scripts')
    
    <!-- Configuration (required for app.js) -->
    @include('configurations.config')

    @include('configurations.widgets')

    
    <!-- Main app scripts (required for navbar) -->
    @vite('resources/js/main.js')
    <script>
        (() => {
            const preview = document.querySelector('.tl-signal-map');
            if (!preview) return;
            const play = () => preview.classList.add('tl-map-playing');
            if (!('IntersectionObserver' in window)) return play();
            const observer = new IntersectionObserver(entries => {
                if (entries.some(entry => entry.isIntersecting)) {
                    play();
                    observer.disconnect();
                }
            }, { threshold: 0.2 });
            observer.observe(preview);
        })();
    </script>
    

    {{-- App bundle already loaded in global/scripts.blade.php --}}
    {{-- Includes: landing.js, analyzer.js, username-check.js, fingerprint-tracker.js, tool-usage-handler.js --}}
</body>
</html>
