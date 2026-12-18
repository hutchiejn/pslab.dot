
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

    <?php if(!isset($hideInteractiveElements) || !$hideInteractiveElements): ?>
    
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
    <?php endif; ?>
  </div>
</section>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\scripts\partials\setup-section.blade.php ENDPATH**/ ?>