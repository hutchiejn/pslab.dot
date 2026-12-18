
<a href="<?php echo e(route('user.bots.manual-coins.index', $bot)); ?>"
   class="bot-panel mb-4 d-flex align-items-center justify-content-between gap-3 text-decoration-none p-3 pslab-mc-entry"
   aria-label="Open Manual Multi-Coin Manager" style="color:inherit;">
    <span class="d-flex align-items-center gap-3">
        <span class="d-inline-flex align-items-center justify-content-center rounded-3 flex-shrink-0"
              style="width:46px;height:46px;background:rgba(111,77,255,.14);color:#ac91ff;">
            <i class="fas fa-layer-group" aria-hidden="true"></i>
        </span>
        <span class="d-block">
            <strong class="d-block mb-1">Manual Multi-Coin Manager</strong>
            <span class="bot-panel-subtitle d-block mb-1">Manage allowed coins, exchanges, margin and leverage.</span>
            <small class="opacity-75"><?php echo e($manualCoinSummary['coins'] ?? 0); ?> coins · <?php echo e($manualCoinSummary['allocations'] ?? 0); ?> saved allocations · Setup only</small>
        </span>
    </span>
    <i class="fas fa-arrow-right flex-shrink-0" aria-hidden="true"></i>
</a>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\partials\manual-coin-summary-card.blade.php ENDPATH**/ ?>