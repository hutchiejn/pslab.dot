<h6>Position SL/TP</h6>
<p class="small">Native protection uses mark-price triggers for this position only. Authorization covers reconciliation, cancellation and replacement as its verified size changes. After a manual size change, maintain protection to restore it. An uncertain cancellation blocks replacement.</p>
<?php $__currentLoopData = $manualCoinPositions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $position): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
    <?php ($protection = $manualCoinProtections->get($position->id)); ?>
    <?php if($position->price_exit === null || $protection): ?>
    <form data-demo-action action="<?php echo e(route('user.bots.manual-coin-positions.protection', [$bot, $position])); ?>" class="d-flex flex-wrap gap-2 mb-3">
        <span class="align-self-center">#<?php echo e($position->id); ?> · <?php echo e($position->execution_symbol); ?> / Account #<?php echo e($position->execution_exchange_api_key_id); ?> · <?php echo e($protection?->status ?? 'Unprotected'); ?></span>
        <label>Stop loss<input class="form-control" name="stop_loss_price" inputmode="decimal" value="<?php echo e($protection?->stop_loss_price); ?>"></label>
        <label>Take profit<input class="form-control" name="take_profit_price" inputmode="decimal" value="<?php echo e($protection?->take_profit_price); ?>"></label>
        <label>Operation<select class="form-select" name="operation"><option value="sync">Reconcile / maintain</option><option value="configure">Configure / change</option><option value="disable">Cancel protection</option></select></label>
        <label class="align-self-center"><input type="checkbox" name="authorize_protection" value="1" required> Authorize DEMO protection lifecycle</label>
        <button class="btn btn-sm btn-outline-primary align-self-end" type="submit">Apply</button>
    </form>
    <?php endif; ?>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\partials\manual-coin-position-protection.blade.php ENDPATH**/ ?>