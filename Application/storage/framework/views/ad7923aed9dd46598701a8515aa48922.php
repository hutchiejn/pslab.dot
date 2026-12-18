<!-- TradingView Username Check Modal -->
<div class="ldp-modal" id="tradingviewUsernameCheckModal" role="dialog" aria-labelledby="tradingviewUsernameCheckModalLabel" aria-modal="true">
    <!-- Modal backdrop -->
    <div class="ldp-modal-backdrop" aria-hidden="true"></div>
    
    <!-- Modal content -->
    <div class="ldp-modal-content ldp-glass" role="document" style="max-width: 500px;">
        <!-- Close button -->
        <button type="button" class="ldp-modal-close" data-modal-close aria-label="Close modal">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="18" y1="6" x2="6" y2="18"></line>
                <line x1="6" y1="6" x2="18" y2="18"></line>
            </svg>
        </button>
        
        <!-- Modal header -->
        <div class="ldp-modal-header text-center">
            <!-- Icon -->
            <div class="mb-3">
                <i class="fas fa-user-check fa-3x" style="color: #8B5CF6;"></i>
            </div>

            <!-- Title -->
            <h2 class="h4 fw-semibold mb-3" id="tradingviewUsernameCheckModalLabel">Setup Required</h2>
            
            <!-- Description -->
            <p class="text-muted mb-3" style="font-size: 0.9rem;">
                To use the TradingView username checker, follow these steps:
            </p>
        </div>
        
        <!-- Modal body -->
        <div class="ldp-modal-body">
            <!-- Setup Steps -->
            <div class="ldp-soft p-3 mb-3 text-start">
                <div class="d-flex align-items-start mb-3">
                    <div class="flex-shrink-0">
                        <div class="rounded-circle bg-primary d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                            <span class="fw-bold text-white" style="font-size: 0.875rem;">1</span>
                        </div>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <h6 class="fw-bold mb-1">Subscribe to a Plan</h6>
                        <p class="text-muted mb-0" style="font-size: 0.85rem;">Choose based on strategies you want.</p>
                    </div>
                </div>

                <div class="d-flex align-items-start mb-3">
                    <div class="flex-shrink-0">
                        <div class="rounded-circle bg-primary d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                            <span class="fw-bold text-white" style="font-size: 0.875rem;">2</span>
                        </div>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <h6 class="fw-bold mb-1">Submit TradingView Username</h6>
                        <p class="text-muted mb-0" style="font-size: 0.85rem;">We approve access only to your account.</p>
                    </div>
                </div>

                <div class="d-flex align-items-start">
                    <div class="flex-shrink-0">
                        <div class="rounded-circle bg-primary d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                            <span class="fw-bold text-white" style="font-size: 0.875rem;">3</span>
                        </div>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <h6 class="fw-bold mb-1">Get Approved</h6>
                        <p class="text-muted mb-0" style="font-size: 0.85rem;">Check your status anytime with this tool.</p>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="d-grid gap-2">
                <a href="<?php echo e(route('register')); ?>" class="btn ldp-btn-gradient">
                    <i class="fas fa-user-plus me-2"></i>Sign Up & Subscribe
                </a>
                <a href="<?php echo e(route('login')); ?>" class="btn ldp-btn-gradient-secondary">
                    <i class="fas fa-sign-in-alt me-2"></i>Already Have an Account? Log In
                </a>
            </div>
        </div>
    </div>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\components\tradingview-username-check-modal.blade.php ENDPATH**/ ?>