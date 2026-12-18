<?php
    $settingsUrl = route('user.settings.index') ?? '#';
?>

<div id="access-status-panel"
     class="access-status-panel"
     role="dialog"
     aria-labelledby="access-panel-title"
     aria-modal="true"
     hidden>
    
    <!-- Panel Header -->
    <div class="panel-header">
        <h2 id="access-panel-title" class="panel-title"><?php echo e(__('Access Status')); ?></h2>
        <button type="button" 
                class="panel-close" 
                aria-label="<?php echo e(__('Close panel')); ?>">
            <i class="fas fa-times"></i>
        </button>
    </div>
    
    <!-- Panel Body -->
    <div class="panel-body">
        
        <!-- Loading State -->
        <div class="panel-loading" hidden>
            <div class="loading-spinner">
                <i class="fas fa-spinner fa-spin"></i>
            </div>
            <span class="loading-text"><?php echo e(__('Loading...')); ?></span>
        </div>
        
        <!-- Error State -->
        <div class="panel-error" hidden>
            <div class="error-icon">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <p class="error-message"></p>
            <button type="button" class="btn btn-primary retry-button">
                <?php echo e(__('Retry')); ?>

            </button>
        </div>
        
        <!-- Content Sections -->
        <div class="panel-content">
            
            <!-- Next Action Section -->
            <div class="next-action-section">
                <h3 class="section-title"><?php echo e(__('Next Step')); ?></h3>
                <div class="next-action-content">
                    <!-- Dynamic content will be inserted here by JavaScript -->
                </div>
            </div>
            
            <!-- Usernames Section -->
            <div class="usernames-section">
                <h3 class="section-title"><?php echo e(__('TradingView Usernames')); ?></h3>
                <div class="usernames-list">
                    <!-- Dynamic content will be inserted here by JavaScript -->
                </div>
            </div>
            
            <!-- Scripts Section -->
            <div class="scripts-section">
                <h3 class="section-title"><?php echo e(__('Script Access')); ?></h3>
                <div class="scripts-summary">
                    <!-- Dynamic content will be inserted here by JavaScript -->
                </div>
                <div class="scripts-list">
                    <!-- Dynamic content will be inserted here by JavaScript -->
                </div>
            </div>
            
        </div>
    </div>
    
    <!-- Panel Footer -->
    <div class="panel-footer">
        <a href="<?php echo e($settingsUrl); ?>" class="btn-link">
            <i class="fas fa-cog"></i>
            <?php echo e(__('View Full Access Settings')); ?>

        </a>
    </div>
    
    <!-- Screen Reader Announcements -->
    <div class="sr-only" aria-live="polite" aria-atomic="true" id="access-status-announcements"></div>
    
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\components\access-status-panel.blade.php ENDPATH**/ ?>