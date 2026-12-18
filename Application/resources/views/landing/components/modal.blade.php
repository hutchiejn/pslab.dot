{{--
  Strategy Detail Modal Component
--}}

<div class="ldp-modal" 
     id="strategyModal" 
     role="dialog" 
     aria-labelledby="modalTitle" 
     aria-modal="true">
  
  {{-- Modal backdrop --}}
  <div class="ldp-modal-backdrop" 
       aria-hidden="true"
       data-modal-close></div>
  
  {{-- Modal content --}}
  <div class="ldp-modal-content ldp-glass" role="document">
    
    {{-- Close button --}}
    <button type="button" 
            class="ldp-modal-close" 
            data-modal-close
            aria-label="Close modal">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <line x1="18" y1="6" x2="6" y2="18"></line>
        <line x1="6" y1="6" x2="18" y2="18"></line>
      </svg>
    </button>
    
    {{-- Modal header --}}
    <div class="ldp-modal-header">
      <h2 id="modalTitle" class="h3 fw-semibold mb-3" data-modal-name>
        Strategy Details
      </h2>
      
      <div class="d-flex flex-wrap gap-2 mb-3" data-modal-tags>
        {{-- Timeframe and tags will be populated dynamically --}}
      </div>
    </div>
    
    {{-- Modal body --}}
    <div class="ldp-modal-body">
      
      {{-- Description --}}
      <div class="mb-4">
        <h3 class="h5 fw-semibold mb-2">About This Strategy</h3>
        <p class="ldp-muted" data-modal-description>
          Loading strategy details...
        </p>
      </div>
      
      {{-- Performance metrics --}}
      <div class="mb-4">
        <h3 class="h5 fw-semibold mb-3">Performance Metrics</h3>
        <div class="row g-3">
          <div class="col-md-4">
            <div class="ldp-kpi">
              <div class="ldp-kpi-label">Win Rate</div>
              <div class="ldp-kpi-value" data-modal-winrate>-</div>
              <div class="ldp-kpi-desc">Percentage of winning trades</div>
            </div>
          </div>
          
          <div class="col-md-4">
            <div class="ldp-kpi">
              <div class="ldp-kpi-label">Total Trades</div>
              <div class="ldp-kpi-value" data-modal-trades>-</div>
              <div class="ldp-kpi-desc">Historical trade count</div>
            </div>
          </div>
          
          <div class="col-md-4">
            <div class="ldp-kpi">
              <div class="ldp-kpi-label">Profit Factor</div>
              <div class="ldp-kpi-value" data-modal-profitfactor>-</div>
              <div class="ldp-kpi-desc">Gross profit / Gross loss</div>
            </div>
          </div>
        </div>
      </div>
      
      {{-- Plan information (will be populated dynamically if available) --}}
      <div class="mb-4" data-modal-plan style="display: none;">
        <h3 class="h5 fw-semibold mb-2">Access Plan</h3>
        <div class="ldp-glass p-3">
          <div class="d-flex justify-content-between align-items-center">
            <div>
              <div class="fw-semibold" data-modal-plan-name></div>
              <div class="ldp-muted small" data-modal-plan-description></div>
            </div>
            <div class="text-end">
              <div class="h5 mb-0" data-modal-plan-price></div>
            </div>
          </div>
        </div>
      </div>
      
      {{-- CTA button --}}
      <div class="d-grid">
        <a href="#" class="ldp-btn-gradient ldp-btn-gradient btn-lg" data-modal-cta data-modal-script-url data-auto-redirect>
          View Full Strategy Details
        </a>
      </div>
    </div>
  </div>
</div>

