<!-- Script Access Modal -->
<div class="modal fade" id="scriptAccessModal" tabindex="-1" aria-labelledby="scriptAccessModalLabel" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-fullscreen-lg-down modal-xl">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-gradient-primary text-white border-0 py-1">
                <h5 class="modal-title" id="scriptAccessModalLabel">
                    <?php echo e(admin_lang('Manage Pine Script Access')); ?>

                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <!-- Loading State -->
                <div id="modalLoading" class="text-center py-5">
                    <div class="loading-container">
                        <div class="spinner-border text-primary mb-3" role="status" style="width: 3rem; height: 3rem;">
                            <span class="visually-hidden"><?php echo e(admin_lang('Loading...')); ?></span>
                        </div>
                        <h5 class="text-muted mb-2"><?php echo e(admin_lang('Loading Script Access Data')); ?></h5>
                        <p class="text-muted small"><?php echo e(admin_lang('Please wait while we fetch the user information and script permissions...')); ?></p>
                    </div>
                </div>

                <!-- Modal Content -->
                <div id="modalContent" style="display: none;">
                    <!-- User Information Section -->
                    <div class="user-info-section bg-light border-bottom">
                        <div class="container-fluid py-4">
                            <div class="row align-items-center">
                                <div class="col-auto">
                                    <div class="user-avatar-container position-relative">
                                        <img id="userAvatar" src="" alt="" class="rounded-circle border border-3 border-white shadow-sm" width="80" height="80">
                                        <div class="status-indicator position-absolute bottom-0 end-0">
                                            <span id="userStatusIndicator" class="badge rounded-pill"></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="user-basic-info">
                                        <h5 class="mb-1 fw-bold" id="userName"></h5>
                                        <p class="text-muted mb-2" id="userEmail"></p>
                                        <div class="user-badges">
                                            <span id="userStatus" class="badge me-2"></span>
                                            <span id="emailVerificationStatus" class="badge"></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <div class="user-meta text-end">
                                        <div class="mb-2">
                                            <small class="text-muted d-block"><?php echo e(admin_lang('User ID')); ?></small>
                                            <span id="userId" class="fw-bold text-primary">#</span>
                                        </div>
                                        <div>
                                            <small class="text-muted d-block"><?php echo e(admin_lang('Member Since')); ?></small>
                                            <span id="registrationDate" class="fw-medium"></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Subscription & TradingView Info Cards -->
                            <div class="row mt-4">
                                <div class="col-md-6">
                                    <div class="info-card bg-white rounded-3 p-3 shadow-sm h-100">
                                        <div class="mb-3">
                                            <h6 class="mb-0 fw-bold"><?php echo e(admin_lang('TradingView Account')); ?></h6>
                                        </div>
                                        <div class="info-details">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <span class="text-muted small"><?php echo e(admin_lang('Username')); ?>:</span>
                                                <span id="tvUsername" class="badge bg-primary"></span>
                                            </div>
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <span class="text-muted small"><?php echo e(admin_lang('Status')); ?>:</span>
                                                <span id="tvStatus" class="badge"></span>
                                            </div>
                                            <div class="d-flex justify-content-between align-items-center">
                                                <span class="text-muted small"><?php echo e(admin_lang('Request Date')); ?>:</span>
                                                <span id="requestDate" class="fw-medium small"></span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="info-card bg-white rounded-3 p-3 shadow-sm h-100">
                                        <div class="mb-3">
                                            <h6 class="mb-0 fw-bold"><?php echo e(admin_lang('Subscription Details')); ?></h6>
                                        </div>
                                        <div class="info-details">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <span class="text-muted small"><?php echo e(admin_lang('Plan')); ?>:</span>
                                                <span id="planName" class="badge bg-success"></span>
                                            </div>
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <span class="text-muted small"><?php echo e(admin_lang('Status')); ?>:</span>
                                                <span id="subscriptionStatus" class="badge"></span>
                                            </div>
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <span class="text-muted small"><?php echo e(admin_lang('Price')); ?>:</span>
                                                <span id="planPrice" class="fw-bold text-success"></span>
                                            </div>
                                            <div class="subscription-period mt-2 pt-2 border-top">
                                                <small class="text-muted d-block mb-1"><?php echo e(admin_lang('Subscription Period')); ?>:</small>
                                                <small id="subscriptionDates" class="text-muted"></small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Script Access Controls -->
                    <div class="script-access-section">
                        <div class="container-fluid py-4">
                            <!-- Section Header with Actions -->
                            <div class="section-header d-flex justify-content-between align-items-center mb-4">
                                <div class="section-title">
                                    <h5 class="mb-1 fw-bold">
                                        <?php echo e(admin_lang('Script Access Permissions')); ?>

                                    </h5>
                                    <p class="text-muted small mb-0"><?php echo e(admin_lang('Manage individual script access for this user')); ?></p>
                                </div>
                                <div class="bulk-actions">
                                    <button type="button" class="btn btn-success btn-sm me-2" id="grantAllBtn">
                                        <?php echo e(admin_lang('Grant All')); ?>

                                    </button>
                                    <button type="button" class="btn btn-outline-danger btn-sm" id="declineAllBtn">
                                        <?php echo e(admin_lang('Decline All')); ?>

                                    </button>
                                </div>
                            </div>
                        
                            <!-- Scripts Table Container -->
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 40%;"><?php echo e(admin_lang('Script Name')); ?></th>
                                            <th style="width: 15%;" class="text-center"><?php echo e(admin_lang('Type')); ?></th>
                                            <th style="width: 15%;" class="text-center"><?php echo e(admin_lang('Status')); ?></th>
                                            <th style="width: 30%;" class="text-center"><?php echo e(admin_lang('Actions')); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody id="scriptsList">
                                        <!-- Dynamic content populated via JavaScript -->
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                        <!-- No Scripts Message -->
                        <div id="noScriptsMessage" class="text-center py-5" style="display: none;">
                            <div class="empty-state">
                                <h4 class="text-muted mb-3"><?php echo e(admin_lang('No Scripts Available')); ?></h4>
                                <p class="text-muted mb-4"><?php echo e(admin_lang('This user\'s subscription plan does not include any Pine Scripts.')); ?></p>
                                <div class="empty-actions">
                                    <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">
                                        <?php echo e(admin_lang('Go Back')); ?>

                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- No Results Message -->
                        <div id="noResultsMessage" class="text-center py-5" style="display: none;">
                            <div class="empty-state">
                                <h4 class="text-muted mb-3"><?php echo e(admin_lang('No Scripts Found')); ?></h4>
                                <p class="text-muted mb-4"><?php echo e(admin_lang('No scripts match your current filters. Try adjusting your search criteria.')); ?></p>
                                <div class="empty-actions">
                                    <button type="button" class="btn btn-outline-secondary" id="resetSearchBtn">
                                        <?php echo e(admin_lang('Reset Search')); ?>

                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Error State -->
                <div id="modalError" class="text-center py-5" style="display: none;">
                    <div class="error-state">
                        <h4 class="text-danger mb-3"><?php echo e(admin_lang('Error Loading Data')); ?></h4>
                        <p class="text-muted mb-4" id="errorMessage"></p>
                        <div class="error-actions">
                            <button type="button" class="btn btn-primary me-3" id="retryBtn">
                                <?php echo e(admin_lang('Retry')); ?>

                            </button>
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                <?php echo e(admin_lang('Close')); ?>

                            </button>
                        </div>
                        
                        <!-- Connection Status Indicator -->
                        <div id="connectionStatus" class="mt-4" style="display: none;">
                            <div class="alert alert-warning d-inline-flex align-items-center">
                                <span><?php echo e(admin_lang('Checking connection...')); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light border-top-0 py-3">
                <div class="d-flex justify-content-between align-items-center w-100">
                    <div class="footer-info">
                        <small class="text-muted">
                            <?php echo e(admin_lang('Click Save to apply changes')); ?>

                        </small>
                    </div>
                    <div class="footer-actions">
                        <button type="button" class="btn btn-outline-secondary me-2" data-bs-dismiss="modal">
                            <?php echo e(admin_lang('Cancel')); ?>

                        </button>
                        <button type="button" class="btn btn-primary" id="saveAccessBtn">
                            <i class="fas fa-save me-2"></i><?php echo e(admin_lang('Save Changes')); ?>

                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\tradingview\partials\script-access-modal.blade.php ENDPATH**/ ?>