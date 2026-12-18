<!-- Username Not Found Modal -->
<div class="modal fade" id="usernameNotFoundModal" tabindex="-1" aria-labelledby="usernameNotFoundModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ldp-glass">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-semibold" id="usernameNotFoundModalLabel">
                    <i class="fas fa-search me-2"></i>Username Not Found
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="text-center mb-4">
                    <i class="fas fa-user-slash fa-3x text-warning mb-3"></i>
                    <h6 class="fw-semibold mb-2">No Username Submitted Yet</h6>
                    <p class="ldp-muted mb-0">
                        We couldn't find this TradingView username in our system. You need to submit your username from your dashboard first.
                    </p>
                </div>
                
                <div class="ldp-soft p-3 mb-3">
                    <h6 class="fw-semibold mb-2 small">How to submit your username:</h6>
                    <ol class="ldp-tiny mb-0 ps-3">
                        <li class="mb-2">Go to your dashboard</li>
                        <li class="mb-2">Navigate to "Request Access" section</li>
                        <li class="mb-2">Click "Add TradingView Username"</li>
                        <li>Enter your username and submit for approval</li>
                    </ol>
                </div>

                <div class="alert alert-info mb-0" role="alert">
                    <i class="fas fa-info-circle me-2"></i>
                    <span class="ldp-tiny">Once submitted, your username will be reviewed by our team and you'll be notified of the approval status.</span>
                </div>
            </div>
            <div class="modal-footer border-0">
                <a href="<?php echo e(route('user.settings.access')); ?>" class="btn ldp-btn-gradient">
                    <i class="fas fa-plus me-2"></i>Submit Username
                </a>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\components\username-not-found-modal.blade.php ENDPATH**/ ?>