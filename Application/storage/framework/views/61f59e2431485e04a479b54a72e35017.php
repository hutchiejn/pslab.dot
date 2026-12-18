<!DOCTYPE html>
<html lang="<?php echo e(str_replace('_', '-', app()->getLocale())); ?>" class="psl-modal-stable psl-public-modal-theme">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <?php echo $__env->make('global.theme-init', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <meta name="description" content="Copy a <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> automation through your own exchange account, or privately share your bot without sharing exchange credentials.">
    <meta name="keywords" content="copy trading, private copy trading, crypto trading bots, trading automation, <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> marketplace">

    <meta property="og:title" content="Copy Trading - <?php echo e($settings->general->site_name ?? 'Tradeless'); ?>">
    <meta property="og:description" content="Follow the same automation actions while keeping exchange accounts, credentials, capital, and P&amp;L separate.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?php echo e(route('copy-trading')); ?>">
    <meta name="twitter:card" content="summary_large_image">

    <title>Copy Trading</title>

    <?php if(isset($settings->media->favicon)): ?>
        <link rel="icon" href="<?php echo e(asset($settings->media->favicon)); ?>">
    <?php endif; ?>

    <?php echo $__env->make('global.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo app('Illuminate\Foundation\Vite')('resources/css/main.css'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/landing/css/home.css')); ?>?v=<?php echo e(filemtime(public_path('assets/landing/css/home.css'))); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('assets/landing/css/copy-trading.css')); ?>?v=<?php echo e(filemtime(public_path('assets/landing/css/copy-trading.css'))); ?>">
<?php echo $__env->make('global.apple-touch-icon', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</head>
<body class="psl-landing psl-automation-home psl-copy-trading-page">
    <a href="#main-content" class="ldp-skip-link">Skip to main content</a>

    <?php echo $__env->make('includes.navbar', ['navbarScrolling' => true], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

    <div class="ldp-bg-grid" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-1" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-2" aria-hidden="true"></div>

    <main id="main-content" class="tl-home">
        <header class="ct-hero">
            <div class="container ct-hero-grid">
                <div class="ct-hero-copy">
                    <span class="ct-eyebrow">Copy trading, with separate accounts</span>
                    <h1>Copy trades. Keep your account in your control.</h1>
                    <p>Follow an automation through your own exchange account, with your own capital, leverage, and risk settings.</p>
                    <div class="tl-actions">
                        <?php if($marketplaceAvailable): ?>
                            <a class="tl-button ldp-btn-gradient" href="<?php echo e(route('public-bots.index')); ?>">Browse Marketplace</a>
                        <?php endif; ?>
                        <a class="tl-button ldp-btn-outline" href="<?php echo e(route('user.bots.create')); ?>">Create an Automation</a>
                    </div>
                </div>

                <div class="tl-copy-panel ct-example" aria-label="Illustrative copy trading setup">
                    <div class="ct-example-head">
                        <div>
                            <span class="tl-overline">Private copy automation</span>
                            <h2>BTC Trend Automation</h2>
                            <p>Each copier runs on their own account.</p>
                        </div>
                        <span class="ct-example-label">Example</span>
                    </div>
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
            </div>
        </header>

        <section class="ct-trust" aria-label="Copy trading account boundaries">
            <div class="container ct-trust-grid">
                <div><i class="fas fa-key" aria-hidden="true"></i><span>Your API credentials</span><strong>Stay private</strong></div>
                <div><i class="fas fa-wallet" aria-hidden="true"></i><span>Your capital</span><strong>Stays in your account</strong></div>
                <div><i class="fas fa-sliders-h" aria-hidden="true"></i><span>Your setup</span><strong>Uses your allocation</strong></div>
                <div><i class="fas fa-chart-line" aria-hidden="true"></i><span>Your results</span><strong>Remain separate</strong></div>
            </div>
        </section>

        <section class="tl-section ct-paths">
            <div class="container">
                <div class="ct-section-heading">
                    <h2>Choose how you want to copy.</h2>
                    <p>Use the Marketplace to discover public bots, or join a private automation through an invitation link.</p>
                </div>

                <div class="ct-path-grid">
                    <article class="ct-path-card ct-path-primary">
                        <span class="ct-path-icon"><i class="fas fa-store" aria-hidden="true"></i></span>
                        <div>
                            <h3>Discover a Marketplace bot</h3>
                            <p>Review available strategy details and public performance context before choosing a bot to copy.</p>
                            <?php if($marketplaceAvailable): ?>
                                <a href="<?php echo e(route('public-bots.index')); ?>">Explore Marketplace <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
                            <?php endif; ?>
                        </div>
                    </article>
                    <article class="ct-path-card">
                        <span class="ct-path-icon"><i class="fas fa-link" aria-hidden="true"></i></span>
                        <div>
                            <h3>Accept a private invitation</h3>
                            <p>Open the link from a bot owner, sign in, connect an eligible exchange account, and choose your copy settings.</p>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <section class="tl-section tl-section-soft">
            <div class="container ct-process-grid">
                <div class="ct-process-intro">
                    <h2>From selection to active copy bot.</h2>
                    <p><?php echo e($settings->general->site_name ?? 'Tradeless'); ?> creates a separate child bot for the copier. Parent actions are then processed through the copier's own exchange connection.</p>
                    <div class="ct-process-note">
                        <i class="fas fa-shield-alt" aria-hidden="true"></i>
                        <span>The bot owner never needs the copier's exchange API credentials.</span>
                    </div>
                </div>

                <ol class="ct-process-list">
                    <li>
                        <span class="ct-process-marker"><i class="fas fa-search" aria-hidden="true"></i></span>
                        <div><h3>Choose an automation</h3><p>Select a public Marketplace bot or open a valid private invitation.</p></div>
                    </li>
                    <li>
                        <span class="ct-process-marker"><i class="fas fa-plug" aria-hidden="true"></i></span>
                        <div><h3>Connect your exchange</h3><p>Use an account allowed by your plan with the required symbol enabled.</p></div>
                    </li>
                    <li>
                        <span class="ct-process-marker"><i class="fas fa-sliders-h" aria-hidden="true"></i></span>
                        <div><h3>Set your own allocation</h3><p>Choose fixed or compounding investment, margin, and permitted leverage.</p></div>
                    </li>
                    <li>
                        <span class="ct-process-marker"><i class="fas fa-bolt" aria-hidden="true"></i></span>
                        <div><h3>Run a separate copy bot</h3><p>Eligible parent actions flow to your bot and execute against your exchange account.</p></div>
                    </li>
                </ol>
            </div>
        </section>

        <section class="tl-section ct-boundaries">
            <div class="container">
                <div class="ct-section-heading">
                    <h2>Clear control on both sides.</h2>
                    <p>The owner shares automation actions. The copier keeps control of the account and the capital used to execute them.</p>
                </div>

                <div class="ct-boundary-grid">
                    <article class="ct-boundary-main">
                        <h3>What the copier controls</h3>
                        <div class="ct-control-list">
                            <div><i class="fas fa-university" aria-hidden="true"></i><span><strong>Exchange account</strong>Your eligible connected account and enabled symbols.</span></div>
                            <div><i class="fas fa-coins" aria-hidden="true"></i><span><strong>Investment amount</strong>Your own fixed or compounding allocation within plan limits.</span></div>
                            <div><i class="fas fa-tachometer-alt" aria-hidden="true"></i><span><strong>Leverage</strong>Your selected leverage, capped by the parent bot and account rules.</span></div>
                            <div><i class="fas fa-pause" aria-hidden="true"></i><span><strong>Bot status</strong>Your copy relationship can be paused or stopped independently.</span></div>
                        </div>
                    </article>

                    <div class="ct-boundary-side">
                        <article>
                            <span class="ct-path-icon"><i class="fas fa-user-shield" aria-hidden="true"></i></span>
                            <h3>What the owner controls</h3>
                            <p>The parent automation, invitation recipient, copier limit, expiry, and whether copying remains enabled.</p>
                        </article>
                        <article class="ct-never-shared">
                            <span class="ct-path-icon"><i class="fas fa-lock" aria-hidden="true"></i></span>
                            <h3>What is never shared</h3>
                            <p>Exchange API secrets, account access, pooled funds, and another user's private account settings.</p>
                        </article>
                    </div>
                </div>
            </div>
        </section>

        <section class="tl-section tl-section-soft">
            <div class="container ct-ready-grid">
                <div>
                    <h2>Before you start copying.</h2>
                    <p>A few account and plan requirements protect both the owner and the copier.</p>
                </div>
                <ul class="ct-ready-list">
                    <li><i class="fas fa-check" aria-hidden="true"></i><span>An active <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> subscription is required.</span></li>
                    <li><i class="fas fa-check" aria-hidden="true"></i><span>The exchange and symbol must be available for your plan and account.</span></li>
                    <li><i class="fas fa-check" aria-hidden="true"></i><span>Investment and leverage must stay within platform, plan, and parent limits.</span></li>
                    <li><i class="fas fa-check" aria-hidden="true"></i><span>Spot copies use 1x leverage and require a compatible destination account.</span></li>
                </ul>
                <div class="ct-risk-note">
                    <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
                    <p><strong>Copied results are not guaranteed to match.</strong> Exchange rules, liquidity, price movement, latency, fees, and account settings can produce different fills and P&amp;L.</p>
                </div>
            </div>
        </section>

        <section class="tl-section">
            <div class="container ct-faq-layout">
                <div class="ct-section-heading">
                    <h2>Copy trading questions.</h2>
                    <p>Important details about privacy, execution, and stopping a copied automation.</p>
                </div>

                <div class="accordion tl-faq ct-faq" id="copyTradingFaq">
                    <div class="accordion-item tl-faq-item">
                        <h3 class="accordion-header" id="copyFaqHeadingOne">
                            <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#copyFaqOne" aria-expanded="true" aria-controls="copyFaqOne">Can the bot owner see my exchange API credentials?</button>
                        </h3>
                        <div id="copyFaqOne" class="accordion-collapse collapse show" aria-labelledby="copyFaqHeadingOne" data-bs-parent="#copyTradingFaq">
                            <div class="accordion-body">No. You connect and manage your exchange account under your own <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> account. The owner shares automation actions, not access to your credentials.</div>
                        </div>
                    </div>
                    <div class="accordion-item tl-faq-item">
                        <h3 class="accordion-header" id="copyFaqHeadingTwo">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#copyFaqTwo" aria-expanded="false" aria-controls="copyFaqTwo">Will my results match the parent bot exactly?</button>
                        </h3>
                        <div id="copyFaqTwo" class="accordion-collapse collapse" aria-labelledby="copyFaqHeadingTwo" data-bs-parent="#copyTradingFaq">
                            <div class="accordion-body">Not necessarily. Different exchanges, execution timing, liquidity, fees, leverage, and allocation can change fills and final results.</div>
                        </div>
                    </div>
                    <div class="accordion-item tl-faq-item">
                        <h3 class="accordion-header" id="copyFaqHeadingThree">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#copyFaqThree" aria-expanded="false" aria-controls="copyFaqThree">Can I copy through a different exchange?</button>
                        </h3>
                        <div id="copyFaqThree" class="accordion-collapse collapse" aria-labelledby="copyFaqHeadingThree" data-bs-parent="#copyTradingFaq">
                            <div class="accordion-body">You can choose an eligible supported exchange account when the symbol, market type, plan access, and copy compatibility rules allow it.</div>
                        </div>
                    </div>
                    <div class="accordion-item tl-faq-item">
                        <h3 class="accordion-header" id="copyFaqHeadingFour">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#copyFaqFour" aria-expanded="false" aria-controls="copyFaqFour">What happens when a share link is revoked?</button>
                        </h3>
                        <div id="copyFaqFour" class="accordion-collapse collapse" aria-labelledby="copyFaqHeadingFour" data-bs-parent="#copyTradingFaq">
                            <div class="accordion-body">Future copied actions stop for copiers linked to that invitation. Revoking a link does not automatically close positions already open on copier accounts.</div>
                        </div>
                    </div>
                    <div class="accordion-item tl-faq-item">
                        <h3 class="accordion-header" id="copyFaqHeadingFive">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#copyFaqFive" aria-expanded="false" aria-controls="copyFaqFive">Do I need a subscription?</button>
                        </h3>
                        <div id="copyFaqFive" class="accordion-collapse collapse" aria-labelledby="copyFaqHeadingFive" data-bs-parent="#copyTradingFaq">
                            <div class="accordion-body">Yes. An active subscription is required to accept and run a copied bot, and plan limits still apply.</div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="tl-cta ct-final-cta">
            <div class="container">
                <div class="tl-cta-box">
                    <div>
                        <h2>Choose an automation. Keep control.</h2>
                        <p>Browse public bots or create your own automation and invite trusted copiers.</p>
                    </div>
                    <div class="ct-final-actions">
                        <?php if($marketplaceAvailable): ?>
                            <a class="tl-button ldp-btn-gradient" href="<?php echo e(route('public-bots.index')); ?>">Browse Marketplace</a>
                        <?php endif; ?>
                        <a class="tl-button ldp-btn-outline" href="<?php echo e(route('pricing')); ?>">View Plans</a>
                    </div>
                </div>
                <p class="tl-disclaimer">Educational only, not financial advice. Trading involves risk. Past performance is not indicative of future results.</p>
            </div>
        </section>
    </main>

    <?php echo $__env->make('landing.partials.footer', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "WebPage",
        "name": "Copy Trading",
        "description": "Copy a <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> automation through your own exchange account while keeping credentials, capital, and results separate.",
        "url": "<?php echo e(route('copy-trading')); ?>"
    }
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php echo $__env->make('configurations.config', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('configurations.widgets', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('global.scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo app('Illuminate\Foundation\Vite')('resources/js/main.js'); ?>
</body>
</html>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\pages\copy-trading.blade.php ENDPATH**/ ?>