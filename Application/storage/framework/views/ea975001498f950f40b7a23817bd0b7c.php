
<?php $__env->startSection('html_class', 'psl-automation-home psl-affiliates-page psl-affiliate-landing'); ?>
<?php $__env->startSection('title', 'Affiliate Program'); ?>
<?php $__env->startSection('default_theme', 'light'); ?>
<?php $__env->startSection('description', 'Join the Tradeless Affiliate Program for free and earn commission on eligible software subscription payments. See how referrals, renewals, and payouts work.'); ?>
<?php $__env->startSection('canonical', route('affiliates')); ?>
<?php $__env->startPush('styles'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/landing/css/home.css')); ?>?v=<?php echo e(filemtime(public_path('assets/landing/css/home.css'))); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('assets/extra/css/affiliate-center.css')); ?>?v=<?php echo e(filemtime(public_path('assets/extra/css/affiliate-center.css'))); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('assets/landing/css/affiliate-program.css')); ?>?v=<?php echo e(filemtime(public_path('assets/landing/css/affiliate-program.css'))); ?>">
<?php $__env->stopPush(); ?>
<?php $__env->startPush('scripts'); ?>
    <script defer src="<?php echo e(asset('assets/landing/js/affiliate-program.js')); ?>?v=<?php echo e(filemtime(public_path('assets/landing/js/affiliate-program.js'))); ?>"></script>
<?php $__env->stopPush(); ?>
<?php $__env->startSection('content'); ?>
    <?php
        $siteName = data_get($settings ?? null, 'general.site_name', 'Tradeless');
        $rate = rtrim(rtrim(number_format($affiliateProgram['default_commission_percentage'], 2, '.', ''), '0'), '.');
        $recurring = $affiliateProgram['commission_duration_model'] === \App\Services\AffiliateSettingsService::COMMISSION_MODEL_RECURRING;
        $earningWindow = match ($affiliateProgram['commission_duration_model']) {
            \App\Services\AffiliateSettingsService::COMMISSION_MODEL_FIRST_WEEK => 'Qualifying payments within one week of the referred customer’s first paid transaction.',
            \App\Services\AffiliateSettingsService::COMMISSION_MODEL_FIRST_MONTH => 'The referred customer’s first qualifying paid transaction only.',
            \App\Services\AffiliateSettingsService::COMMISSION_MODEL_FIRST_THREE_MONTHS => 'Qualifying payments within three months of the referred customer’s first paid transaction.',
            \App\Services\AffiliateSettingsService::COMMISSION_MODEL_FIRST_YEAR => 'Qualifying payments within one year of the referred customer’s first paid transaction.',
            default => 'Earn on the first qualifying payment and on eligible renewals for as long as your referred customer keeps paying.',
        };
        $registrationEnabled = (bool) data_get($settings ?? null, 'actions.registration_status', false);
        $joinUrl = auth()->check() ? route('user.settings.affiliate') : ($registrationEnabled ? route('register') : route('login'));
        $joinLabel = auth()->check() ? 'Go to Affiliate Center' : ($registrationEnabled ? 'Become an Affiliate' : 'Sign In to Get Started');
        $methodNames = collect($payoutMethodLabels)->only($affiliateProgram['allowed_payout_methods'])->values();
    ?>
    <main id="main-content" class="tl-home" data-affiliate-landing>
        <header class="tl-hero af-hero">
            <div class="container tl-hero-grid">
                <div class="tl-hero-copy">
                    <span class="tl-eyebrow">Tradeless Affiliate Program</span>
                    <h1>Refer once. <span><?php echo e($recurring ? 'Earn on every eligible renewal.' : 'Earn on eligible payments.'); ?></span></h1>
                    <p>Earn <strong><?php echo e($rate); ?>% <?php echo e($recurring ? 'recurring commission' : 'commission'); ?></strong> when customers you refer make eligible Tradeless subscription payments. <?php echo e($recurring ? 'There is no fixed earning period.' : $earningWindow); ?></p>
                    <div class="tl-actions">
                        <a class="tl-button ldp-btn-gradient" href="<?php echo e($joinUrl); ?>" data-affiliate-join><?php echo e($joinLabel); ?></a>
                        <a class="tl-button ldp-btn-outline" href="#how-it-works">How It Works</a>
                    </div>
                    <div class="tl-proof"><span>Free to join</span><span>No paid subscription required</span></div>
                </div>

                <figure class="tl-copy-panel af-referral-timeline">
                    <figcaption><?php echo e($recurring ? 'How an eligible referral earns' : 'How a referral qualifies'); ?></figcaption>
                    <ol role="list">
                        <?php if($recurring): ?>
                            <li><strong>First qualifying payment</strong><span>Your referral starts a paid subscription.</span></li>
                            <li><strong>Eligible renewal</strong><span>The next qualifying payment earns another commission.</span></li>
                            <li><strong>Future eligible renewals</strong><span>Commissions can continue while qualifying payments continue.</span></li>
                        <?php else: ?>
                            <li><strong>Share your link</strong><span>Send your personal referral link to your audience.</span></li>
                            <li><strong>Customer signs up</strong><span>The customer registers while the referral cookie is valid.</span></li>
                            <li><strong>Qualifying payment</strong><span>Earn commission on a payment that meets the program terms.</span></li>
                        <?php endif; ?>
                    </ol>
                </figure>
            </div>
        </header>
        <section id="how-it-works" class="tl-section tl-section-soft" aria-labelledby="how-title">
            <div class="container">
                <div class="tl-section-head"><span class="tl-badge">How it works</span><h2 id="how-title"><?php echo e($recurring ? 'One referral. Ongoing opportunities.' : 'Start sharing in three steps.'); ?></h2><p>Use your Tradeless account to get a referral link, share it, and earn on qualifying subscription payments.</p></div>
                <div class="tl-steps af-three-steps">
                    <?php $__currentLoopData = [
                        ['Create your account', 'Register for free or sign in to open the Affiliate Center.'],
                        ['Share your link', 'Introduce Tradeless to your audience through approved channels using your personal referral link.'],
                        [$recurring ? 'Earn on renewals' : 'Earn on eligible payments', $recurring ? 'Earn on the first qualifying payment and on eligible renewals without referring the customer again.' : 'Earn commission when a referred customer makes a qualifying subscription payment within the program’s earning period.'],
                    ]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as [$stepTitle, $stepDescription]): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <article class="tl-step-card">
                            <span class="tl-step-number"><?php echo e($loop->iteration); ?></span>
                            <h3><?php echo e($stepTitle); ?></h3>
                            <p><?php echo e($stepDescription); ?></p>
                        </article>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            </div>
        </section>
        <section id="commission" class="tl-section" aria-labelledby="commission-title">
            <div class="container">
                <div class="tl-section-head"><span class="tl-badge">Commission structure</span><h2 id="commission-title"><?php echo e($recurring ? 'Built for long-term partnerships.' : 'Earn when your referrals subscribe.'); ?></h2><p>See which payments qualify, how referral attribution works, and when you can request a payout.</p></div>
                <div class="af-program-grid">
                    <article class="tl-feature-card af-commission">
                        <h3><?php echo e($recurring ? 'Recurring commission' : 'Commission on qualifying payments'); ?></h3>
                        <div class="af-rate" data-affiliate-rate><?php echo e($rate); ?><span>%</span></div>
                        <p data-affiliate-duration><?php echo e($earningWindow); ?></p>
                        <p class="af-rate-note">Public default rate. Your individually assigned affiliate rate may differ.</p>
                        <dl class="af-facts">
                            <div>
                                <dt><span data-referral-window><?php echo e($affiliateProgram['referral_cookie_duration_days']); ?></span>-day referral cookie</dt>
                                <dd>Customers must register while their referral cookie is valid. The cookie determines which referral gets credit for the signup. The commission earning period is set separately.</dd>
                            </div>
                            <div>
                                <dt><span data-payout-minimum><?php echo e(priceCode($affiliateProgram['minimum_payout_request_amount'])); ?></span> minimum payout</dt>
                                <dd>Once your approved, unpaid commissions reach the minimum, submit a payout request with valid payout details. Requests are reviewed manually.</dd>
                            </div>
                        </dl>
                    </article>
                    <?php echo $__env->make('landing.partials.affiliate-estimator', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                </div>
                <p class="af-terms-note">Commissions depend on eligible paid subscriptions and the <a href="<?php echo e(route('affiliates.terms')); ?>">affiliate terms</a>. Refunds, reversals, and chargebacks are ineligible.</p>
            </div>
        </section>
        <section id="benefits" class="tl-section" aria-labelledby="benefits-title">
            <div class="container">
                <div class="tl-section-head"><span class="tl-badge">Affiliate benefits</span><h2 id="benefits-title">Tools to manage your referrals.</h2><p>For creators, educators, Pine Script developers, and community owners who share trading automation tools. Tradeless connects TradingView alerts to supported exchanges and brings bot setup and monitoring into one place.</p></div>
                <div class="tl-features af-benefit-grid">
                    <?php $__currentLoopData = [
                        ['fa-solid fa-link', 'Personal referral link', 'Copy your unique link from the Affiliate Center.'],
                        ['fa-regular fa-chart-bar', 'Referral tracking', 'See registrations and qualifying subscription payments from your referrals.'],
                        ['fa-regular fa-images', 'Marketing resources', 'Find approved graphics, banners, and guides as they are published.'],
                        ['fa-regular fa-credit-card', 'Commission and payout tracking', 'Review pending and paid commissions, your available balance, and payout requests.'],
                    ]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as [$benefitIcon, $benefitTitle, $benefitDescription]): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <article class="tl-feature-card">
                            <span class="tl-card-icon"><i class="<?php echo e($benefitIcon); ?>" aria-hidden="true"></i></span>
                            <h3><?php echo e($benefitTitle); ?></h3>
                            <p><?php echo e($benefitDescription); ?></p>
                        </article>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            </div>
        </section>
        <section class="tl-section tl-section-soft" aria-labelledby="dashboard-title">
            <div class="container">
                <div class="tl-section-head"><span class="tl-badge">Your affiliate workspace</span><h2 id="dashboard-title">A look inside the Affiliate Center.</h2><p>Find your referral link, commission history, and payout requests in one place.</p></div>
                <div class="tl-copy-panel af-dashboard">
                    <?php echo $__env->make('landing.partials.affiliate-dashboard-preview', ['previewId' => 'dashboard-example-link'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                </div>
                <div class="af-dashboard-notes"><p><strong>Share your link</strong>Copy your referral link and include an affiliate disclosure when you share it.</p><p><strong>Follow your commissions</strong>Review qualifying payments and see which commissions are pending or paid.</p><p><strong>Manage payouts</strong>Save your payout details, submit a request, and track its status.</p></div>
            </div>
        </section>
        <section class="tl-section" aria-labelledby="resources-title">
            <div class="container tl-copy-grid">
                <div class="tl-copy-content">
                    <span class="tl-badge">Marketing resources</span>
                    <h2 id="resources-title">Share with confidence.</h2>
                    <p>Use approved posts, banners, and guides to introduce Tradeless to your audience. Sign in to find approved files as they are published.</p>
                    <div class="tl-actions"><a class="tl-button ldp-btn-outline" href="<?php echo e(auth()->check() ? route('user.settings.affiliate.materials') : $joinUrl); ?>"><?php echo e(auth()->check() ? 'Browse Marketing Materials' : ($registrationEnabled ? 'Register to Access Materials' : 'Sign In to Access Materials')); ?></a></div>
                </div>
                <div class="tl-copy-panel af-resource-panel">
                    <h3>Example formats</h3>
                    <ul role="list">
                        <?php $__currentLoopData = [
                            ['Social media posts', 'Square · 1080 × 1080', 'fa-regular fa-image'],
                            ['Story templates', 'Portrait · 1080 × 1920', 'fa-solid fa-mobile-screen'],
                            ['Website banners', 'Landscape · 1200 × 628', 'fa-regular fa-window-maximize'],
                            ['Promotional graphics', 'Square and landscape', 'fa-regular fa-images'],
                            ['Product introductions', 'PDF guides', 'fa-regular fa-file-lines'],
                        ]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as [$resourceTitle, $resourceFormat, $resourceIcon]): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <li><i class="<?php echo e($resourceIcon); ?>" aria-hidden="true"></i><strong><?php echo e($resourceTitle); ?></strong><span><?php echo e($resourceFormat); ?></span></li>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </ul>
                </div>
            </div>
        </section>
        <section class="tl-section tl-section-soft" aria-labelledby="transparency-title">
            <div class="container tl-copy-grid af-transparency">
                <div class="tl-copy-content">
                    <span class="tl-badge">Program conditions</span>
                    <h2 id="transparency-title">Transparent terms. Responsible promotion.</h2>
                    <p>Understand what qualifies before you share.</p>
                    <div class="tl-actions"><a class="tl-button ldp-btn-outline" href="<?php echo e(route('affiliates.terms')); ?>">Read the Affiliate Terms</a></div>
                </div>
                <div class="af-policy-grid">
                    <article><h3>Qualifying conversions</h3><p>Valid new referrals and paid, eligible subscriptions. Trials, unpaid invoices and zero-total purchases do not earn commission.</p></article>
                    <article><h3>Payment review &amp; adjustments</h3><p>Commissions are reviewed. Refunds, reversals and chargebacks are ineligible and may require manual adjustments.</p></article>
                    <article><h3>Valid attribution</h3><p>A later affiliate link can replace an unclaimed referral cookie. Existing accounts and self-referrals are ineligible.</p></article>
                    <article><h3>Promote responsibly</h3><p>Disclose your affiliate relationship. No spam, impersonation, self-referrals, misleading claims or promises of trading returns.</p></article>
                </div>
            </div>
        </section>
        <section id="affiliate-faq" class="tl-section" aria-labelledby="faq-title">
            <div class="container">
                <div class="tl-section-head"><span class="tl-badge">FAQ</span><h2 id="faq-title">Frequently asked questions.</h2><p>Find out how renewals, referral credit, and payout requests work.</p></div>
                <?php
                    $questions = [
                        ['What is the Tradeless Affiliate Program?', 'It lets registered users share a unique referral link and earn commission on eligible subscription payments made by attributed new customers.'],
                        ['Do I need a paid subscription to join?', 'Joining and accessing your referral link are free. Find your link in the Affiliate Center after signing in.'],
                        ['How do referral links work?', 'A valid visit stores a referral cookie for '.$affiliateProgram['referral_cookie_duration_days'].' days. The customer must register before it expires. A later referral can replace an unclaimed cookie. Existing accounts keep their original attribution.'],
                        ['How are commissions calculated?', 'The current public default rate is '.$rate.'% of the recorded qualifying payment after checkout discounts. '.$earningWindow.' Your assigned rate may differ.'],
                        ['Do I need to refer the customer again when they renew?', 'Once the referral is credited, future payments are assessed under the program’s eligibility rules. '.$earningWindow],
                        ['Can an annual subscription earn commission?', 'Yes. Commission is calculated on an eligible annual payment when the customer pays it.'],
                        ['Can I share my link on social media?', 'Yes. Use approved channels, disclose your affiliate relationship, and follow the platform rules. Do not spam or promise trading profits.'],
                        ['What happens if a referred customer cancels?', 'A cancelled subscription generates no further commission unless another qualifying payment occurs. Refunded, reversed or charged-back payments are ineligible and subject to review.'],
                        ['When can I request a payout?', 'When your approved, unpaid balance reaches '.priceCode($affiliateProgram['minimum_payout_request_amount']).' and you have valid payout details. Payouts are issued by request and reviewed manually. You can have one pending or processing request at a time.'],
                        ['Which payout methods are available?', $methodNames->isNotEmpty() ? 'Currently enabled methods include '.$methodNames->join(', ', ' and ').'.' : 'There are currently no enabled payout methods.'],
                        ['Do commissions depend on trading results?', 'Commissions are based on eligible software subscription payments. Actual earnings depend on valid referral attribution, qualifying payments, and the affiliate terms.'],
                    ];
                ?>
                <div class="accordion tl-faq" id="affiliateFaq">
                    <?php $__currentLoopData = $questions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $question): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <div class="accordion-item tl-faq-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#affiliate-answer-<?php echo e($loop->index); ?>" aria-expanded="false" aria-controls="affiliate-answer-<?php echo e($loop->index); ?>"><?php echo e($question[0]); ?></button></h3><div id="affiliate-answer-<?php echo e($loop->index); ?>" class="accordion-collapse collapse" data-bs-parent="#affiliateFaq"><div class="accordion-body"><?php echo e($question[1]); ?></div></div></div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
                <aside class="tl-feature-card af-disclosure" aria-labelledby="affiliate-disclosure-title">
                    <div>
                        <h3 id="affiliate-disclosure-title">Disclose your affiliate relationship</h3>
                        <blockquote id="affiliate-disclosure-text">This content contains my <?php echo e($siteName); ?> affiliate link. I may earn a commission from qualifying subscription payments. <?php echo e($siteName); ?> provides trading automation software. Trading involves risk, and results are not guaranteed.</blockquote>
                    </div>
                    <button type="button" class="tl-button ldp-btn-outline" data-copy-target="affiliate-disclosure-text" aria-label="Copy disclosure text">Copy disclosure</button>
                </aside>
            </div>
        </section>
        <section class="tl-cta" aria-labelledby="join-title">
            <div class="container">
                <div class="tl-cta-box af-final-cta">
                    <div>
                        <h2 id="join-title"><?php echo e($recurring ? 'Share once. Earn recurring commissions.' : 'Share Tradeless. Earn on eligible payments.'); ?></h2>
                        <p><?php echo e($earningWindow); ?> It’s free to join.</p>
                    </div>
                    <div class="tl-actions">
                        <a class="tl-button ldp-btn-gradient" href="<?php echo e($joinUrl); ?>"><?php echo e($joinLabel); ?></a>
                        <a class="tl-button ldp-btn-outline" href="<?php echo e(route('home')); ?>">Explore Tradeless</a>
                    </div>
                </div>
                <p class="tl-disclaimer">Commissions depend on valid attribution, qualifying payments, and program eligibility. Trading involves financial risk, and past performance does not guarantee future results.</p>
            </div>
        </section>
    </main>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.single', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\pages\affiliates.blade.php ENDPATH**/ ?>