
<?php $__env->startSection('title', $SeoConfiguration->title ?? ''); ?>
<?php $__env->startSection('content'); ?>
    <?php echo ads_home_page_top(); ?>

    <!-- HERO (REDESIGNED) -->
    <header class="position-relative overflow-hidden">
        <div class="glow one"></div>
        <div class="glow two"></div>
        <div class="bg-grid"></div>
        <div class="container position-relative py-5 py-lg-6" style="padding-top:4rem; padding-bottom:4.5rem;">
            <div class="row align-items-center g-5">
                <div class="col-lg-6">
                    <div class="pill mb-3">
                        <span class="dot"></span>
                        Verified setups • Backtest-ready rules • Crypto-first
                    </div>
                    <h1 class="display-4 fw-semibold hero-title text-white mb-3">
                        Trade crypto using <span class="hero-gradient">strategy-grade</span> Pine Scripts.
                    </h1>
                    <p class="lead text-muted-soft mb-4" style="max-width: 40rem;">
                        Discover curated indicators & automated strategies built for fast markets. Clean entries, risk filters, and TP/SL logic—so you can trade with clarity, not noise.
                    </p>
                    <div class="d-flex flex-column flex-sm-row gap-3 mb-4">
                        <a class="btn btn-purple btn-lg px-4" href="<?php echo e(route('pricing')); ?>">Start Subscription</a>
                        <a class="btn btn-ghost btn-lg px-4" href="#scripts-section">Browse Strategies</a>
                    </div>
                    <div class="row g-3">
                        <div class="col-6">
                            <div class="metric">
                                <div class="k">Active Strategies</div>
                                <div class="v">30+ & growing</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="metric">
                                <div class="k">Alert Uptime</div>
                                <div class="v">99.9%</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="metric">
                                <div class="k">Market Coverage</div>
                                <div class="v">Futures / Spot</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="metric">
                                <div class="k">Built for</div>
                                <div class="v">TradingView</div>
                            </div>
                        </div>
                    </div>
                    <div class="mt-4 small text-muted-softer">
                        * Not financial advice. Always backtest and manage risk.
                    </div>
                </div>
                <!-- Hero preview (Enhanced Strategy Dashboard) -->
                <div class="col-lg-6">
                    <div class="strategy-preview-card glass p-3 p-lg-4">
                        <!-- Header with Status Indicator -->
                        <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                            <div class="strategy-header">
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <div class="status-indicator live"></div>
                                    <div class="fw-semibold text-white fs-5">Live Strategy Preview</div>
                                </div>
                                <div class="small text-muted-softer">Real-time performance dashboard</div>
                            </div>
                            <div class="crypto-badges">
                                <span class="crypto-tag btc">BTC</span>
                                <span class="crypto-tag eth">ETH</span>
                                <span class="crypto-tag sol">SOL</span>
                            </div>
                        </div>
                        
                        <!-- Video Container with Enhanced Frame -->
                        <div class="video-container mb-4">
                            <div class="video-frame">
                                <div class="ratio ratio-16x9 overflow-hidden rounded-3">
                                    <iframe
                                        src="https://www.youtube.com/embed/dQw4w9WgXcQ"
                                        title="Strategy Demo"
                                        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                        allowfullscreen>
                                    </iframe>
                                </div>
                                <div class="video-overlay">
                                    <div class="play-indicator">
                                        <i class="fas fa-play"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Enhanced Trading Metrics -->
                        <div class="trading-metrics mb-4">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <div class="metric-card trend-bullish">
                                        <div class="metric-header">
                                            <span class="metric-label">Trend</span>
                                        </div>
                                        <div class="metric-value bullish">Bullish</div>
                                        <div class="metric-change">+12.5%</div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="metric-card volatility-medium">
                                        <div class="metric-header">
                                            <span class="metric-label">Volatility</span>
                                        </div>
                                        <div class="metric-value medium">Medium</div>
                                        <div class="metric-change">±8.2%</div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="metric-card risk-active">
                                        <div class="metric-header">
                                            <span class="metric-label">Risk Filter</span>
                                        </div>
                                        <div class="metric-value active">ACTIVE</div>
                                        <div class="metric-status">Protected</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Enhanced Feature Tags -->
                        <div class="strategy-features">
                            <div class="features-label mb-2">
                                <span class="small text-muted-softer">Active Features</span>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <span class="feature-tag primary">
                                    EMA Filter
                                </span>
                                <span class="feature-tag secondary">
                                    ATR Confirm
                                </span>
                                <span class="feature-tag success">
                                    TP1 / TP2
                                </span>
                                <span class="feature-tag warning">
                                    Trailing
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>
    
    <!-- Testimonial Highlight Section -->
    <section class="testimonial-highlight-section">
        <div class="container">
            <div class="testimonial-highlight-card" data-aos="fade-up" data-aos-duration="1000">
                <div class="row align-items-center">
                    <!-- Left Column: Layered Images -->
                    <div class="col-lg-5 col-md-6">
                        <div class="testimonial-images">
                            <div class="primary-image">
                                <img src="<?php echo e(asset('images/avatars/default.png')); ?>" alt="Trading Expert" class="img-fluid">
                                <div class="image-overlay"></div>
                            </div>
                            <div class="secondary-image">
                                <div class="chart-visual">
                                    <i class="fas fa-chart-line"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Right Column: Testimonial Content -->
                    <div class="col-lg-7 col-md-6">
                        <div class="testimonial-content">
                            <!-- Rating Row -->
                            <div class="rating-row">
                                <div class="stars">
                                    <i class="fas fa-star"></i>
                                    <i class="fas fa-star"></i>
                                    <i class="fas fa-star"></i>
                                    <i class="fas fa-star"></i>
                                    <i class="fas fa-star"></i>
                                </div>
                                <span class="rating-text">5/5 Rating</span>
                            </div>
                            
                            <!-- Headline -->
                            <h3 class="testimonial-headline">Recommended by Professional Traders</h3>
                            
                            <!-- Subheadline -->
                            <p class="testimonial-subheadline">Verified by industry experts and power users worldwide</p>
                            
                            <!-- Testimonial Text -->
                            <blockquote class="testimonial-quote">
                                "PScriptLab has completely transformed my trading approach. The AI-powered strategies are incredibly accurate, and the backtesting results speak for themselves. I've seen consistent profits since implementing their system."
                            </blockquote>
                            
                            <!-- Profile Footer -->
                            <div class="profile-footer">
                                <div class="profile-info">
                                    <div class="profile-avatar">
                                        <img src="<?php echo e(asset('images/avatars/default.png')); ?>" alt="Marcus Chen">
                                    </div>
                                    <div class="profile-details">
                                        <div class="profile-name">Marcus Chen</div>
                                        <div class="profile-role">Senior Quantitative Trader</div>
                                        <div class="profile-stats">
                                            <i class="fas fa-users"></i>
                                            <span>15K+ Followers</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="verification-badge">
                                    <i class="fas fa-shield-alt"></i>
                                    <span>Verified User</span>
                                </div>
                            </div>
                            
                            <!-- Disclaimer -->
                            <p class="testimonial-disclaimer">
                                Testimonials reflect individual experiences. Results may vary.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
    
    <!-- Scripts List Section -->
    <section class="scripts-showcase-section" id="scripts-section">
        <div class="container">
            <!-- Proven Strategies Header -->
            <div class="proven-strategies-header" data-aos="fade-up" data-aos-duration="1000">
                <!-- Ready to use for TradingView -->
                <div class="ready-badge">
                    <span class="ready-text">Ready to use for:</span>
                    <a href="<?php echo e(tradingviewAffiliateUrl('https://www.tradingview.com')); ?>" target="_blank" rel="noopener noreferrer" class="tradingview-badge-link">
                        <div class="tradingview-badge">
                            <svg class="tradingview-logo-small" width="120" height="16" viewBox="0 0 185 26" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M14 20H7V9H0V2H14V20ZM28 20H20L27.5 2H35.5L28 20Z" fill="currentColor"/>
                                <path d="M20 10C22.2091 10 24 8.20914 24 6C24 3.79086 22.2091 2 20 2C17.7909 2 16 3.79086 16 6C16 8.20914 17.7909 10 20 10Z" fill="currentColor"/>
                                <path d="M43.793 20.024H47.495V5.519H52.338V2.02H39V5.52H43.793V20.024ZM52.343 20.024H55.817V13.964C55.817 11.859 56.907 10.591 58.557 10.591C59.139 10.591 59.596 10.692 60.128 10.87V7.345C59.7493 7.23548 59.3561 7.18423 58.962 7.193C57.542 7.193 56.249 8.131 55.817 9.373V7.346H52.343V20.025V20.024ZM66.796 20.303C68.546 20.303 69.864 19.415 70.448 18.603V20.023H73.922V7.346H70.448V8.766C69.864 7.955 68.546 7.067 66.796 7.067C63.424 7.067 60.837 10.11 60.837 13.685C60.837 17.261 63.424 20.304 66.797 20.304L66.796 20.303ZM67.532 17.133C65.604 17.133 64.336 15.688 64.336 13.685C64.336 11.681 65.604 10.235 67.532 10.235C69.459 10.235 70.727 11.681 70.727 13.685C70.727 15.688 69.459 17.133 67.532 17.133ZM82.193 20.303C83.943 20.303 85.261 19.415 85.844 18.603V20.023H89.318V1.007H85.844V8.767C85.261 7.955 83.943 7.067 82.193 7.067C78.82 7.067 76.233 10.11 76.233 13.685C76.233 17.261 78.82 20.304 82.193 20.304V20.303ZM82.928 17.133C81.001 17.133 79.733 15.688 79.733 13.685C79.733 11.681 81.001 10.235 82.928 10.235C84.855 10.235 86.123 11.681 86.123 13.685C86.123 15.688 84.855 17.133 82.928 17.133ZM94.166 5.412C94.4576 5.41451 94.7469 5.35935 95.0171 5.24969C95.2873 5.14004 95.5332 4.97805 95.7406 4.77305C95.9481 4.56805 96.1129 4.32407 96.2257 4.05514C96.3385 3.78621 96.3971 3.49763 96.398 3.206C96.3971 2.91437 96.3385 2.62579 96.2257 2.35686C96.1129 2.08793 95.9481 1.84395 95.7406 1.63895C95.5332 1.43395 95.2873 1.27196 95.0171 1.16231C94.7469 1.05265 94.4576 0.997495 94.166 1C93.5824 1.0047 93.024 1.23863 92.6113 1.65132C92.1986 2.06401 91.9647 2.62239 91.96 3.206C91.9647 3.78961 92.1986 4.34799 92.6113 4.76068C93.024 5.17337 93.5824 5.4073 94.166 5.412ZM92.442 20.024H95.916V7.49H92.442V20.023V20.024ZM98.998 20.024H102.472V13.837C102.472 11.402 103.664 10.236 105.287 10.236C106.732 10.236 107.519 11.352 107.519 13.177V20.024H110.993V12.594C110.993 9.298 109.167 7.066 106.099 7.066C104.45 7.066 103.157 7.776 102.472 8.79V7.345H98.998V20.024V20.024ZM119.833 16.65C118.083 16.65 116.613 15.331 116.613 13.404C116.613 11.452 118.083 10.158 119.833 10.158C121.583 10.158 123.053 11.452 123.053 13.404C123.053 15.331 121.583 16.65 119.833 16.65ZM119.427 25.5C123.307 25.5 126.249 23.522 126.249 18.957V7.268H122.775V8.688C122.09 7.7 120.72 6.99 119.098 6.99C115.776 6.99 113.113 9.83 113.113 13.405C113.113 16.955 115.776 19.795 119.098 19.795C120.721 19.795 122.09 19.06 122.775 18.122V18.984C122.775 21.013 121.431 22.458 119.377 22.458C117.957 22.458 116.537 21.976 115.421 20.886L113.519 23.472C114.964 24.867 117.221 25.501 119.427 25.501V25.5ZM133.594 20.024H136.864L144.32 2.02H140.263L135.242 14.521L130.145 2.02H126.164L133.594 20.024ZM147.508 5.266C147.8 5.26837 148.089 5.21312 148.359 5.1034C148.629 4.99369 148.875 4.83168 149.082 4.62669C149.289 4.4217 149.454 4.17777 149.567 3.9089C149.68 3.64004 149.738 3.35155 149.739 3.06C149.738 2.76845 149.68 2.47996 149.567 2.2111C149.454 1.94223 149.289 1.6983 149.082 1.49331C148.875 1.28832 148.629 1.12631 148.359 1.0166C148.089 0.906885 147.8 0.851627 147.508 0.854C146.316 0.854 145.301 1.842 145.301 3.06C145.301 4.277 146.316 5.266 147.508 5.266ZM145.783 20.024H149.257V7.345H145.783V20.024ZM158.248 20.303C160.91 20.303 162.939 19.187 164.131 17.463L161.544 15.536C160.961 16.423 159.871 17.133 158.273 17.133C156.6 17.133 155.104 16.195 154.901 14.496H164.384C164.46 13.963 164.435 13.608 164.435 13.304C164.435 9.171 161.519 7.066 158.197 7.066C154.343 7.066 151.528 9.931 151.528 13.684C151.528 17.691 154.47 20.303 158.248 20.303V20.303ZM155.027 12.138C155.357 10.591 156.802 9.931 158.096 9.931C159.389 9.931 160.657 10.616 160.961 12.138H155.027ZM177.45 20.024H180.899L185.083 7.345H181.355L178.972 15.459L176.385 7.345H173.723L171.162 15.459L168.753 7.345H165.05L169.26 20.024H172.708L175.067 12.822L177.45 20.024V20.024Z" fill="currentColor"/>
                            </svg>
                        </div>
                    </a>
                </div>
                
                <!-- Main Headlines -->
                <h2 class="proven-headline">Proven AI-driven automated<br>trading strategies</h2>
                
                <!-- Subheadline -->
                <p class="proven-subheadline">
                    Automate TradingView strategies on every broker – setup in minutes and no technical knowledge needed!
                </p>
                
                <!-- Feature Benefits -->
                <div class="feature-benefits">
                    <div class="benefit-item" data-aos="fade-up" data-aos-delay="100">
                        <div class="benefit-icon">
                            <i class="fas fa-shield-alt"></i>
                        </div>
                        <span>30-Day Money-Back</span>
                    </div>
                    <div class="benefit-item" data-aos="fade-up" data-aos-delay="200">
                        <div class="benefit-icon">
                            <i class="fas fa-lock"></i>
                        </div>
                        <span>Secure Payment</span>
                    </div>
                    <div class="benefit-item" data-aos="fade-up" data-aos-delay="300">
                        <div class="benefit-icon">
                            <i class="fas fa-headset"></i>
                        </div>
                        <span>24/7 Support</span>
                    </div>
                </div>
            </div>
            
            <!-- Scripts Grid -->
            <div class="scripts-grid" id="scripts-grid" data-aos="fade-up" data-aos-delay="200">
                <?php if(isset($scripts) && $scripts->count() > 0): ?>
                    <?php echo $__env->make('scripts.partials.script-cards', ['scripts' => $scripts], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                <?php else: ?>
                    <!-- Fallback content if no scripts available -->
                    <div class="col-12 text-center">
                        <div class="empty-state">
                            <i class="fas fa-chart-line"></i>
                            <h4>Coming Soon</h4>
                            <p>Our trading strategies are being prepared. Check back soon for powerful AI-driven trading tools!</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Loading indicator for lazy loading -->
            <?php if(isset($scripts) && $scripts->hasMorePages()): ?>
                <div class="text-center mt-4" id="loading-indicator">
                    <div class="loading-spinner">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <div class="loading-dots">
                            <span></span>
                            <span></span>
                            <span></span>
                        </div>
                    </div>
                    <p class="mt-3 text-muted loading-text">Loading more strategies...</p>
                </div>
                
                <!-- Load more trigger (invisible) -->
                <div id="load-more-trigger" style="height: 1px; margin-top: 2rem;"></div>
            <?php endif; ?>
            
            <!-- Initial loading overlay for when page first loads -->
            <div id="initial-loading-overlay" class="scripts-loading-overlay">
                <div class="loading-content">
                    <div class="loading-spinner-large">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <div class="loading-dots">
                            <span></span>
                            <span></span>
                            <span></span>
                        </div>
                    </div>
                    <h4 class="mt-3">Loading Trading Strategies</h4>
                    <p class="text-muted">Fetching the latest AI-powered trading strategies...</p>
                </div>
            </div>
        </div>
    </section>
    
    <!-- Testimonials Section -->
    <?php echo $__env->make('scripts.partials.testimonials-section', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    
    <!-- How It Works Section (Light) -->
    <div class="how-it-works-section">
        <div class="container">
            <div class="text-center mb-5">
                <h2 class="section-title mb-3"><?php echo e(lang('How it works')); ?></h2>
                <p class="section-subtitle text-muted">
                    <?php echo e(lang('It was never so easy to get access to professional, backtested trading strategies:')); ?>

                </p>
            </div>

            <div class="row g-4">
                
                <div class="col-12 col-md-4">
                    <div class="how-it-works-card text-center">
                        <div class="step-number-badge mb-3">
                            <span class="step-number">01</span>
                        </div>
                        <div class="step-icon mb-3">
                            <div class="icon-wrapper">
                                <i class="fa-solid fa-shopping-cart fa-2x"></i>
                            </div>
                        </div>
                        <h4 class="step-title mb-3"><?php echo e(lang('Test it 30 days risk free')); ?></h4>
                        <p class="step-description">
                            <?php echo e(lang('Subscribe to an indicator/strategy and test it risk-free with 30-day money-back guarantee (cancel anytime)')); ?>

                        </p>
                    </div>
                </div>

                
                <div class="col-12 col-md-4">
                    <div class="how-it-works-card text-center">
                        <div class="step-number-badge mb-3">
                            <span class="step-number">02</span>
                        </div>
                        <div class="step-icon mb-3">
                            <div class="icon-wrapper">
                                <i class="fa-solid fa-chart-line fa-2x"></i>
                            </div>
                        </div>
                        <h4 class="step-title mb-3"><?php echo e(lang('Add it to your chart')); ?></h4>
                        <p class="step-description">
                            <?php echo e(lang('Go to TradingView')); ?> 
                            <a href="<?php echo e(tradingviewAffiliateUrl('https://www.tradingview.com')); ?>" target="_blank" rel="noopener" class="text-primary">(<?php echo e(lang('open an account')); ?>)</a> 
                            <?php echo e(lang('and add the strategy/indicator to your chart')); ?>

                        </p>
                    </div>
                </div>

                
                <div class="col-12 col-md-4">
                    <div class="how-it-works-card text-center">
                        <div class="step-number-badge mb-3">
                            <span class="step-number">03</span>
                        </div>
                        <div class="step-icon mb-3">
                            <div class="icon-wrapper">
                                <i class="fa-solid fa-rocket fa-2x"></i>
                            </div>
                        </div>
                        <h4 class="step-title mb-3"><?php echo e(lang('Grow your account!')); ?></h4>
                        <p class="step-description">
                            <?php echo e(lang('Set up alerts and/or automate your strategy with our own strategy automation service.')); ?>

                        </p>
                    </div>
                </div>
            </div>

            
            <div class="text-center mt-5">
                <a href="<?php echo e(route('pricing')); ?>" class="btn btn-primary btn-lg px-5">
                    <i class="fa-solid fa-rocket me-2"></i>
                    <?php echo e(lang('Get Started Now')); ?>

                </a>
            </div>
        </div>
    </div>

    <!-- Guarantee Banner -->
    <div class="guarantee-banner-section">
        <div class="container">
            <div class="guarantee-banner">
                <div class="guarantee-content text-center">
                    <h2 class="guarantee-title mb-3">
                        <?php echo e(lang('30-Day 100% Money-Back Guarantee')); ?>

                    </h2>
                    <p class="guarantee-description mb-4">
                        <?php echo e(lang('Should the trading indicator/strategy not work as described, you will get your money back instantly.')); ?>

                    </p>
                    <a href="mailto:test@gmail.com" class="guarantee-contact">
                        <i class="fa-solid fa-envelope me-2"></i>
                        <span class="guarantee-email">
                            test@gmail.com
                        </span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Features Guarantee Section -->
    <div class="features-guarantee-section">
        <div class="container">
            <div class="text-center mb-5">
                <h2 class="features-guarantee-title">
                    <?php echo e(lang('Accurate and reliable – Guaranteed!')); ?>

                </h2>
            </div>

            <div class="row g-4">
                
                <div class="col-12 col-md-4">
                    <div class="feature-guarantee-card text-center">
                        <div class="feature-icon-wrapper mb-3">
                            <div class="feature-icon-circle">
                                <i class="fa-solid fa-clock fa-2x"></i>
                            </div>
                        </div>
                        <h4 class="feature-guarantee-title mb-3">
                            <?php echo e(lang('Non repainting / non lagging')); ?>

                        </h4>
                        <p class="feature-guarantee-description">
                            <?php echo e(lang('All strategies are working real time with immediate buy and sell signals')); ?>

                        </p>
                    </div>
                </div>

                
                <div class="col-12 col-md-4">
                    <div class="feature-guarantee-card text-center">
                        <div class="feature-icon-wrapper mb-3">
                            <div class="feature-icon-circle">
                                <i class="fa-solid fa-check-circle fa-2x"></i>
                            </div>
                        </div>
                        <h4 class="feature-guarantee-title mb-3">
                            <?php echo e(lang('Proven & backtested')); ?>

                        </h4>
                        <p class="feature-guarantee-description">
                            <?php echo e(lang('We deeply backtested and verified all strategies manually to ensure they work smoothly')); ?>

                        </p>
                    </div>
                </div>

                
                <div class="col-12 col-md-4">
                    <div class="feature-guarantee-card text-center">
                        <div class="feature-icon-wrapper mb-3">
                            <div class="feature-icon-circle">
                                <i class="fa-solid fa-chart-bar fa-2x"></i>
                            </div>
                        </div>
                        <h4 class="feature-guarantee-title mb-3">
                            <?php echo e(lang('Strategies for all markets')); ?>

                        </h4>
                        <p class="feature-guarantee-description">
                            <?php echo e(lang('We provide backtested profitable strategies for all major buy sets like Indices, Forex, Crypto & more')); ?>

                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- How It Works Section (Dark) -->
    <div class="how-it-works-dark-section">
        <div class="container">
            <div class="row g-4">
                
                <div class="col-12 col-md-4">
                    <div class="how-it-works-dark-card text-center">
                        <div class="dark-step-number-badge mb-3">
                            <span class="dark-step-number">01</span>
                        </div>
                        <div class="dark-step-icon mb-3">
                            <div class="dark-icon-circle">
                                <i class="fa-solid fa-shopping-cart fa-2x"></i>
                            </div>
                        </div>
                        <h4 class="dark-step-title mb-3"><?php echo e(lang('Test it 30 days risk free')); ?></h4>
                        <p class="dark-step-description">
                            <?php echo e(lang('Subscribe to an indicator/strategy and test it risk-free with 30-day money-back guarantee (cancel anytime)')); ?>

                        </p>
                    </div>
                </div>

                
                <div class="col-12 col-md-4">
                    <div class="how-it-works-dark-card text-center">
                        <div class="dark-step-number-badge mb-3">
                            <span class="dark-step-number">02</span>
                        </div>
                        <div class="dark-step-icon mb-3">
                            <div class="dark-icon-circle">
                                <i class="fa-solid fa-chart-line fa-2x"></i>
                            </div>
                        </div>
                        <h4 class="dark-step-title mb-3"><?php echo e(lang('Add it to your chart')); ?></h4>
                        <p class="dark-step-description">
                            <?php echo e(lang('Go to TradingView')); ?> 
                            <a href="<?php echo e(tradingviewAffiliateUrl('https://www.tradingview.com')); ?>" target="_blank" rel="noopener" class="text-primary">(<?php echo e(lang('open an account')); ?>)</a> 
                            <?php echo e(lang('and add the strategy/indicator to your chart')); ?>

                        </p>
                    </div>
                </div>

                
                <div class="col-12 col-md-4">
                    <div class="how-it-works-dark-card text-center">
                        <div class="dark-step-number-badge mb-3">
                            <span class="dark-step-number">03</span>
                        </div>
                        <div class="dark-step-icon mb-3">
                            <div class="dark-icon-circle">
                                <i class="fa-solid fa-rocket fa-2x"></i>
                            </div>
                        </div>
                        <h4 class="dark-step-title mb-3"><?php echo e(lang('Grow your account!')); ?></h4>
                        <p class="dark-step-description">
                            <?php echo e(lang('Set up alerts and/or automate your strategy with our own strategy automation service.')); ?>

                        </p>
                    </div>
                </div>
            </div>

            
            <div class="text-center mt-5">
                <a href="<?php echo e(route('pricing')); ?>" class="btn btn-primary btn-lg px-5">
                    <i class="fa-solid fa-rocket me-2"></i>
                    <?php echo e(lang('Get Started Now')); ?>

                </a>
            </div>
        </div>
    </div>

    <!-- CTA Banner -->
    <div class="cta-banner-section">
        <div class="container">
            <div class="cta-banner-content text-center">
                <h2 class="cta-banner-title mb-4">
                    <?php echo e(lang('Test This Strategy Now Risk Free!')); ?>

                </h2>

                <div class="cta-banner-features mb-4">
                    <div class="cta-features-row">
                        <div class="cta-feature-item">
                            <div class="cta-feature-icon">
                                <i class="fa-solid fa-times-circle"></i>
                            </div>
                            <span class="cta-feature-text"><?php echo e(lang('Cancel Anytime')); ?></span>
                        </div>
                        <div class="cta-feature-item">
                            <div class="cta-feature-icon">
                                <i class="fa-solid fa-shield-alt"></i>
                            </div>
                            <span class="cta-feature-text"><?php echo e(lang('100% Money-Back Guarantee')); ?></span>
                        </div>
                        <div class="cta-feature-item">
                            <div class="cta-feature-icon">
                                <i class="fa-solid fa-sync-alt"></i>
                            </div>
                            <span class="cta-feature-text"><?php echo e(lang('Lifetime Updates & Releases')); ?></span>
                        </div>
                        <div class="cta-feature-item">
                            <div class="cta-feature-icon">
                                <i class="fa-solid fa-headset"></i>
                            </div>
                            <span class="cta-feature-text"><?php echo e(lang('24/7 Support')); ?></span>
                        </div>
                    </div>
                </div>

                <div class="cta-banner-action">
                    <a href="<?php echo e(route('pricing')); ?>" class="btn btn-primary btn-lg px-5 mb-2">
                        <i class="fa-solid fa-rocket me-2"></i>
                        <?php echo e(lang('Test 30 Days Risk Free Now!')); ?>

                    </a>
                    <p class="cta-banner-note mb-0">
                        <?php echo e(lang('No credit card required • Cancel anytime')); ?>

                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- FAQ Section -->
    <div class="faq-section">
        <div class="container">
            <div class="text-center mb-5">
                <h2 class="faq-title"><?php echo e(lang('Questions & Answers')); ?></h2>
            </div>

            <div class="faq-accordion">
                <div class="accordion" id="faqAccordion">
                    
                    <div class="accordion-item">
                        <h3 class="accordion-header" id="faq1">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse1" aria-expanded="false" aria-controls="collapse1">
                                <?php echo e(lang('What if I\'m not happy with the strategy/indicator I\'ve bought?')); ?>

                            </button>
                        </h3>
                        <div id="collapse1" class="accordion-collapse collapse" aria-labelledby="faq1" data-bs-parent="#faqAccordion">
                            <div class="accordion-body">
                                <?php echo e(lang('We offer a 30-day money-back guarantee. If you\'re not satisfied with your purchase, simply contact our support team within 30 days and we\'ll process a full refund, no questions asked.')); ?>

                            </div>
                        </div>
                    </div>

                    
                    <div class="accordion-item">
                        <h3 class="accordion-header" id="faq2">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse2" aria-expanded="false" aria-controls="collapse2">
                                <?php echo e(lang('Do I get profitable with your indicators/strategies?')); ?>

                            </button>
                        </h3>
                        <div id="collapse2" class="accordion-collapse collapse" aria-labelledby="faq2" data-bs-parent="#faqAccordion">
                            <div class="accordion-body">
                                <?php echo e(lang('Our strategies are backtested and proven to work, but trading results depend on many factors including market conditions, risk management, and proper execution. We provide the tools and support to help you succeed.')); ?>

                            </div>
                        </div>
                    </div>

                    
                    <div class="accordion-item">
                        <h3 class="accordion-header" id="faq3">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse3" aria-expanded="false" aria-controls="collapse3">
                                <?php echo e(lang('How does it work?')); ?>

                            </button>
                        </h3>
                        <div id="collapse3" class="accordion-collapse collapse" aria-labelledby="faq3" data-bs-parent="#faqAccordion">
                            <div class="accordion-body">
                                <?php echo e(lang('After subscribing, you\'ll receive access to the strategy on TradingView. Simply add it to your chart, configure the settings according to your preferences, and the strategy will generate buy/sell signals automatically.')); ?>

                            </div>
                        </div>
                    </div>

                    
                    <div class="accordion-item">
                        <h3 class="accordion-header" id="faq4">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse4" aria-expanded="false" aria-controls="collapse4">
                                <?php echo e(lang('Why should traders sell their strategies and don\'t trade them themself?')); ?>

                            </button>
                        </h3>
                        <div id="collapse4" class="accordion-collapse collapse" aria-labelledby="faq4" data-bs-parent="#faqAccordion">
                            <div class="accordion-body">
                                <?php echo e(lang('We do trade our own strategies! Sharing them allows us to help other traders succeed while creating an additional income stream. It\'s a win-win situation for everyone involved.')); ?>

                            </div>
                        </div>
                    </div>

                    
                    <div class="accordion-item">
                        <h3 class="accordion-header" id="faq5">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse5" aria-expanded="false" aria-controls="collapse5">
                                <?php echo e(lang('How can I cancel my subscription?')); ?>

                            </button>
                        </h3>
                        <div id="collapse5" class="accordion-collapse collapse" aria-labelledby="faq5" data-bs-parent="#faqAccordion">
                            <div class="accordion-body">
                                <?php echo e(lang('You can cancel your subscription anytime from your account dashboard. Go to Subscriptions, select the strategy you want to cancel, and click the cancel button. Your access will continue until the end of your billing period.')); ?>

                            </div>
                        </div>
                    </div>

                    
                    <div class="accordion-item">
                        <h3 class="accordion-header" id="faq6">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse6" aria-expanded="false" aria-controls="collapse6">
                                <?php echo e(lang('How to use the strategy?')); ?>

                            </button>
                        </h3>
                        <div id="collapse6" class="accordion-collapse collapse" aria-labelledby="faq6" data-bs-parent="#faqAccordion">
                            <div class="accordion-body">
                                <?php echo e(lang('After purchasing, you\'ll receive detailed instructions and video tutorials on how to add the strategy to your TradingView chart, configure settings, and interpret the signals. Our support team is also available to help you get started.')); ?>

                            </div>
                        </div>
                    </div>

                    
                    <div class="accordion-item">
                        <h3 class="accordion-header" id="faq7">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse7" aria-expanded="false" aria-controls="collapse7">
                                <?php echo e(lang('What strategy is the best?')); ?>

                            </button>
                        </h3>
                        <div id="collapse7" class="accordion-collapse collapse" aria-labelledby="faq7" data-bs-parent="#faqAccordion">
                            <div class="accordion-body">
                                <?php echo e(lang('The "best" strategy depends on your trading style, risk tolerance, and market preferences. We recommend reviewing the backtesting results and trying different strategies with our 30-day guarantee to find what works best for you.')); ?>

                            </div>
                        </div>
                    </div>

                    
                    <div class="accordion-item">
                        <h3 class="accordion-header" id="faq8">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse8" aria-expanded="false" aria-controls="collapse8">
                                <?php echo e(lang('Can I automate the strategies?')); ?>

                            </button>
                        </h3>
                        <div id="collapse8" class="accordion-collapse collapse" aria-labelledby="faq8" data-bs-parent="#faqAccordion">
                            <div class="accordion-body">
                                <?php echo e(lang('Yes! Our strategies support TradingView alerts which can be connected to automation services. You can set up automated trading through webhooks to execute trades automatically based on the strategy signals.')); ?>

                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
<?php $__env->stopSection(); ?>

<?php $__env->startPush('styles_libs'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/aos/aos.min.css')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/swiper/swiper-bundle.min.css')); ?>">
<?php $__env->stopPush(); ?>

<?php $__env->startPush('scripts_libs'); ?>
    <script src="<?php echo e(asset('assets/vendor/libs/aos/aos.min.js')); ?>"></script>
    <script src="<?php echo e(asset('assets/vendor/libs/jquery/jquery.lazy.min.js')); ?>"></script>
    <script src="<?php echo e(asset('assets/vendor/libs/clipboard/clipboard.min.js')); ?>"></script>
    <script src="<?php echo e(asset('assets/vendor/libs/swiper/swiper-bundle.min.js')); ?>"></script>
<?php $__env->stopPush(); ?>

<?php $__env->startPush('scripts'); ?>
    
    <?php echo app('Illuminate\Foundation\Vite')('resources/js/user.js'); ?>
    <script>
        // Initialize script loading with server data
        initializeScriptLoading(
            <?php echo e($scripts->currentPage() ?? 1); ?>,
            <?php echo e($scripts->hasMorePages() ? 'true' : 'false'); ?>,
            '<?php echo e(route("home.load-more-scripts")); ?>'
        );
    </script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.front', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\home.blade.php ENDPATH**/ ?>