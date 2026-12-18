@push('modals')
    <x-modal id="affiliatePromotionModal" theme="dark" backdrop="true" :keyboard="true" :headerBg="false" bodyClass="">
        <x-slot:header>
            <span class="affiliate-promo-kicker">TRADELESS AFFILIATE PROGRAM</span>
        </x-slot:header>
        <div class="affiliate-promo-icon" aria-hidden="true"><i class="fas fa-link"></i></div>
        <h2 id="affiliatePromotionModalLabel">Share Tradeless.<br><span>Earn {{ $affiliatePromotion['percentage'] }}% commission.</span></h2>
        <p class="affiliate-promo-intro">Turn your network into new opportunities. Invite others with your personal referral link and earn on eligible subscription payments.</p>
        <div class="affiliate-promo-link">
            <label for="dashboardReferralUrl">Your personal referral link</label>
            <input id="dashboardReferralUrl" class="form-control" type="text" value="{{ $affiliatePromotion['referral_url'] }}" readonly>
        </div>
        <p class="affiliate-promo-details">Your Affiliate Center has referral tracking, commission details, and ready-to-share marketing materials.</p>
        <div class="affiliate-promo-actions">
            <a href="{{ route('user.settings.affiliate') }}" class="btn btn-primary">Open Affiliate Center <i class="fas fa-arrow-right ms-2" aria-hidden="true"></i></a>
            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Maybe later</button>
        </div>
        <p class="affiliate-promo-fineprint">Commission eligibility and program terms apply. Earnings are not guaranteed. <a href="{{ route('affiliates.terms') }}">View program terms</a></p>
    </x-modal>
@endpush
@push('scripts')
    <script>
        (function () {
            function initAffiliatePromotion() {
                const element = document.getElementById('affiliatePromotionModal');
                if (!element || !window.bootstrap?.Modal) return;
                let opened = false;
                function showPromotion() {
                    if (opened || document.querySelector('.modal.show')) return;
                    opened = true;
                    document.removeEventListener('hidden.bs.modal', showPromotion);
                    window.bootstrap.Modal.getOrCreateInstance(element).show();
                }
                document.addEventListener('hidden.bs.modal', showPromotion);
                showPromotion();
            }
            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initAffiliatePromotion, { once: true });
            else initAffiliatePromotion();
        })();
    </script>
@endpush
