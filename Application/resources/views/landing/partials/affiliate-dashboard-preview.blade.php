<div class="affiliate-demo affiliate-ui" aria-label="Illustrative Affiliate Center preview">
    <div class="affiliate-demo__header"><strong><span class="affiliate-demo__brand-icon" aria-hidden="true"><i class="fa-solid fa-link"></i></span>Affiliate Center</strong><span class="affiliate-demo__label">Demo data</span></div>
    <span class="affiliate-kicker">{{ auth()->check() ? 'Your referral link' : 'Example referral link' }}</span>
    <div class="affiliate-demo__link"><code id="{{ $previewId }}">{{ $referralUrl }}</code><button type="button" data-copy-target="{{ $previewId }}" aria-label="{{ auth()->check() ? 'Copy your referral link' : 'Copy example referral link' }}">Copy Link</button></div>
    <div class="affiliate-demo__stats">
        <div><span>Referred Users</span><strong>24</strong></div>
        <div><span>Pending Commission</span><strong>{{ priceCode(48) }}</strong></div>
        <div><span>Paid Commission</span><strong>{{ priceCode(96) }}</strong></div>
        <div><span>Total Earned</span><strong>{{ priceCode(176) }}</strong></div>
        <div><span>Available for Payout</span><strong>{{ priceCode(32) }}</strong></div>
    </div>
    <div class="affiliate-demo__activity"><p><span>Referral activity · illustrative</span><span>Last 6 months</span></p><div class="affiliate-demo__chart" role="img" aria-label="Example referral activity chart, not actual account performance">@foreach([25,42,35,65,53,86] as $bar)<span style="--bar:{{ $bar }}%"></span>@endforeach</div></div>
    <p class="affiliate-demo__note">Statistics are illustrative, not actual earnings or expected results. {{ auth()->check() ? 'Your referral link is real and ready to share.' : 'Example link does not attribute referrals.' }}</p>
</div>
