<header id="top" class="ldp-hero">
  <div class="container py-5">
    <div class="row g-4 align-items-center">
      <div class="col-lg-7">
        <!-- Badge line with key features -->
        <div class="ldp-badge-line mb-3">
          <span class="ldp-chip"><i class="fas fa-check" aria-hidden="true"></i> Close-confirmed signals</span>
          <span class="ldp-chip"><i class="fas fa-check" aria-hidden="true"></i> Strategy Tester ready</span>
          <span class="ldp-chip"><i class="fas fa-check" aria-hidden="true"></i> Automation-friendly alerts</span>
        </div>
        
        <!-- Main headline with gradient text -->
        <h1 class="display-5 ldp-hero-title">
          Discipline-first Pine Scripts for TradingView — built for <span class="ldp-gradient-text">real execution.</span>
        </h1>
        
        <!-- Subheadline -->
        <p class="ldp-hero-sub mt-3">
          Cleaner signals, fewer messy triggers, and webhook-ready alerts. Scripts engineered for consistency in live markets—not just screenshots.
        </p>
        
        <!-- CTA buttons -->
        <div class="d-flex flex-wrap gap-2 mt-4">
          <?php if($marketplaceAvailable): ?>
            <a href="<?php echo e(route('public-bots.index')); ?>" class="ldp-btn-gradient btn-lg">Browse Marketplace</a>
          <?php endif; ?>
          <a href="#why" class="ldp-btn-outline btn-lg">Why You Need It</a>
          <a href="#pricing" class="ldp-btn-outline btn-lg">See Pricing <i class="fas fa-arrow-right ms-2" aria-hidden="true"></i></a>
        </div>
        
        <!-- KPI cards -->
        <div class="row g-2 mt-4">
          <div class="col-md-4">
            <div class="ldp-kpi">
              <div class="ldp-kpi-label">Built for</div>
              <div class="ldp-kpi-value">Repeatable Trades</div>
              <div class="ldp-kpi-desc">Clear rules you can follow.</div>
            </div>
          </div>
          <div class="col-md-4">
            <div class="ldp-kpi">
              <div class="ldp-kpi-label">Designed for</div>
              <div class="ldp-kpi-value">Cleaner Signals</div>
              <div class="ldp-kpi-desc">Fewer triggers in messy zones.</div>
            </div>
          </div>
          <div class="col-md-4">
            <div class="ldp-kpi">
              <div class="ldp-kpi-label">Ready for</div>
              <div class="ldp-kpi-value">Automation</div>
              <div class="ldp-kpi-desc">Bot-ready alerts via webhooks.</div>
            </div>
          </div>
        </div>
      </div>
      
      <div class="col-lg-5">
        <!-- Benefits card -->
        <div class="ldp-glass ldp-benefit-panel p-4">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="ldp-benefit-title">What you get</div>
            <span class="ldp-tag">TradingView-ready</span>
          </div>
          <div class="ldp-divider my-3"></div>
          
          <!-- Benefit items with checkmarks -->
          <ul class="ldp-benefit-list">
            <li class="ldp-benefit-item">
              <span class="ldp-benefit-icon">✓</span>
              <span class="ldp-benefit-text">Non-repainting, close-confirmed signals</span>
            </li>
            <li class="ldp-benefit-item">
              <span class="ldp-benefit-icon">✓</span>
              <span class="ldp-benefit-text">Backtest-ready in Strategy Tester</span>
            </li>
            <li class="ldp-benefit-item">
              <span class="ldp-benefit-icon">✓</span>
              <span class="ldp-benefit-text">Cleaner triggers to reduce chop</span>
            </li>
            <li class="ldp-benefit-item">
              <span class="ldp-benefit-icon">✓</span>
              <span class="ldp-benefit-text">Clear entry, exit, and stop-loss rules</span>
            </li>
            <li class="ldp-benefit-item">
              <span class="ldp-benefit-icon">✓</span>
              <span class="ldp-benefit-text">Automation-ready webhook alerts</span>
            </li>
            <li class="ldp-benefit-item">
              <span class="ldp-benefit-icon">✓</span>
              <span class="ldp-benefit-text">Timeframe guidance included (per strategy)</span>
            </li>
            <li class="ldp-benefit-item">
              <span class="ldp-benefit-icon">✓</span>
              <span class="ldp-benefit-text">Quick-start guide + key metrics</span>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </div>
</header>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\partials\hero.blade.php ENDPATH**/ ?>