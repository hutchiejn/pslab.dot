<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('global.theme-init')
    <meta name="description" content="Learn about {{ $settings->general->site_name ?? 'Tradeless' }} trading automation, exchange connections, TradingView alerts, and private copy trading.">

    <title>Frequently Asked Questions</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://cdnjs.cloudflare.com">
    <link rel="dns-prefetch" href="https://fonts.googleapis.com">
    <link rel="dns-prefetch" href="https://cdnjs.cloudflare.com">

    @if (isset($settings->media->favicon))
        <link rel="icon" href="{{ asset($settings->media->favicon) }}">
    @endif

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    @include('global.styles')
    @vite('resources/css/main.css')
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
                <div class="legal-page-header mb-5">
                    <h1 class="legal-page-title mb-3">Frequently Asked Questions</h1>
                    <p class="legal-page-subtitle">
                        Browse the same FAQ content featured on our homepage, covering trading automation,
                        exchange connections, TradingView alerts, and private copy trading.
                    </p>
                </div>

                <div class="legal-intro-section mb-5">
                    <p class="legal-intro-text">
                        These answers explain how {{ $settings->general->site_name ?? 'Tradeless' }} connects your signals to your exchange,
                        how copying works, and how your exchange credentials stay private.
                    </p>
                </div>

                <section class="legal-section" id="faq-overview">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">1</span>
                        Common Questions
                    </h2>

                    @if (!empty($faqs))
                        <div class="accordion ldp-accordion mt-4" id="faqAccordionPage">
                            @foreach ($faqs as $index => $faq)
                                <div class="accordion-item ldp-accordion-item mb-3">
                                    <h3 class="accordion-header" id="faqPageHeading{{ $index }}">
                                        <button
                                            class="accordion-button ldp-accordion-button {{ $index !== 0 ? 'collapsed' : '' }}"
                                            type="button"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#faqPageCollapse{{ $index }}"
                                            aria-expanded="{{ $index === 0 ? 'true' : 'false' }}"
                                            aria-controls="faqPageCollapse{{ $index }}">
                                            {{ $faq['question'] }}
                                        </button>
                                    </h3>
                                    <div
                                        id="faqPageCollapse{{ $index }}"
                                        class="accordion-collapse collapse {{ $index === 0 ? 'show' : '' }}"
                                        aria-labelledby="faqPageHeading{{ $index }}"
                                        data-bs-parent="#faqAccordionPage">
                                        <div class="accordion-body ldp-accordion-body">
                                            {{ $faq['answer'] }}
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="legal-section-text mb-0">
                            No FAQs are available right now. Please check back shortly.
                        </p>
                    @endif
                </section>

                <div class="text-center mt-5 pt-4">
                    <a href="{{ route('home') }}" class="legal-link">
                        <i class="fa-solid fa-arrow-left me-2"></i>
                        Return to Home
                    </a>
                </div>
            </div>
        </article>
    </main>

    @if (!empty($faqs))
        <script type="application/ld+json">
            {
                "@@context": "https://schema.org",
                "@type": "FAQPage",
                "mainEntity": [
                    @foreach ($faqs as $index => $faq)
                    {
                        "@type": "Question",
                        "name": {{ json_encode($faq['question']) }},
                        "acceptedAnswer": {
                            "@type": "Answer",
                            "text": {{ json_encode($faq['answer']) }}
                        }
                    }{{ $index < count($faqs) - 1 ? ',' : '' }}
                    @endforeach
                ]
            }
        </script>
    @endif

    @include('landing.partials.footer')

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    @include('configurations.config')
    @include('configurations.meta-pixel')
    @include('global.scripts')
    @vite('resources/js/main.js')
    @vite('resources/js/legal.js')
</body>
</html>
