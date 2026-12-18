<section class="tl-feature-card af-estimator" aria-labelledby="affiliate-estimator-title" data-affiliate-estimator data-rate="{{ $affiliateProgram['default_commission_percentage'] }}" data-currency="{{ settings('currency')->code }}" data-currency-position="{{ settings('currency')->position }}" hidden>
    <h3 id="affiliate-estimator-title">Commission estimator</h3>
    @if ($estimatorPlans->isNotEmpty())
        <div class="af-estimator-plan-fields">
            <div>
                <label for="referral-estimate-interval">Billing period</label>
                <select id="referral-estimate-interval">
                    @foreach ($estimatorPlans->pluck('interval')->unique() as $interval)
                        <option value="{{ $interval }}">{{ $interval === \App\Models\Plan::INTERVAL_MONTHLY ? 'Monthly' : 'Yearly' }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="referral-estimate-plan">Plan</label>
                <select id="referral-estimate-plan">
                    @foreach ($estimatorPlans as $plan)
                        <option value="{{ $plan['id'] }}" data-interval="{{ $plan['interval'] }}" data-tier="{{ $plan['tier'] }}" data-price="{{ $plan['price'] }}">{{ $plan['name'] }}</option>
                    @endforeach
                    <option value="">Custom payment</option>
                </select>
            </div>
        </div>
    @endif

    <div class="af-estimator-heading af-estimator-payment">
        <label for="referral-estimate-amount">Payment amount ({{ settings('currency')->code }})</label>
        <input id="referral-estimate-amount" type="number" min="0" max="100000" step="0.01" value="100" required aria-describedby="affiliate-estimate-help">
    </div>
    <div class="af-estimator-heading">
        <label for="referral-estimate-count">Qualifying payments</label>
        <output for="referral-estimate-count" data-estimate-count>50</output>
    </div>
    <div class="af-estimator-presets" role="group" aria-label="Quick payment counts">
        @foreach ([5, 10, 25] as $paymentCount)
            <button type="button" data-estimate-preset="{{ $paymentCount }}" aria-label="{{ $paymentCount }} payments" aria-pressed="false" aria-controls="referral-estimate-count">{{ $paymentCount }}</button>
        @endforeach
    </div>
    <input id="referral-estimate-count" type="range" min="5" max="250" step="5" value="50" aria-describedby="affiliate-estimate-help">

    <div class="af-estimator-result">
        <span>Estimated commission</span>
        <output for="referral-estimate-count referral-estimate-amount" aria-live="polite" data-estimate-result></output>
    </div>
    <p id="affiliate-estimate-help">This example uses the public default rate and assumes every payment you enter qualifies. Actual payouts depend on approved commissions.</p>
</section>
