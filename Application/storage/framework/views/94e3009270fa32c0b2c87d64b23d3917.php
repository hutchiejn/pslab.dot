<section id="how" class="ldp-section ldp-how py-5">
  <div class="container">
    <!-- Section Header -->
    <div class="text-center mb-5">
      <h2 class="ldp-section-title">How It Works</h2>
      <p class="ldp-section-sub">Get started in three simple steps</p>
    </div>
    
    <!-- Process Steps -->
    <div class="ldp-process-steps">
      <!-- Step 1 -->
      <div class="ldp-process-step">
        <div class="ldp-process-step-inner ldp-glass p-4">
          <div class="ldp-process-number">
            <span class="ldp-process-icon">1</span>
          </div>
          <div class="ldp-process-content">
            <h3 class="h5 fw-semibold mb-2">Browse & Choose Your Strategy</h3>
            <p class="ldp-muted mb-0">
              Explore our curated collection of Pine Script strategies. Each one is backtested, 
              non-repainting, and designed for consistent execution. Filter by trading style, 
              timeframe, or risk profile to find your perfect match.
            </p>
          </div>
        </div>
        <div class="ldp-process-connector"></div>
      </div>
      
      <!-- Step 2 -->
      <div class="ldp-process-step">
        <div class="ldp-process-step-inner ldp-glass p-4">
          <div class="ldp-process-number">
            <span class="ldp-process-icon">2</span>
          </div>
          <div class="ldp-process-content">
            <h3 class="h5 fw-semibold mb-2">Subscribe & Get Access</h3>
            <p class="ldp-muted mb-0">
              Choose a plan that fits your needs. Get instant access to your selected strategies 
              with complete documentation, setup guides, and TradingView usernames. Cancel anytime, 
              no questions asked.
            </p>
          </div>
        </div>
        <div class="ldp-process-connector"></div>
      </div>
      
      <!-- Step 3 -->
      <div class="ldp-process-step">
        <div class="ldp-process-step-inner ldp-glass p-4">
          <div class="ldp-process-number">
            <span class="ldp-process-icon">3</span>
          </div>
          <div class="ldp-process-content">
            <h3 class="h5 fw-semibold mb-2">Add to TradingView & Execute</h3>
            <p class="ldp-muted mb-0">
              Add the strategy to your TradingView charts using the provided username. 
              Set up alerts for automation or follow signals manually. Execute with discipline 
              and track your results over time.
            </p>
          </div>
        </div>
      </div>
    </div>
    
    <!-- CTA Button -->
    <?php if($marketplaceAvailable): ?>
      <div class="text-center mt-5">
        <a href="<?php echo e(route('public-bots.index')); ?>" class="ldp-btn-gradient ldp-btn-gradient btn-lg">
          Browse Marketplace Now
        </a>
        <p class="ldp-muted mt-3 mb-0">
          <small>No credit card required to browse</small>
        </p>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\partials\how.blade.php ENDPATH**/ ?>