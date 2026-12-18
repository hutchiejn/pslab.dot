<!-- Subscription Required Modal -->
<div class="modal fade" id="subscriptionModal" tabindex="-1" aria-labelledby="subscriptionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ldp-glass">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-semibold" id="subscriptionModalLabel">Subscription Required</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="text-center mb-4">
                    <i class="fas fa-lock fa-3x text-primary mb-3"></i>
                    <p class="ldp-muted mb-0">
                        You need an active subscription to submit your TradingView username and access our strategies.
                    </p>
                </div>
                <div class="d-grid gap-2">
                    <a href="<?php echo e(route('pricing')); ?>" class="btn ldp-btn-gradient">
                        <i class="fas fa-crown me-2"></i>View Pricing Plans
                    </a>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\components\subscription-modal.blade.php ENDPATH**/ ?>