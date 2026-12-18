<?php
    // A prepared intent is still pending, even when no DEMO execution record exists.
    $canSubmitOpen = $manualCoinOpenEnabled && !$manualCoinPendingIntent;
    $pendingTarget = $manualCoinOpenTargets->firstWhere('id', $manualCoinPendingIntent?->manual_coin_target_id);
?>
<form id="botManualCoinOpenForm"
      data-intent-id="<?php echo e($manualCoinPendingIntent?->id); ?>"
      data-can-submit="<?php echo e($canSubmitOpen ? '1' : '0'); ?>"
      data-execute-url="<?php echo e(route('user.bots.manual-coin-trade-intents.demo-execute', [$bot, '__INTENT__'])); ?>"
      data-reconcile-url="<?php echo e(route('user.bots.manual-coin-trade-intents.demo-reconcile', [$bot, '__INTENT__'])); ?>"
      data-cancel-url="<?php echo e(route('user.bots.manual-coin-trade-intents.cancel', [$bot, '__INTENT__'])); ?>">
    <?php echo csrf_field(); ?>
    <label class="form-label" for="botManualCoinExchange">Exchange account</label>
    <select id="botManualCoinExchange" name="exchange_account_id" class="form-select mb-3" required <?php if($manualCoinPendingIntent): echo 'disabled'; endif; ?>>
        <option value="">Select an exchange account</option>
        <option value="all">All configured exchanges</option>
        <?php $__currentLoopData = $manualCoinOpenTargets->unique('exchange_api_key_id'); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $allocation): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <option value="<?php echo e($allocation->exchange_api_key_id); ?>" <?php if($pendingTarget && (int) $pendingTarget->exchange_api_key_id === (int) $allocation->exchange_api_key_id): echo 'selected'; endif; ?>>
                <?php echo e($allocation->exchangeApiKey?->exchange?->name); ?> · <?php echo e($allocation->exchangeApiKey?->name); ?> (#<?php echo e($allocation->exchange_api_key_id); ?>)
            </option>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </select>
    <fieldset class="mb-3">
        <legend class="form-label fs-6">Coins</legend>
        <label class="d-block mb-2"><input type="checkbox" data-open-select-all <?php if($manualCoinPendingIntent): echo 'disabled'; endif; ?>> Select all coins</label>
        <div class="row g-2 overflow-auto" style="max-height: 16rem" data-open-coins>
        <?php $__currentLoopData = $manualCoinOpenTargets; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $allocation): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <div class="col-12" data-open-coin-row data-account-id="<?php echo e($allocation->exchange_api_key_id); ?>" hidden>
                <label class="d-flex align-items-start gap-2">
                    <input type="checkbox" class="mt-1" name="allocation_ids[]" value="<?php echo e($allocation->id); ?>"
                           data-account-id="<?php echo e($allocation->exchange_api_key_id); ?>"
                           data-label="<?php echo e($allocation->symbol); ?> · <?php echo e($allocation->exchangeApiKey?->exchange?->name); ?> (#<?php echo e($allocation->exchange_api_key_id); ?>)"
                           data-request-id="<?php echo e($pendingTarget?->id === $allocation->id ? $manualCoinPendingIntent->idempotency_key : (string) \Illuminate\Support\Str::uuid()); ?>"
                           data-executable="<?php echo e(in_array((int) $allocation->exchange_api_key_id, $manualCoinDemoPolicy['account_ids'], true) ? '1' : '0'); ?>"
                           data-stage-url="<?php echo e(route('user.bots.manual-coin-trade-intents.stage', [$bot, $allocation])); ?>"
                           <?php if($pendingTarget?->id === $allocation->id): echo 'checked'; endif; ?>
                           <?php if($manualCoinPendingIntent || !$allocation->enabled || $allocation->exchangeApiKey?->is_live !== false): echo 'disabled'; endif; ?>>
                    <span><strong><?php echo e($allocation->symbol); ?></strong> · <?php echo e($allocation->exchangeApiKey?->exchange?->name); ?> (#<?php echo e($allocation->exchange_api_key_id); ?>)<br>
                        <small class="bot-muted"><?php echo e($allocation->margin_amount); ?> USDT · <?php echo e($allocation->leverage); ?>×<?php if(!$allocation->enabled || $allocation->exchangeApiKey?->is_live !== false): ?> · Unavailable for DEMO trading <?php endif; ?></small>
                    </span>
                </label>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
        <p class="bot-muted small mt-2 mb-0" data-open-selection aria-live="polite">Choose an exchange account to see its coins.</p>
    </fieldset>
    <label class="form-label" for="botManualCoinDirection">Direction</label>
    <select id="botManualCoinDirection" name="position_type" class="form-select mb-3" <?php if($manualCoinPendingIntent): echo 'disabled'; endif; ?>>
        <option value="long" <?php if($manualCoinPendingIntent?->position_type !== 'short'): echo 'selected'; endif; ?>>Long</option>
        <option value="short" <?php if($manualCoinPendingIntent?->position_type === 'short'): echo 'selected'; endif; ?>>Short</option>
    </select>
    <p class="bot-muted small">Each selected coin uses its saved margin and leverage. Trades run one at a time and pause if verification is needed. Completed trades remain open if a later trade stops. DEMO trading only.</p>
    <?php if($manualCoinOpenEnabled && $manualCoinOpenTargets->contains(fn ($allocation) => \App\Services\TradingBots\BotManualCoinCompatibilityService::supports($allocation))): ?>
        <p class="bot-muted small">Use <strong>Check Compatibility</strong> on the matching coin and account in <a href="<?php echo e(route('user.bots.manual-coins.index', $bot)); ?>">Multi-Coin Manager</a> to review exchange leverage and modes before opening a trade.</p>
    <?php endif; ?>
    <?php if(!$manualCoinOpenEnabled): ?>
        <p class="text-warning" role="status">Multi-Coin DEMO execution is not authorized for your user, or this bot is paused. Your administrator can enable trading under Trading Bots → Testing Access → Multi-Coin DEMO trading. Pending trades can still be checked.</p>
    <?php endif; ?>
    <?php if($manualCoinPendingIntent): ?>
        <p class="bot-muted small">Pending trade #<?php echo e($manualCoinPendingIntent->id); ?> · <?php echo e($manualCoinPendingIntent->action); ?> · <?php echo e($manualCoinPendingIntent->status); ?>. Resolve this trade before opening another.</p>
        <?php if(!$manualCoinPendingExecution): ?>
            <p class="text-warning small" role="status">No DEMO execution record is available for this pending trade. Reconciliation is unavailable. Do not resubmit; review the saved trade state first.</p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if($canSubmitOpen): ?>
        <label class="d-block mb-3"><input type="checkbox" name="authorize_demo_post" value="1" required> Authorize the selected DEMO trades</label>
    <?php endif; ?>
    <div data-open-result role="status" aria-live="polite" class="mb-3"></div>
    <div class="d-flex flex-wrap justify-content-end gap-2">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-open-cancel <?php if(!$manualCoinPendingIntent || $manualCoinPendingExecution || $manualCoinPendingIntent->status !== 'prepared'): ?> hidden <?php endif; ?>>Cancel unsubmitted trade</button>
        <button type="button" class="btn btn-outline-primary btn-sm" data-open-reconcile <?php if(!$manualCoinPendingExecution): ?> hidden <?php endif; ?>>Reconcile trade</button>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-open-stop hidden>Stop remaining trades</button>
        <button type="submit" class="btn btn-primary btn-sm" <?php if(!$canSubmitOpen): echo 'disabled'; endif; ?>>Open Position</button>
    </div>
</form>
<script>
(() => {
    const form = document.getElementById('botManualCoinOpenForm');
    if (!form) return;
    const exchange = form.elements.exchange_account_id;
    const coins = Array.from(form.querySelectorAll('[name="allocation_ids[]"]'));
    const rows = Array.from(form.querySelectorAll('[data-open-coin-row]'));
    const selectAll = form.querySelector('[data-open-select-all]');
    const selection = form.querySelector('[data-open-selection]');
    const direction = form.elements.position_type;
    const submit = form.querySelector('[type="submit"]');
    const reconcile = form.querySelector('[data-open-reconcile]');
    const cancel = form.querySelector('[data-open-cancel]');
    const stop = form.querySelector('[data-open-stop]');
    const output = form.querySelector('[data-open-result]');
    let intentId = form.dataset.intentId;
    let busy = false;
    let locked = Boolean(intentId);
    let allowSubmit = form.dataset.canSubmit === '1';
    let stopRequested = false;
    // shortcut: unstarted selections remain in this tab; persist batches before adding unattended resume.
    let queue = [];
    const completed = [];
    const selectedCoins = () => coins.filter(coin => coin.checked && !coin.closest('[data-open-coin-row]').hidden);
    function updateSelection() {
        const visible = coins.filter(coin => !coin.closest('[data-open-coin-row]').hidden && (!coin.disabled || coin.checked));
        const chosen = selectedCoins();
        selectAll.disabled = locked || visible.length === 0;
        selectAll.checked = visible.length > 0 && chosen.length === visible.length;
        selectAll.indeterminate = chosen.length > 0 && chosen.length < visible.length;
        const authorized = chosen.every(coin => coin.dataset.executable === '1');
        selection.textContent = !exchange.value ? 'Choose an exchange account to see its coins.'
            : chosen.length + ' coin/account allocation(s) selected.' + (!authorized ? ' Selected accounts are not enabled for DEMO execution.' : '');
        submit.disabled = busy || !allowSubmit || chosen.length === 0 || !authorized;
    }
    function updateScope() {
        rows.forEach(row => {
            row.hidden = !exchange.value || (exchange.value !== 'all' && row.dataset.accountId !== exchange.value);
            if (row.hidden && !locked) row.querySelector('input').checked = false;
        });
        updateSelection();
    }
    exchange.addEventListener('change', updateScope);
    coins.forEach(coin => coin.addEventListener('change', updateSelection));
    selectAll.addEventListener('change', () => {
        coins.forEach(coin => { if (!coin.disabled && !coin.closest('[data-open-coin-row]').hidden) coin.checked = selectAll.checked; });
        updateSelection();
    });
    const urlFor = operation => form.dataset[operation + 'Url'].replace('__INTENT__', intentId);
    async function request(url, payload, method = 'POST') {
        if (!url || new URL(url, location.href).origin !== location.origin) throw new Error('Trade destination is invalid.');
        const response = await fetch(url, { method, credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.elements._token.value },
            body: JSON.stringify(payload) });
        const result = await response.json();
        if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Trade request blocked.');
        return result;
    }
    const describe = message => { output.textContent = [...completed, message].join(' '); };
    function stopRemaining() {
        stopRequested = true;
        stop.hidden = true;
        describe('Remaining trades stopped. Check any pending trade before placing another order.');
    }
    stop.addEventListener('click', stopRemaining);
    form.closest('.modal')?.addEventListener('hide.bs.modal', () => { if (busy || queue.length) stopRemaining(); });
    function verified(result) {
        if (result.status === 'settled') {
            completed.push((queue[0]?.label || 'Pending trade') + ': fills verified.');
            if (queue.length) queue.shift();
            intentId = '';
            reconcile.hidden = true;
            return true;
        }
        if (result.status === 'rejected_or_canceled') {
            describe('Order ended without fills. Remaining selected trades were not submitted. Refresh before selecting another trade.');
            intentId = '';
            reconcile.hidden = true;
        } else {
            describe('Current trade is ' + result.status + '. Verified quantity: ' + result.accounted_quantity
                + '. Remaining selected trades have not been submitted. Reconcile this trade to check progress.');
        }
        return false;
    }
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy || submit.disabled || !form.reportValidity()) return;
        if (!queue.length) {
            queue = selectedCoins().map(coin => ({ label: coin.dataset.label,
                stageUrl: coin.dataset.stageUrl, requestId: coin.dataset.requestId }));
        }
        if (!queue.length || queue.length > 50) return;
        busy = true;
        locked = true;
        allowSubmit = false;
        submit.disabled = true;
        exchange.disabled = true;
        selectAll.disabled = true;
        coins.forEach(coin => { coin.disabled = true; });
        direction.disabled = true;
        cancel.hidden = true;
        stop.hidden = queue.length < 2;
        try {
            while (queue.length) {
                if (stopRequested || !form.elements.authorize_demo_post.checked) { stopRemaining(); return; }
                const item = queue[0];
                describe('Submitting ' + item.label + ' once…');
                if (!intentId) {
                    const staged = await request(item.stageUrl, { action: 'open_' + direction.value, idempotency_key: item.requestId });
                    if (!Number.isSafeInteger(staged.intent_id) || staged.intent_id < 1) throw new Error('Trade identity unavailable.');
                    intentId = String(staged.intent_id);
                }
                if (stopRequested || !form.elements.authorize_demo_post.checked) { stopRemaining(); return; }
                // Do not offer reconciliation for a staged-only intent that failed certification.
                // An unsuccessful/uncertain execute requires a page reload to inspect persisted state.
                await request(urlFor('execute'), { authorize_demo_post: form.elements.authorize_demo_post.checked });
                reconcile.hidden = false;
                if (!verified(await request(urlFor('reconcile'), {}))) return;
            }
            describe('All selected trades verified. Updating positions…');
            location.reload();
        } catch (error) {
            describe(error.message + ' Processing stopped. Reload to check for a pending trade before continuing.');
        } finally { busy = false; stop.hidden = true; }
    });
    reconcile.addEventListener('click', async () => {
        if (busy || !intentId) return;
        busy = true;
        reconcile.disabled = true;
        output.textContent = 'Checking exchange fills and position…';
        try {
            const result = await request(urlFor('reconcile'), {});
            if (verified(result)) {
                if (queue.length && !stopRequested) {
                    allowSubmit = true;
                    submit.textContent = 'Continue selected trades';
                    describe(queue.length + ' selected trade(s) remain unsubmitted. Use Continue selected trades to proceed.');
                } else { location.reload(); }
            }
        } catch (error) { output.textContent = error.message + ' No replacement order was submitted.'; }
        finally { busy = false; reconcile.disabled = false; updateSelection(); }
    });
    cancel.addEventListener('click', async () => {
        if (busy || !intentId) return;
        busy = true;
        cancel.disabled = true;
        submit.disabled = true;
        try {
            await request(urlFor('cancel'), {}, 'DELETE');
            location.reload();
        } catch (error) { output.textContent = error.message + ' Reload to check the saved trade.'; }
        finally { busy = false; cancel.disabled = false; }
    });
    updateScope();
})();
</script>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\partials\manual-coin-open-position.blade.php ENDPATH**/ ?>