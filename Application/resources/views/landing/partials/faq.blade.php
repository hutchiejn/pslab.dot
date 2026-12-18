{{-- FAQ Section --}}
<section id="faq" class="ldp-section py-5">
    <div class="container">
        {{-- Section Header --}}
        <div class="text-center mb-5">
            <h2 class="ldp-section-title">Frequently Asked Questions</h2>
            <p class="ldp-section-sub">Everything you need to know about {{ $settings->general->site_name ?? 'Tradeless' }}</p>
        </div>
        
        {{-- FAQ Accordion --}}
        @if(!empty($faqs) && count($faqs) > 0)
            <div class="row justify-content-center">
                <div class="col-lg-10">
                    <div class="accordion ldp-accordion" id="faqAccordion">
                        @foreach($faqs as $index => $faq)
                            <div class="accordion-item ldp-accordion-item mb-3">
                                <h3 class="accordion-header" id="faqHeading{{ $index }}">
                                    <button class="accordion-button ldp-accordion-button {{ $index !== 0 ? 'collapsed' : '' }}" 
                                            type="button"
                                            data-bs-toggle="collapse" 
                                            data-bs-target="#faqCollapse{{ $index }}"
                                            aria-expanded="{{ $index === 0 ? 'true' : 'false' }}"
                                            aria-controls="faqCollapse{{ $index }}">
                                        {{ $faq['question'] }}
                                    </button>
                                </h3>
                                <div id="faqCollapse{{ $index }}" 
                                     class="accordion-collapse collapse {{ $index === 0 ? 'show' : '' }}"
                                     aria-labelledby="faqHeading{{ $index }}"
                                     data-bs-parent="#faqAccordion">
                                    <div class="accordion-body ldp-accordion-body">
                                        {{ $faq['answer'] }}
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @else
            <div class="text-center ldp-muted">
                <p>No FAQs available at this time.</p>
            </div>
        @endif
    </div>
    
    {{-- Structured Data (JSON-LD) for SEO --}}
    @if(!empty($faqs) && count($faqs) > 0)
        <script type="application/ld+json">
        {
            "@@context": "https://schema.org",
            "@type": "FAQPage",
            "mainEntity": [
                @foreach($faqs as $index => $faq)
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
</section>

{{-- Final CTA Section --}}
<section class="ldp-section py-5">
    <div class="container">
        {{-- CTA Card --}}
        <div class="ldp-glass p-4 ldp-cta-border">
            <div class="row align-items-center g-3">
                <div class="{{ $marketplaceAvailable ? 'col-lg-9' : 'col-lg-12' }}">
                    <h3 class="h5 fw-semibold mb-2">Build a system you can repeat.</h3>
                    <p class="ldp-section-sub mb-0">
                        Stop guessing. Use rule-based Pine Scripts for TradingView—designed for cleaner signals, consistent execution, and alert-ready workflows.
                    </p>
                </div>
                @if($marketplaceAvailable)
                    <div class="col-lg-3 text-lg-end">
                        <a href="{{ route('public-bots.index') }}" class="btn ldp-btn-gradient ldp-btn-gradient btn-lg px-4">Browse Marketplace</a>
                    </div>
                @endif
            </div>
        </div>
        
        {{-- Disclaimer --}}
        <p class="ldp-tiny mt-3 mb-0 text-center ldp-disclaimer">
            Disclaimer: Educational only, not financial advice. Trading involves risk. Past performance is not indicative of future results.
        </p>
    </div>
</section>
