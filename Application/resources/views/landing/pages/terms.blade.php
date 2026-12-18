<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('global.theme-init')
    <meta name="description" content="Read the terms of service for using {{ $settings->general->site_name ?? 'Tradeless' }} platform and services.">
    
    <title>Terms of Service</title>
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://cdnjs.cloudflare.com">
    <link rel="dns-prefetch" href="https://fonts.googleapis.com">
    <link rel="dns-prefetch" href="https://cdnjs.cloudflare.com">
    
    @if(isset($settings->media->favicon))
    <link rel="icon" href="{{ asset($settings->media->favicon) }}">
    @endif
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    
    @include('global.styles')
    @vite('resources/css/main.css')
@include('global.apple-touch-icon')
</head>
<body class="legal-page">
    <a href="#main-content" class="ldp-skip-link">Skip to main content</a>
    
    @include('includes.navbar', ['navbarScrolling' => true])
    
    <div class="ldp-bg-grid" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-1" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-2" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-3" aria-hidden="true"></div>
    
    <main id="main-content" class="container py-5">
        <article class="row justify-content-center">
            <div class="col-lg-9 col-xl-8">
                <!-- Page Header -->
                <div class="legal-page-header mb-5">
                    <h1 class="legal-page-title mb-3">Terms of Service</h1>
                    <p class="legal-page-subtitle">Please read these terms carefully before using our platform</p>
                    <p class="legal-last-updated">
                        <i class="fa-regular fa-calendar me-2"></i>
                        Last Updated: November 30, 2026
                    </p>
                </div>

                <!-- Introduction -->
                <div class="legal-intro-section mb-5">
                    <p class="legal-intro-text">
                        By accessing and using {{ $settings->general->site_name ?? 'Tradeless' }}, you accept and agree to be bound by these Terms of Service. If you do not agree to these terms, please do not use our platform.
                    </p>
                </div>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">1</span>
                        Acceptance of Terms
                    </h2>
                    <p class="legal-section-text">By accessing and using {{ $settings->general->site_name ?? 'Tradeless' }}, you accept and agree to be bound by the terms and provision of this agreement.</p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">2</span>
                        Use License
                    </h2>
                    <p class="legal-section-text">Permission is granted to access and use the strategies and tools provided on this platform for personal trading purposes. This license shall automatically terminate if you violate any of these restrictions.</p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">3</span>
                        Subscription Terms
                    </h2>
                    <p class="legal-section-text">Subscriptions are billed on a recurring basis. You may cancel your subscription at any time. Upon cancellation, you will retain access until the end of your current billing period.</p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">4</span>
                        User Responsibilities
                    </h2>
                    <ul class="legal-list">
                        <li>Maintain the confidentiality of your account credentials</li>
                        <li>Use strategies and tools at your own risk</li>
                        <li>Not share or redistribute purchased strategies</li>
                        <li>Comply with all applicable laws and regulations</li>
                    </ul>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">5</span>
                        Intellectual Property
                    </h2>
                    <p class="legal-section-text">All strategies, tools, content, and materials on this platform are the property of {{ $settings->general->site_name ?? 'Tradeless' }} and are protected by intellectual property laws.</p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">6</span>
                        Limitation of Liability
                    </h2>
                    <p class="legal-section-text">{{ $settings->general->site_name ?? 'Tradeless' }} shall not be liable for any damages arising from the use or inability to use our services, including but not limited to trading losses.</p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">7</span>
                        Modifications
                    </h2>
                    <p class="legal-section-text">We may update these Terms from time to time. Revised Terms and their effective date will be posted on this page. We will notify affected users of material changes before they take effect where required by law. When your agreement to a change is required, the change applies to you only after you accept it. Updates do not waive rights you have under applicable law.</p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">8</span>
                        Contact
                    </h2>
                    <p class="legal-section-text">For questions about these Terms of Service, please <a href="{{ route('contact') }}" class="legal-link">contact us</a>.</p>
                </section>
            </div>
        </article>
    </main>

    @include('landing.partials.footer')
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    @include('configurations.config')
    @include('configurations.meta-pixel')
    @include('global.scripts')
    {{-- Main bundle includes: main/app.js --}}
    @vite('resources/js/main.js')
    {{-- Legal bundle includes: legal-pages.js --}}
    @vite('resources/js/legal.js')
</body>
</html>
