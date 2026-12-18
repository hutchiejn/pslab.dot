

<div class="access-status-badge-wrapper"
     data-user-id="<?php echo e(auth()->check() ? auth()->id() : ''); ?>"
     data-initial-status="<?php echo e($accessStatus ?? 'not-submitted'); ?>"
     role="button"
     tabindex="0"
     aria-label="<?php echo e(__('TradingView access status: :status. Click to view details.', ['status' => $accessStatusText ?? __('Not Submitted')])); ?>"
     aria-expanded="false"
     aria-controls="access-status-panel"
     title="<?php echo e(__('TradingView Access: :status', ['status' => $accessStatusText ?? __('Not Submitted')])); ?>">
    <img src="<?php echo e(asset('images/icon-logo.svg')); ?>"
         alt="TradingView"
         class="tradingview-logo-icon"
         width="20"
         height="20">
    <span class="access-status-dot status-<?php echo e($accessStatus ?? 'not-submitted'); ?>"></span>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\components\access-status-badge.blade.php ENDPATH**/ ?>