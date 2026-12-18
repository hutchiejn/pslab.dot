<?php $__env->startSection('title', 'DEMO Coin Copy - ' . $bot->name); ?>
<?php $__env->startSection('back', route('user.bots.show', $bot)); ?>
<?php $__env->startSection('content'); ?>
<div class="bot-ui" data-coin-copy>
    <h4>DEMO coin-matched Copy Trading</h4>
    <p><?php echo e($bot->name); ?> · <?php echo e($bot->symbol); ?> · <?php echo e($bot->exchangeApiKey?->exchange?->name); ?> · Account #<?php echo e($bot->exchange_api_key_id); ?></p>
    <p>Authorization: <?php echo e($grant?->enabled ? 'Enabled' : 'Disabled'); ?>. Only authenticated settled parent trades can create follower deliveries. Each follower uses its own allocation and exchange fills. LIVE is disabled.</p>
    <div role="status" aria-live="polite" data-copy-status></div>
    <form action="<?php echo e(route('user.bots.manual-coin-copy.update', $bot)); ?>" class="d-flex flex-wrap gap-3 mb-4">
        <label>Margin per OPEN / Scale-In (USDT)<input class="form-control" inputmode="decimal" name="margin_amount" value="<?php echo e($allocation?->margin_amount ?? $copier->initial_margin); ?>"></label>
        <label>Leverage<input class="form-control" type="number" name="leverage" min="1" max="125" value="<?php echo e($allocation?->leverage ?? $bot->leverage); ?>"></label>
        <label>Operation<select class="form-select" name="operation"><option value="configure">Authorize / change allocation</option><option value="disable">Disable new copied orders</option></select></label>
        <label><input type="checkbox" name="cross_exchange_authorized" value="1" <?php if($grant?->cross_exchange_authorized): echo 'checked'; endif; ?>> Permit cross-exchange copying (parent permission is also required)</label>
        <label><input type="checkbox" name="authorize_demo_copy" value="1" required> Authorize automatic DEMO OPEN, Scale-In and position-specific CLOSE from verified parent trades, including the separate legs of reversal</label>
        <button class="btn btn-warning" type="submit">Apply authorization</button>
    </form>
    <p class="small">A pending or blocked delivery has no guaranteed fill. Process / reconcile uses the original order identity and never resends an uncertain order. Disable stops new submissions; reconcile existing orders afterward.</p>
    <div class="table-responsive"><table class="table"><thead><tr><th>Delivery</th><th>Action</th><th>State</th><th>Recovery</th></tr></thead><tbody>
    <?php $__empty_1 = true; $__currentLoopData = $deliveries; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $delivery): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
        <tr><td>#<?php echo e($delivery->id); ?></td><td><?php echo e($delivery->action); ?></td><td><?php echo e($delivery->status); ?> <?php if($delivery->failure_code): ?>· <?php echo e($delivery->failure_code); ?><?php endif; ?></td><td>
            <form action="<?php echo e(route('user.bots.manual-coin-copy.update', $bot)); ?>"><input type="hidden" name="operation" value="process"><input type="hidden" name="delivery_id" value="<?php echo e($delivery->id); ?>">
                <label><input type="checkbox" name="authorize_demo_copy" value="1" required> Authorize processing this delivery</label><button type="submit" class="btn btn-sm btn-outline-primary">Process / reconcile</button>
            </form></td></tr>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><tr><td colspan="4">No settled parent deliveries.</td></tr><?php endif; ?>
    </tbody></table></div>
    <h5>Independent follower positions</h5>
    <div class="table-responsive"><table class="table"><thead><tr><th>Position / symbol / account</th><th>Direction</th><th>Remaining quantity</th><th>Average entry</th><th>Exit</th><th>Realized P&amp;L incl. booked fees/funding (USDT)</th></tr></thead><tbody>
    <?php $__empty_1 = true; $__currentLoopData = $positions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $position): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><tr><td>#<?php echo e($position->id); ?> · <?php echo e($position->execution_symbol); ?> / #<?php echo e($position->execution_exchange_api_key_id); ?></td><td><?php echo e($position->type); ?></td><td><?php echo e($position->contracts); ?></td><td><?php echo e($position->price_entry); ?></td><td><?php echo e($position->price_exit ?? 'Open'); ?></td><td><?php echo e($position->pnl); ?></td></tr>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><tr><td colspan="6">No authenticated follower fills.</td></tr><?php endif; ?>
    </tbody></table></div>
    <h5>Close your follower position</h5>
    <p class="small">An owner-authorized CLOSE reduces only your verified follower position. It works while copying is paused. Repeated requests reconcile the same order; an uncertain outcome must never be replaced.</p>
    <?php $__currentLoopData = $positions->whereNull('price_exit'); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $position): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
    <form action="<?php echo e(route('user.bots.manual-coin-copy.update', $bot)); ?>" data-owner-exit class="d-flex flex-wrap gap-2 mb-3">
        <input type="hidden" name="operation" value="close_position"><input type="hidden" name="position_id" value="<?php echo e($position->id); ?>">
        <?php if($ownerExits->has($position->id)): ?><input type="hidden" name="idempotency_key" value="<?php echo e($ownerExits->get($position->id)->request_id); ?>"><?php endif; ?>
        <span>#<?php echo e($position->id); ?> · <?php echo e($position->execution_symbol); ?> / Account #<?php echo e($position->execution_exchange_api_key_id); ?></span>
        <label><input type="checkbox" name="authorize_demo_copy" value="1" required> Authorize one reduce-only DEMO CLOSE of this position</label>
        <button class="btn btn-sm btn-warning" type="submit">CLOSE / reconcile</button>
    </form>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    <?php echo $__env->make('user.bots.partials.manual-coin-position-protection', ['manualCoinPositions' => $positions, 'manualCoinProtections' => $protections], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</div>
<script>
(() => {
    const root = document.querySelector('[data-coin-copy]');
    const status = root.querySelector('[data-copy-status]');
    root.querySelectorAll('form').forEach(form => form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('button');
        if (button.disabled || !form.reportValidity()) return;
        button.disabled = true;
        status.textContent = 'Processing; an acknowledgement is not a verified fill…';
        try {
            const payload = Object.fromEntries(new FormData(form));
            if (form.matches('[data-owner-exit]')) {
                if (!payload.idempotency_key && !window.crypto?.randomUUID) throw new Error('Secure request identity unavailable.');
                payload.idempotency_key ||= form.dataset.requestId ||= crypto.randomUUID();
            }
            const response = await fetch(form.action, { method: 'POST', credentials: 'same-origin', headers: {
                'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': <?php echo json_encode(csrf_token(), 15, 512) ?>
            }, body: JSON.stringify(payload) });
            const result = await response.json();
            status.textContent = result.message || result.status || 'Request processed.';
            if (response.ok) window.location.reload();
        } catch (_) { status.textContent = 'Outcome unknown. Reconcile the existing delivery before taking another action.'; }
        finally { button.disabled = false; }
    }));
})();
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\manual-coin-copy.blade.php ENDPATH**/ ?>