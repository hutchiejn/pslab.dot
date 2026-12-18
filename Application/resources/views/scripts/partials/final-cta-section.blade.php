{{-- Final CTA Section --}}
<div class="final-cta-section">
    <div class="container">
        <div class="final-cta-content text-center">
            <h2 class="final-cta-title mb-4">
                {{ lang('Test This Strategy Now Risk Free!') }}
            </h2>

            <div class="final-cta-features mb-4">
                <ul class="final-cta-list">
                    <li class="final-cta-item">
                        <i class="fa-solid fa-times-circle"></i>
                        <span>{{ lang('Cancel Anytime') }}</span>
                    </li>
                    <li class="final-cta-item">
                        <i class="fa-solid fa-shield-alt"></i>
                        <span>{{ lang('100% Money-Back Guarantee') }}</span>
                    </li>
                    <li class="final-cta-item">
                        <i class="fa-solid fa-sync-alt"></i>
                        <span>{{ lang('Lifetime Updates & Releases') }}</span>
                    </li>
                    <li class="final-cta-item">
                        <i class="fa-solid fa-headset"></i>
                        <span>{{ lang('24/7 Support') }}</span>
                    </li>
                </ul>
            </div>

            <div class="final-cta-buttons">
                <a href="{{ route('pricing') }}" class="btn btn-primary ldp-btn-gradient btn-lg px-5 mb-3">
                    <i class="fa-solid fa-rocket me-2"></i>
                    {{ lang('Test 30 Days Risk Free Now!') }}
                </a>
                <div class="final-cta-note">
                    {{ lang('Cancel anytime') }}
                </div>
            </div>
        </div>
    </div>
</div>
