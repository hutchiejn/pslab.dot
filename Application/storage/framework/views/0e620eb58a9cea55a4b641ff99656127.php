
<section id="strategies" class="ldp-section py-5">
  <div class="container">
    
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3 mb-4">
      <div>
        <h2 class="ldp-section-title h2 mb-1">Explore strategies</h2>
        <p class="ldp-section-sub mb-0">Filter by style and workflow. Click a strategy to see details.</p>
        <div class="ldp-tiny mt-2" id="resultsCount" aria-live="polite">
          <?php echo e($strategies->count()); ?> <?php echo e($strategies->count() === 1 ? 'strategy' : 'strategies'); ?> found
        </div>
      </div>

      <div class="d-flex gap-2 align-items-center flex-wrap">
        <label for="searchInput" class="visually-hidden">Search strategies</label>
        <input 
          id="searchInput" 
          class="form-control form-control-lg ldp-search-input" 
          placeholder="Search (e.g., BTC, Mean Reversion, 4H)" 
          aria-label="Search strategies"
        />
        <button class="btn ldp-btn-outline ldp-btn-gradient btn-lg" id="clearFiltersBtn" type="button">Clear</button>
      </div>
    </div>

    
    <div class="d-flex flex-wrap gap-2 mb-4" id="chipRow" role="group" aria-label="Strategy filters">
      <button class="ldp-chip active" data-filter="all" type="button" role="button" tabindex="0" aria-pressed="true">
        All
      </button>
      <?php $__currentLoopData = $availableFilters; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $filter): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <button class="ldp-chip" data-filter="<?php echo e($filter['key']); ?>" type="button" role="button" tabindex="0" aria-pressed="false">
          <?php echo e($filter['label']); ?>

        </button>
      <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </div>

    
    <div class="row g-3" id="strategyGrid">
      <?php $__empty_1 = true; $__currentLoopData = $strategies; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $strategy): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
        <div class="col-md-6 col-lg-4 ldp-strategy-item" 
             data-tags="<?php echo e(implode(',', $strategy->filter_tags ?? [])); ?>"
             data-strategy-id="<?php echo e($strategy->id); ?>">
          <?php echo $__env->make('landing.components.strategy-card', ['script' => $strategy], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        </div>
      <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
        <div class="col-12">
          <div class="ldp-glass p-4 text-center">
            <h3 class="h5 fw-semibold mb-1">No strategies available</h3>
            <p class="ldp-section-sub mb-0">Check back soon for new strategies.</p>
          </div>
        </div>
      <?php endif; ?>
    </div>

    
    <?php if($marketplaceAvailable): ?>
      <div id="viewAllScriptsBtn" class="text-center mt-3 mb-5">
        <a href="<?php echo e(route('public-bots.index')); ?>" class="btn ldp-btn-gradient btn-lg px-5">
          View All Scripts <i class="fas fa-arrow-right ms-2"></i>
        </a>
      </div>
    <?php endif; ?>

    
    <div class="ldp-glass p-4 ldp-cta-border mt-5 pt-3">
      <div class="row align-items-center g-3">
        <div class="col-lg-9">
          <h3 class="h5 fw-semibold mb-2">Quality over quantity</h3>
          <p class="ldp-section-sub mb-0">
            Fewer signals by design. Cleaner execution, fewer false triggers, and <strong>webhook-ready alerts</strong> for streamlined workflows.
          </p>
        </div>
        <div class="col-lg-3 text-lg-end">
          <a href="#pricing" class="btn ldp-btn-gradient btn-lg px-4">See Plans</a>
        </div>
      </div>
    </div>

    
    <div id="emptyState" class="row" style="display: none;">
      <div class="col-12">
        <div class="ldp-glass p-4 text-center">
          <h3 class="h5 fw-semibold mb-1">No strategies match your filters</h3>
          <p class="ldp-section-sub mb-3">Try removing a filter, shortening your search, or resetting to "All".</p>
          <button class="btn ldp-btn-gradient" type="button" id="resetInlineBtn">Reset filters</button>
        </div>
      </div>
    </div>
  </div>
</section>


<section id="why" class="ldp-section py-5">
  <div class="container">
    <div class="row g-3">
      
      <div class="col-lg-6">
        <div class="ldp-glass p-4 h-100">
          <h2 class="ldp-section-title h3 mb-2">Why traders actually need this</h2>
          <p class="ldp-section-sub">
            Most traders don't struggle because they lack indicators. They struggle because execution isn't repeatable—rules change, emotions take over, and "perfect backtests" don't translate live.
          </p>

          <div class="row g-2 mt-3">
            <div class="col-md-6">
              <div class="ldp-kpi">
                <div class="ldp-kpi-label">Problem</div>
                <div class="ldp-kpi-value">Repainting & hindsight bias</div>
                <div class="ldp-tiny mt-1">Signals that "look perfect later" break trust.</div>
              </div>
            </div>
            <div class="col-md-6">
              <div class="ldp-kpi">
                <div class="ldp-kpi-label">Problem</div>
                <div class="ldp-kpi-value">Too many settings</div>
                <div class="ldp-tiny mt-1">Over-optimization fits the past, then falls apart live.</div>
              </div>
            </div>
            <div class="col-md-6">
              <div class="ldp-kpi">
                <div class="ldp-kpi-label">Problem</div>
                <div class="ldp-kpi-value">No repeatable checklist</div>
                <div class="ldp-tiny mt-1">Without a process, every trade becomes a new decision.</div>
              </div>
            </div>
            <div class="col-md-6">
              <div class="ldp-kpi">
                <div class="ldp-kpi-label">Problem</div>
                <div class="ldp-kpi-value">Unclear rules</div>
                <div class="ldp-tiny mt-1">If you can't define entry/exit/risk, you can't execute consistently.</div>
              </div>
            </div>
          </div>

          <div class="ldp-divider my-4"></div>
          <div class="d-flex flex-wrap gap-2">
            <span class="ldp-chip">Rules-first logic</span>
            <span class="ldp-chip">Close-confirmed signals</span>
            <span class="ldp-chip">Strategy Tester–ready</span>
            <span class="ldp-chip">Cleaner triggers</span>
            <span class="ldp-chip">Webhook-ready alerts</span>
          </div>
        </div>
      </div>

      
      <div class="col-lg-6">
        <div class="ldp-glass p-4 h-100">
          <h2 class="ldp-section-title h3 mb-2">What <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> does differently</h2>
          <p class="ldp-section-sub">
            We replace "trust me bro" marketing with <b>proof-of-process</b>: close-confirmed logic, Strategy Tester transparency, and webhook-ready alerts when you choose to use them.
          </p>

          <div class="ldp-soft p-3 mt-3">
            <div class="fw-semibold mb-1">Before → After</div>
            <div class="row g-2">
              <div class="col-md-6">
                <div class="p-3 ldp-soft h-100">
                  <div class="fw-semibold" style="color:var(--ldp-error)">Before</div>
                  <ul class="ldp-tiny mb-0 mt-2">
                    <li>Chasing random signals</li>
                    <li>Changing settings weekly</li>
                    <li>Overtrading chop</li>
                    <li>No consistent checklist</li>
                  </ul>
                </div>
              </div>
              <div class="col-md-6">
                <div class="p-3 ldp-soft h-100">
                  <div class="fw-semibold" style="color:var(--ldp-success)">After</div>
                  <ul class="ldp-tiny mb-0 mt-2">
                    <li>Rules-based entries & exits</li>
                    <li>Fewer, cleaner conditions</li>
                    <li>Consistent checklist per trade</li>
                    <li>Webhook-ready alerts</li>
                  </ul>
                </div>
              </div>
            </div>
          </div>

          <div class="ldp-divider my-4"></div>
          <div class="d-flex flex-column gap-3">
            <div class="d-flex gap-3">
              <span class="ldp-chip ldp-chip-success">✓</span>
              <div>
                <div class="fw-semibold">Close-confirmed signal design</div>
                <div class="ldp-tiny">Reduce "looks perfect on history" behavior.</div>
              </div>
            </div>
            <div class="d-flex gap-3">
              <span class="ldp-chip ldp-chip-warning">✓</span>
              <div>
                <div class="fw-semibold">Strategy Tester transparency</div>
                <div class="ldp-tiny">Backtest, understand frequency, and validate behavior.</div>
              </div>
            </div>
            <div class="d-flex gap-3">
              <span class="ldp-chip ldp-chip-info">✓</span>
              <div>
                <div class="fw-semibold">Webhook-ready alert templates</div>
                <div class="ldp-tiny">Manual execution first—workflow-ready when you choose.</div>
              </div>
            </div>
          </div>

          <div class="mt-4">
            <a class="btn ldp-btn-gradient ldp-btn-gradient btn-lg px-4" href="#how">See how it works</a>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>


<section id="how" class="ldp-section py-5">
  <div class="container">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3 mb-4">
      <div>
        <h2 class="ldp-section-title h2 mb-1">Setup in minutes</h2>
        <p class="ldp-section-sub mb-0">Subscribe → submit TradingView username → approval → add script + alerts.</p>
      </div>
    </div>

    <div class="row g-3">
      <div class="col-md-6 col-lg-3">
        <div class="ldp-glass p-4 h-100">
          <div class="ldp-chip mb-3">Step 1</div>
          <h3 class="h5 fw-semibold">Subscribe to a plan</h3>
          <p class="ldp-tiny mb-0">Choose a plan based on how many strategies you want access to.</p>
        </div>
      </div>

      <div class="col-md-6 col-lg-3">
        <div class="ldp-glass p-4 h-100">
          <div class="ldp-chip mb-3">Step 2</div>
          <h3 class="h5 fw-semibold">Enter your TradingView username</h3>
          <p class="ldp-tiny mb-0">We use it to grant access to invite-only scripts included in your plan.</p>
        </div>
      </div>

      <div class="col-md-6 col-lg-3">
        <div class="ldp-glass p-4 h-100">
          <div class="ldp-chip mb-3">Step 3</div>
          <h3 class="h5 fw-semibold">Admin approval → access granted</h3>
          <p class="ldp-tiny mb-0">Your request is reviewed, then your plan's strategies are enabled for your username.</p>
        </div>
      </div>

      <div class="col-md-6 col-lg-3">
        <div class="ldp-glass p-4 h-100">
          <div class="ldp-chip mb-3">Step 4</div>
          <h3 class="h5 fw-semibold">Add on TradingView + set alerts</h3>
          <p class="ldp-tiny mb-0">Add the strategy to your chart, then create alerts for manual trading or webhook automation.</p>
        </div>
      </div>
    </div>

    
    <div class="ldp-glass p-4 mt-4">
      <div class="row g-3 align-items-center">
        <div class="col-lg-7">
          <div class="d-flex align-items-center gap-2 mb-2">
            <span class="ldp-chip active">Access flow</span>
            <span class="ldp-tag mono">Invite-only scripts</span>
          </div>
          <div class="fw-semibold mb-1">Activate TradingView access (after checkout)</div>
          <div class="ldp-tiny">
            After you subscribe, submit your <b>TradingView username</b>. Once approved, you'll be able to open and add the strategies included in your plan.
            Then you can set alerts and route them to your webhook automation workflow.
          </div>
        </div>

        <div class="col-lg-5">
          <div class="ldp-soft p-3">
            <div class="d-flex justify-content-between align-items-center">
              <div class="ldp-tiny">Status</div>
              <span class="ldp-chip ldp-chip-secondary" id="tvStatusChip">Not submitted</span>
            </div>
            <div class="ldp-divider my-3"></div>

            <label class="form-label ldp-tiny mb-1" for="tvUsername">TradingView username</label>
            <div class="input-group">
              <input 
                id="tvUsername" 
                class="form-control ldp-input" 
                placeholder="e.g., your-tradingview-name" 
                autocomplete="off"
                aria-label="TradingView username"
                aria-describedby="tvUsernameHelp" />
              <button class="btn ldp-btn-gradient" id="tvReqBtn" type="button" aria-label="Check username status">
                Submit
              </button>
            </div>

            <div class="ldp-tiny mt-2 ldp-disclaimer" id="tvUsernameHelp">
              <?php if(auth()->guard()->check()): ?>
                <?php if(auth()->user()->isSubscribed() && auth()->user()->subscription->isActive()): ?>
                  Enter your username to check its approval status.
                <?php else: ?>
                  Subscribe to a plan to submit your TradingView username and get access.
                <?php endif; ?>
              <?php else: ?>
                Login and subscribe to submit your TradingView username.
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>

      <?php echo $__env->make('partials.approval-timeline', [
        'timeline' => $approvalTimeline ?? null,
        'compact' => true,
        'title' => 'Approval timeline'
      ], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    </div>

    
    <div class="ldp-soft p-4 mt-4">
      <div class="row g-3 align-items-center">
        <div class="col-lg-8">
          <div class="fw-semibold mb-1">Automation note (important)</div>
          <div class="ldp-tiny">
            Automation doesn't remove risk—<b>it removes inconsistency</b>. Always use proper sizing, stops, and testing.
          </div>
        </div>
        <div class="col-lg-4 text-lg-end">
          <button class="btn ldp-btn-outline ldp-btn-gradient" id="copyAlertBtn" type="button">
            Copy sample alert payload
          </button>
        </div>
      </div>

      <pre class="mt-3 mb-0 p-3 ldp-soft ldp-mono ldp-pre-wrap" id="alertPayload">{
  "symbol": "{{ticker}}",
  "message": "{{strategy.order.alert_message}}",
  "side": "{{strategy.order.action}}",
  "webhook_id": "YOUR_WEBHOOK_ID_HERE"
}</pre>
    </div>
  </div>
</section>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\partials\strategies.blade.php ENDPATH**/ ?>