<div class="tl-home">
    <header id="top" class="tl-hero">
        <div class="container">
            <div class="tl-hero-grid">
                <div class="tl-hero-copy">
                    <div class="tl-eyebrow">
                        <span class="tl-status-dot" aria-hidden="true"></span>
                        Automation-first trading platform
                    </div>
                    <h1>Turn TradingView alerts into <span class="ldp-gradient-text">automated exchange orders.</span></h1>
                    <p>
                        Connect your exchange, create a bot, automate webhook signals, and privately share your automation so other users can copy it using their own exchange accounts.
                    </p>
                    <div class="tl-actions">
                        <a class="tl-button ldp-btn-gradient" href="<?php echo e(route('pricing')); ?>">Start Automating</a>
                        <?php if($marketplaceAvailable): ?>
                            <a class="tl-button ldp-btn-outline" href="<?php echo e(route('public-bots.index')); ?>">Browse Marketplace</a>
                        <?php endif; ?>
                        <a class="tl-button ldp-btn-outline" href="#how">See How It Works</a>
                    </div>
                    <div class="tl-proof" aria-label="Platform highlights">
                        <span>Spot &amp; futures</span>
                        <span>Private copy trading</span>
                        <span>Your exchange credentials stay private</span>
                    </div>
                </div>

                <div class="tl-product-card">
                    <div class="tl-window">
                        <div class="tl-window-top">
                            <div>
                                <span class="tl-overline">Automation preview</span>
                                <strong>BTC Trend Automation</strong>
                            </div>
                            <span class="tl-running"><span aria-hidden="true"></span>Running</span>
                        </div>
                        <div class="tl-flow">
                            <div class="tl-flow-row">
                                <div class="tl-flow-box">
                                    <span class="tl-flow-icon"><i class="fas fa-chart-line" aria-hidden="true"></i></span>
                                    <strong>TradingView</strong>
                                    <small>Strategy alert<br>LONG BTCUSDT</small>
                                </div>
                                <span class="tl-arrow" aria-hidden="true">→</span>
                                <div class="tl-flow-box">
                                    <span class="tl-flow-icon"><i class="fas fa-bolt" aria-hidden="true"></i></span>
                                    <strong><?php echo e($settings->general->site_name ?? 'Tradeless'); ?></strong>
                                    <small>Validate signal<br>Apply bot rules</small>
                                </div>
                                <span class="tl-arrow" aria-hidden="true">→</span>
                                <div class="tl-flow-box">
                                    <span class="tl-flow-icon"><i class="fas fa-exchange-alt" aria-hidden="true"></i></span>
                                    <strong>Exchange</strong>
                                    <small>Place order<br>Track position</small>
                                </div>
                            </div>
                            <div class="tl-signal-grid">
                                <div class="tl-metric"><small>Exchange</small><strong>Bybit Futures</strong></div>
                                <div class="tl-metric"><small>Position</small><strong>LONG</strong></div>
                                <div class="tl-metric"><small>Automation</small><strong>Webhook</strong></div>
                                <div class="tl-metric"><small>Copying</small><strong>3 accounts</strong></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <section id="features" class="tl-section">
        <div class="container">
            <div class="tl-section-head">
                <span class="tl-badge">Built for automation</span>
                <h2>Everything you need to run your trading workflow automatically.</h2>
                <p><?php echo e($settings->general->site_name ?? 'Tradeless'); ?> connects the strategy logic you already use with your exchange accounts and manages execution, monitoring, and private copying in one place.</p>
            </div>

            <div class="tl-features">
                <article class="tl-feature-card">
                    <span class="tl-card-icon"><i class="fas fa-bolt" aria-hidden="true"></i></span>
                    <h3>TradingView webhooks</h3>
                    <p>Convert TradingView alerts into automated bot actions with secure webhook tokens and validation.</p>
                </article>
                <article class="tl-feature-card">
                    <span class="tl-card-icon"><i class="fas fa-chart-area" aria-hidden="true"></i></span>
                    <h3>Spot &amp; futures</h3>
                    <p>Automate supported spot and futures workflows across your connected exchange accounts.</p>
                </article>
                <article class="tl-feature-card">
                    <span class="tl-card-icon"><i class="fas fa-exchange-alt" aria-hidden="true"></i></span>
                    <h3>Multiple exchanges</h3>
                    <p>Connect Binance, Bybit, Bitget, KuCoin, and OKX accounts under one <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> account.</p>
                </article>
                <article class="tl-feature-card">
                    <span class="tl-card-icon"><i class="fas fa-copy" aria-hidden="true"></i></span>
                    <h3>Private copy trading</h3>
                    <p>Share an automation privately. Copiers execute through their own exchange credentials and capital.</p>
                </article>
                <article class="tl-feature-card">
                    <span class="tl-card-icon"><i class="fas fa-sliders-h" aria-hidden="true"></i></span>
                    <h3>Execution controls</h3>
                    <p>Configure leverage, investment amount, scale-ins, stop loss, take profit, schedules, and bot state.</p>
                </article>
                <article class="tl-feature-card">
                    <span class="tl-card-icon"><i class="fas fa-chart-bar" aria-hidden="true"></i></span>
                    <h3>Monitoring &amp; activity</h3>
                    <p>Track positions, P&amp;L, webhook events, execution history, copy activity, and operational status.</p>
                </article>
            </div>
        </div>
    </section>

    <section id="how" class="tl-section tl-section-soft">
        <div class="container">
            <div class="tl-section-head">
                <span class="tl-badge">Setup in minutes</span>
                <h2>From alert to automated execution in four steps.</h2>
                <p>No need to rebuild your strategy. Connect the tools you already use and let <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> handle the execution layer.</p>
            </div>

            <div class="tl-steps">
                <article class="tl-step-card">
                    <span class="tl-step-number">1</span>
                    <h3>Connect an exchange</h3>
                    <p>Add your exchange API account and verify that it is ready for trading.</p>
                </article>
                <article class="tl-step-card">
                    <span class="tl-step-number">2</span>
                    <h3>Create your bot</h3>
                    <p>Select a symbol, market type, order sizing, leverage, and execution rules.</p>
                </article>
                <article class="tl-step-card">
                    <span class="tl-step-number">3</span>
                    <h3>Add your webhook</h3>
                    <p>Connect your TradingView alert to the secure webhook generated for the bot.</p>
                </article>
                <article class="tl-step-card">
                    <span class="tl-step-number">4</span>
                    <h3>Run or share it</h3>
                    <p>Automate your own account or privately invite others to copy the same trading logic.</p>
                </article>
            </div>
        </div>
    </section>

    <section id="copy" class="tl-section">
        <div class="container tl-copy-grid">
            <div class="tl-copy-panel">
                <span class="tl-overline">Private copy automation</span>
                <h2>BTC Trend Automation</h2>
                <p>Each copier runs on their own account.</p>

                <div class="tl-copy-row">
                    <div><small>Owner</small><strong>Bybit Futures</strong></div>
                    <div><small>Status</small><strong class="tl-positive">Running</strong></div>
                </div>
                <div class="tl-copy-row">
                    <div><small>Copier A</small><strong>Binance Futures</strong></div>
                    <div><small>Allocation</small><strong>$250</strong></div>
                </div>
                <div class="tl-copy-row">
                    <div><small>Copier B</small><strong>OKX Futures</strong></div>
                    <div><small>Allocation</small><strong>$500</strong></div>
                </div>
                <div class="tl-copy-row">
                    <div><small>Copier C</small><strong>Bitget Futures</strong></div>
                    <div><small>Allocation</small><strong>$1,000</strong></div>
                </div>
            </div>

            <div class="tl-copy-content">
                <span class="tl-badge">Private sharing</span>
                <h2>Share the automation, not your exchange account.</h2>
                <p>Invite another <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> user to copy your bot. They connect their own exchange account and choose their own investment settings while following the same automation actions.</p>
                <ul class="tl-check-list">
                    <li><span>✓</span>Each copier uses their own exchange API credentials.</li>
                    <li><span>✓</span>Each copier keeps separate capital, leverage, positions, and P&amp;L.</li>
                    <li><span>✓</span>Private invitations can be limited and expired.</li>
                    <li><span>✓</span>The bot owner can manage sharing without seeing copier API secrets.</li>
                </ul>
            </div>
        </div>
    </section>

    <section class="tl-section tl-section-soft">
        <div class="container">
            <div class="tl-section-head tl-section-head-compact">
                <span class="tl-badge">Supported connections</span>
                <h2>Use the exchanges you already trade on.</h2>
                <p><?php echo e($settings->general->site_name ?? 'Tradeless'); ?> supports multiple exchange connections while execution stays inside each user's own account.</p>
                <div class="tl-exchanges" aria-label="Supported exchanges">
                    <span>Binance</span>
                    <span>Bybit</span>
                    <span>Bitget</span>
                    <span>KuCoin</span>
                    <span>OKX</span>
                </div>
            </div>
        </div>
    </section>

    <?php
        $dailyPlans = $plans->where('interval', \App\Models\Plan::INTERVAL_DAILY)->values();
        $monthlyPlans = $plans->where('interval', \App\Models\Plan::INTERVAL_MONTHLY)->values();
        $yearlyPlans = $plans->where('interval', \App\Models\Plan::INTERVAL_YEARLY)->values();
        $planGroups = collect([
            ['key' => 'monthly', 'label' => 'Monthly', 'plans' => $monthlyPlans->concat($dailyPlans)->values()],
            ['key' => 'yearly', 'label' => 'Yearly', 'plans' => $yearlyPlans],
        ])->filter(fn ($group) => $group['plans']->isNotEmpty())->values();
    ?>

    <section id="pricing" class="tl-section tl-pricing">
        <div class="container">
            <div class="tl-section-head">
                <span class="tl-badge">Simple plans</span>
                <h2>Choose the automation capacity that fits your workflow.</h2>
                <p>Plan values and limits below come directly from the current <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> configuration.</p>
            </div>

            <?php if($planGroups->isNotEmpty()): ?>
                <div class="pricing-redesign pricing-static-cards">
                    <?php if($planGroups->count() > 1): ?>
                        <div class="tl-plan-switch-wrap">
                            <div class="plan-switcher pricing-switcher" aria-label="Billing period">
                                <?php $__currentLoopData = $planGroups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $group): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <button type="button" class="plan-switcher-item <?php echo e($loop->first ? 'active' : ''); ?>">
                                        <span class="pricing-switch-label"><?php echo e($group['label']); ?></span>
                                        <?php if($group['key'] === 'yearly' && ($planSavings['badge_percentage'] ?? null)): ?>
                                            <span class="pricing-switch-save">
                                                Save <?php echo e(($planSavings['badge_is_up_to'] ?? false) ? 'up to ' : ''); ?><?php echo e($planSavings['badge_percentage']); ?>%
                                            </span>
                                        <?php endif; ?>
                                    </button>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php echo $__env->make('partials.pricing.plan-cards', ['planGroups' => $planGroups], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                </div>
            <?php else: ?>
                <div class="tl-empty-state">Plans are being updated. Please check back shortly.</div>
            <?php endif; ?>
        </div>
    </section>

    <section id="faq" class="tl-section tl-section-soft">
        <div class="container">
            <div class="tl-section-head">
                <span class="tl-badge">FAQ</span>
                <h2>Common questions before automating.</h2>
            </div>

            <?php if(!empty($homepageFaqs)): ?>
                <div class="accordion tl-faq" id="faqAccordion">
                    <?php $__currentLoopData = $homepageFaqs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $faq): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <div class="accordion-item tl-faq-item">
                            <h3 class="accordion-header" id="faqHeading<?php echo e($index); ?>">
                                <button
                                    class="accordion-button <?php echo e($index !== 0 ? 'collapsed' : ''); ?>"
                                    type="button"
                                    data-bs-toggle="collapse"
                                    data-bs-target="#faqCollapse<?php echo e($index); ?>"
                                    aria-expanded="<?php echo e($index === 0 ? 'true' : 'false'); ?>"
                                    aria-controls="faqCollapse<?php echo e($index); ?>"
                                >
                                    <?php echo e($faq['question']); ?>

                                </button>
                            </h3>
                            <div
                                id="faqCollapse<?php echo e($index); ?>"
                                class="accordion-collapse collapse <?php echo e($index === 0 ? 'show' : ''); ?>"
                                aria-labelledby="faqHeading<?php echo e($index); ?>"
                                data-bs-parent="#faqAccordion"
                            >
                                <div class="accordion-body"><?php echo e($faq['answer']); ?></div>
                            </div>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="tl-cta">
        <div class="container">
            <div class="tl-cta-box">
                <div>
                    <h2>Build the automation once.<br>Run it where you trade.</h2>
                    <p>Connect your exchange, create your bot, and start testing your <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> workflow.</p>
                </div>
                <a class="tl-button ldp-btn-gradient" href="<?php echo e(route('pricing')); ?>">Start Automating</a>
            </div>
            <p class="tl-disclaimer">Educational only, not financial advice. Trading involves risk. Past performance is not indicative of future results.</p>
        </div>
    </section>

    <?php if(!empty($homepageFaqs)): ?>
        <script type="application/ld+json">
        {
            "@context": "https://schema.org",
            "@type": "FAQPage",
            "mainEntity": [
                <?php $__currentLoopData = $homepageFaqs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $faq): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                {
                    "@type": "Question",
                    "name": <?php echo json_encode($faq['question'], 15, 512) ?>,
                    "acceptedAnswer": {
                        "@type": "Answer",
                        "text": <?php echo json_encode($faq['answer'], 15, 512) ?>
                    }
                }<?php echo e($index < count($homepageFaqs) - 1 ? ',' : ''); ?>

                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            ]
        }
        </script>
    <?php endif; ?>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\partials\automation-home.blade.php ENDPATH**/ ?>