<!-- Username Status Modal -->
<div class="modal fade" id="usernameStatusModal" tabindex="-1" aria-labelledby="usernameStatusModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ldp-glass">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-semibold" id="usernameStatusModalLabel">
                    <i class="fas fa-user-check me-2"></i>TradingView Username Status
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <!-- User Info Section -->
                <div class="ldp-soft p-3 mb-3">
                    <div class="d-flex align-items-center mb-3">
                        <div class="flex-shrink-0">
                            <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                                <i class="fas fa-user text-primary fa-lg"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <div class="fw-semibold" id="modalUserName">Loading...</div>
                            <div class="ldp-tiny text-muted" id="modalUserEmail">Loading...</div>
                        </div>
                    </div>
                </div>

                <!-- Username Details Section -->
                <div class="ldp-soft p-3">
                    <h6 class="fw-semibold mb-3">Username Details</h6>
                    
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom border-secondary border-opacity-10">
                        <span class="ldp-tiny text-muted">TradingView Username</span>
                        <span class="fw-semibold" id="modalUsername">-</span>
                    </div>
                    
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom border-secondary border-opacity-10">
                        <span class="ldp-tiny text-muted">Status</span>
                        <span class="ldp-chip" id="modalStatus">-</span>
                    </div>
                    
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom border-secondary border-opacity-10">
                        <span class="ldp-tiny text-muted">Submitted On</span>
                        <span class="ldp-tiny" id="modalSubmittedDate">-</span>
                    </div>
                    
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="ldp-tiny text-muted">Subscription Plan</span>
                        <span class="ldp-tiny" id="modalPlan">-</span>
                    </div>
                </div>

                <!-- Status Message -->
                <div class="alert mt-3 mb-0" id="modalStatusMessage" role="alert">
                    <i class="fas fa-info-circle me-2"></i>
                    <span id="modalStatusText">Loading status information...</span>
                </div>
            </div>
            <div class="modal-footer border-0">
                <a href="<?php echo e(route('user.settings.access')); ?>" class="btn ldp-btn-gradient">
                    <i class="fas fa-cog me-2"></i>Manage Access
                </a>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\components\username-status-modal.blade.php ENDPATH**/ ?>