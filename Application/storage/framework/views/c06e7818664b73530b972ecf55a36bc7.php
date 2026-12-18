<section class="mt-4" aria-labelledby="manualCoinDemoTitle" data-manual-demo-workspace>
    <h5 id="manualCoinDemoTitle">DEMO trading</h5>
    <p><?php echo e($manualCoinDemoEnabled ? 'Operator access enabled. Every submission requires fresh exchange checks and your explicit authorization.' : 'New order submission is disabled. Existing orders can still be reconciled.'); ?> LIVE trading is disabled.</p>
    <p class="small">A submitted or acknowledged order is pending exchange reconciliation. A timeout can still have filled; use Reconcile and never submit a replacement.</p>
    <div data-manual-demo-result role="status" aria-live="polite"></div>
    <?php if($manualCoinDemoEnabled): ?>
    <form data-demo-stage class="d-flex flex-wrap gap-2 mb-3">
        <label>Allocation
            <select class="form-select" name="allocation_id" required>
                <?php $__currentLoopData = $manualCoinTargets; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $allocation): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php if($allocation->enabled && in_array((int) $allocation->exchange_api_key_id, $manualCoinDemoPolicy['account_ids'], true)): ?>
                    <option value="<?php echo e($allocation->id); ?>" data-stage-url="<?php echo e(route('user.bots.manual-coin-trade-intents.stage', [$bot, $allocation])); ?>"><?php echo e($allocation->symbol); ?> · <?php echo e($allocation->exchangeApiKey?->exchange?->name); ?> · Account #<?php echo e($allocation->exchange_api_key_id); ?></option>
                    <?php endif; ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
        </label>
        <label>Action<select class="form-select" name="action"><option value="open_long">OPEN Long</option><option value="open_short">OPEN Short</option><option value="scale_in">Scale-In</option><option value="close">CLOSE</option><option value="reverse">REVERSE: close first</option></select></label>
        <label>Existing position<select class="form-select" name="position_id"><option value="">None (OPEN)</option>
            <?php $__currentLoopData = $manualCoinPositions->whereNull('price_exit'); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $position): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <option value="<?php echo e($position->id); ?>">#<?php echo e($position->id); ?> · <?php echo e($position->execution_symbol); ?> · Account #<?php echo e($position->execution_exchange_api_key_id); ?> · <?php echo e($position->type); ?></option>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </select></label>
        <button class="btn btn-outline-primary align-self-end" type="submit">Stage for review</button>
    </form>
    <?php endif; ?>
    <div class="table-responsive"><table class="table"><thead><tr><th>Intent</th><th>Symbol / account</th><th>Action</th><th>Execution state</th><th>Actions</th></tr></thead><tbody>
    <?php $__empty_1 = true; $__currentLoopData = $manualCoinIntents; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $intent): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
        <?php ($execution = $manualCoinExecutions->get($intent->id)); ?>
        <tr><td>#<?php echo e($intent->id); ?></td><td><?php echo e($intent->symbol); ?> / #<?php echo e($intent->exchange_api_key_id); ?></td><td><?php echo e($intent->action); ?></td>
            <td><?php echo e($execution?->status ?? $intent->status); ?><?php if($execution): ?><br><small>Verified quantity: <?php echo e($execution->accounted_quantity); ?></small><?php endif; ?></td>
            <td>
                <?php if($intent->status === 'prepared' && $manualCoinDemoEnabled): ?>
                <form data-demo-action action="<?php echo e(route('user.bots.manual-coin-trade-intents.demo-execute', [$bot, $intent])); ?>">
                    <label class="d-block"><input type="checkbox" name="authorize_demo_post" value="1" required> Authorize this DEMO order</label>
                    <button class="btn btn-sm btn-warning" type="submit">Submit once to DEMO</button>
                </form>
                <form data-demo-action data-method="DELETE" action="<?php echo e(route('user.bots.manual-coin-trade-intents.cancel', [$bot, $intent])); ?>"><button class="btn btn-sm btn-outline-secondary" type="submit">Cancel unsubmitted intent</button></form>
                <?php elseif($execution): ?>
                <form data-demo-action action="<?php echo e(route('user.bots.manual-coin-trade-intents.demo-reconcile', [$bot, $intent])); ?>"><button class="btn btn-sm btn-outline-primary" type="submit">Reconcile</button></form>
                <?php endif; ?>
                <?php if($intent->action === 'reverse' && $execution && $manualCoinDemoEnabled): ?>
                <form data-demo-action action="<?php echo e(route('user.bots.manual-coin-trade-intents.demo-reversal-open', [$bot, $intent])); ?>">
                    <label class="d-block"><input type="checkbox" name="authorize_demo_post" value="1" required> Authorize opposite DEMO OPEN after verified flat</label>
                    <button class="btn btn-sm btn-warning" type="submit">Verify CLOSE and open opposite</button>
                </form>
                <?php endif; ?>
            </td></tr>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><tr><td colspan="5">No staged or submitted DEMO trades.</td></tr><?php endif; ?>
    </tbody></table></div>
    <h6>Verified positions and history</h6>
    <div class="table-responsive"><table class="table"><thead><tr><th>Position</th><th>Symbol / account</th><th>Direction</th><th>Remaining base quantity</th><th>Average entry</th><th>Exit</th><th>Realized P&amp;L incl. booked fees / funding (USDT)</th></tr></thead><tbody>
    <?php $__empty_1 = true; $__currentLoopData = $manualCoinPositions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $position): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
        <tr><td>#<?php echo e($position->id); ?></td><td><?php echo e($position->execution_symbol); ?> / #<?php echo e($position->execution_exchange_api_key_id); ?></td><td><?php echo e($position->type); ?></td><td><?php echo e($position->contracts); ?></td><td><?php echo e($position->price_entry); ?></td><td><?php echo e($position->price_exit ?? 'Open'); ?></td><td><?php echo e($position->pnl); ?><?php if($position->close_status === 'pending_sync'): ?> · funding pending reconciliation <?php endif; ?></td></tr>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><tr><td colspan="7">No authenticated fills booked.</td></tr><?php endif; ?>
    </tbody></table></div>
    <?php echo $__env->make('user.bots.partials.manual-coin-position-protection', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</section>
<script>
(() => {
    const root = document.querySelector('[data-manual-demo-workspace]');
    if (!root) return;
    const status = root.querySelector('[data-manual-demo-result]');
    const csrf = <?php echo json_encode(csrf_token(), 15, 512) ?>;
    root.querySelectorAll('form').forEach(form => form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('button[type=submit]');
        if (button.disabled || !form.reportValidity()) return;
        button.disabled = true;
        const payload = Object.fromEntries(new FormData(form));
        let url = form.action;
        if (form.matches('[data-demo-stage]')) {
            url = form.querySelector('[name=allocation_id]').selectedOptions[0]?.dataset.stageUrl;
            if (!url || !window.crypto?.randomUUID) { status.textContent = 'Secure request identity unavailable.'; button.disabled = false; return; }
            payload.idempotency_key = form.dataset.requestId ||= crypto.randomUUID();
            if (!payload.position_id) delete payload.position_id;
        }
        status.textContent = 'Processing. An exchange acknowledgement is not a verified fill…';
        try {
            const response = await fetch(url, { method: form.dataset.method || 'POST', credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(payload) });
            const result = await response.json();
            if (!response.ok) { status.textContent = result.message || 'Request blocked. Reconcile any submitted order before taking another action.'; return; }
            status.textContent = result.position_accounted === false ? 'Submitted once; awaiting authenticated reconciliation. No position booked from this acknowledgement.' : (result.status || 'Staged for review.') + '. Reloading…';
            window.location.reload();
        } catch (_) {
            status.textContent = 'Outcome unknown. Reload and reconcile the existing intent; do not submit a replacement.';
        } finally { button.disabled = false; }
    }));
})();
</script>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\partials\manual-coin-demo-lifecycle.blade.php ENDPATH**/ ?>