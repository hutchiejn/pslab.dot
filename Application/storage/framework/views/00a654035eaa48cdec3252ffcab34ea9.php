        <section class="tl-section" aria-labelledby="terms-title">
            <div class="tl-section-head">
                <h2 id="terms-title">Commission and payout conditions</h2>
                <p>Understand what qualifies, how payouts work, and the standards for sharing your link.</p>
            </div>
            <div class="accordion tl-faq" id="affiliateConditions">
                <div class="accordion-item tl-faq-item">
                    <h3 class="accordion-header" id="qualifying-heading"><button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#qualifying-payments" aria-expanded="true" aria-controls="qualifying-payments">Qualifying payments</button></h3>
                    <div id="qualifying-payments" class="accordion-collapse collapse show" aria-labelledby="qualifying-heading" data-bs-parent="#affiliateConditions"><div class="accordion-body">A new account must be attributed to your valid referral link and make a qualifying paid subscription payment. Commission uses the recorded payment amount after checkout discounts. Free trials, unpaid invoices, and zero-total payments do not earn commission.</div></div>
                </div>
                <div class="accordion-item tl-faq-item">
                    <h3 class="accordion-header" id="refunds-heading"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#refunds-cancellations" aria-expanded="false" aria-controls="refunds-cancellations">Refunds and cancellations</button></h3>
                    <div id="refunds-cancellations" class="accordion-collapse collapse" aria-labelledby="refunds-heading" data-bs-parent="#affiliateConditions"><div class="accordion-body">Refunded, reversed, or charged-back payments are ineligible for commission and subject to manual review. Unpaid commissions may be rejected or cancelled. A cancelled subscription generates no further commission unless another qualifying payment is made.</div></div>
                </div>
                <div class="accordion-item tl-faq-item">
                    <h3 class="accordion-header" id="payout-heading"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#requesting-payout" aria-expanded="false" aria-controls="requesting-payout">Requesting a payout</button></h3>
                    <div id="requesting-payout" class="accordion-collapse collapse" aria-labelledby="payout-heading" data-bs-parent="#affiliateConditions"><div class="accordion-body"><p>Your approved, unpaid balance must reach <?php echo e(priceCode($affiliateProgram['minimum_payout_request_amount'])); ?>. Save valid details for an enabled payout method, then request a payout. One pending or processing request is allowed at a time.</p><p class="mb-0">Enabled methods: <?php echo e($methodNames->isNotEmpty() ? $methodNames->join(', ') : 'No payout methods are currently enabled. Contact support before requesting payment.'); ?></p></div></div>
                </div>
                <div class="accordion-item tl-faq-item">
                    <h3 class="accordion-header" id="timing-heading"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#payout-timing" aria-expanded="false" aria-controls="payout-timing">Payout timing</button></h3>
                    <div id="payout-timing" class="accordion-collapse collapse" aria-labelledby="timing-heading" data-bs-parent="#affiliateConditions"><div class="accordion-body">Payouts are request-based and manually reviewed. There is no fixed monthly schedule or automatic payment date. Follow your request’s pending, processing, paid, or rejected status in Affiliate Center.</div></div>
                </div>
                <div class="accordion-item tl-faq-item">
                    <h3 class="accordion-header" id="promotion-heading"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#responsible-promotion" aria-expanded="false" aria-controls="responsible-promotion">Promoting responsibly</button></h3>
                    <div id="responsible-promotion" class="accordion-collapse collapse" aria-labelledby="promotion-heading" data-bs-parent="#affiliateConditions"><div class="accordion-body">Clearly disclose your affiliate relationship. Do not send spam, impersonate <?php echo e($siteName); ?>, use misleading financial claims, or promise trading profits. Self-referrals and fraudulent registrations are not eligible.</div></div>
                </div>
                <div class="accordion-item tl-faq-item">
                    <h3 class="accordion-header" id="eligibility-heading"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#account-eligibility" aria-expanded="false" aria-controls="account-eligibility">Account eligibility</button></h3>
                    <div id="account-eligibility" class="accordion-collapse collapse" aria-labelledby="eligibility-heading" data-bs-parent="#affiliateConditions"><div class="accordion-body">Use your own registered account and accurate payout details. Existing accounts and self-referrals do not qualify as new referrals. Participation is subject to the <a href="<?php echo e(route('terms')); ?>">site terms</a>, <a href="<?php echo e(route('privacy')); ?>">privacy policy</a>, and the conditions above.</div></div>
                </div>
            </div>
        </section>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\partials\affiliate-conditions.blade.php ENDPATH**/ ?>