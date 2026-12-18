

<?php $__env->startSection('title', admin_lang('Manage Symbols')); ?>

<?php $__env->startSection('content'); ?>
    <div class="mb-4 d-flex justify-content-between align-items-center">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="<?php echo e(route('admin.dashboard')); ?>"><?php echo e(admin_lang('Dashboard')); ?></a></li>
                    <li class="breadcrumb-item active"><?php echo e(admin_lang('Symbols')); ?></li>
                </ol>
            </nav>
        </div>
        <div class="d-flex flex-wrap gap-2 justify-content-end">
            <form method="POST" action="<?php echo e(route('admin.trading-bots.symbols.collect')); ?>">
                <?php echo csrf_field(); ?>
                <button type="submit" class="btn btn-outline-primary">
                    <i class="fa fa-sync-alt me-1" aria-hidden="true"></i> <?php echo e(admin_lang('Collect Top Symbols')); ?>

                </button>
            </form>
            <a href="<?php echo e(route('admin.trading-bots.symbols.create')); ?>" class="btn btn-primary">
                <i class="fa fa-plus me-1"></i> <?php echo e(admin_lang('Create new symbol')); ?>

            </a>
        </div>
    </div>

    <div class="card custom-card mb-3">
        <div class="card-body">
            <form method="GET" action="<?php echo e(route('admin.trading-bots.symbols.index')); ?>" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label"><?php echo e(admin_lang('Search')); ?></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fa fa-search"></i></span>
                        <input type="text" name="search" class="form-control" value="<?php echo e(request('search')); ?>" placeholder="<?php echo e(admin_lang('Search name or symbol...')); ?>">
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label"><?php echo e(admin_lang('Exchange')); ?></label>
                    <select name="exchange_id" class="form-select">
                        <option value=""><?php echo e(admin_lang('All Exchanges')); ?></option>
                        <?php $__currentLoopData = $exchanges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $exchange): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($exchange->id); ?>" <?php echo e(request('exchange_id') == $exchange->id ? 'selected' : ''); ?>>
                                <?php echo e($exchange->displayLabel()); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button class="btn btn-primary me-2"><?php echo e(admin_lang('Filter')); ?></button>
                    <a href="<?php echo e(route('admin.trading-bots.symbols.index')); ?>" class="btn btn-secondary"><?php echo e(admin_lang('Reset')); ?></a>
                </div>
            </form>
        </div>
    </div>

    <div class="card custom-card">
        <div class="card-body">
            <div id="symbol-status-message" class="alert d-none" role="status" aria-live="polite"></div>
            <div class="symbol-scope-controls d-flex flex-wrap align-items-end gap-2 mb-2">
                <div>
                    <label class="form-label" for="symbol-selected-scope"><?php echo e(admin_lang('Selected symbol scope')); ?></label>
                    <select id="symbol-selected-scope" class="form-select">
                        <option value="exchange"><?php echo e(admin_lang('This exchange per record')); ?></option>
                        <option value="matching"><?php echo e(admin_lang('All exchanges in the same market')); ?></option>
                    </select>
                </div>
                <button type="button" class="btn btn-sm btn-outline-success" data-symbol-bulk="selected" data-enabled="true" disabled><?php echo e(admin_lang('Enable Selected')); ?></button>
                <button type="button" class="btn btn-sm btn-outline-danger" data-symbol-bulk="selected" data-enabled="false" disabled><?php echo e(admin_lang('Disable Selected')); ?></button>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <button type="button" class="btn btn-sm btn-outline-secondary" id="symbol-select-visible"><?php echo e(admin_lang('Select All Visible')); ?></button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="symbol-clear-selection" disabled><?php echo e(admin_lang('Clear Selection')); ?></button>
                <small class="text-muted" aria-live="polite"><span id="symbol-selected-count">0</span> <?php echo e(admin_lang('selected on this page')); ?></small>
            </div>
            <div class="symbol-scope-controls d-flex flex-wrap align-items-end gap-2 border-top pt-3 mb-2">
                <div>
                    <label class="form-label" for="symbol-all-scope"><?php echo e(admin_lang('All-symbol scope')); ?></label>
                    <select id="symbol-all-scope" class="form-select">
                        <option value="all"><?php echo e(admin_lang('All exchanges and markets')); ?></option>
                        <option value="futures"><?php echo e(admin_lang('All Futures exchanges')); ?></option>
                        <option value="spot"><?php echo e(admin_lang('All Spot exchanges')); ?></option>
                        <?php $__currentLoopData = $scopeExchanges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $exchange): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($exchange->id); ?>" <?php if((string) request('exchange_id') === (string) $exchange->id): echo 'selected'; endif; ?>><?php echo e($exchange->displayLabel()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <button type="button" class="btn btn-sm btn-outline-success" data-symbol-bulk="all" data-enabled="true"><?php echo e(admin_lang('Enable All Symbols')); ?></button>
                <button type="button" class="btn btn-sm btn-outline-danger" data-symbol-bulk="all" data-enabled="false"><?php echo e(admin_lang('Disable All Symbols')); ?></button>
            </div>
            <p class="small text-muted mb-3"><?php echo e(admin_lang('All-symbol actions cover the chosen scope across every page, regardless of the search filter.')); ?></p>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th scope="col"><?php echo e(admin_lang('Select')); ?></th>
                            <th class="text-center"><?php echo e(admin_lang('Ranking')); ?></th>
                            <th><?php echo e(admin_lang('Exchange')); ?></th>
                            <th><?php echo e(admin_lang('Market')); ?></th>
                            <th><?php echo e(admin_lang('Name')); ?></th>
                            <th><?php echo e(admin_lang('Symbol')); ?></th>
                            <th class="text-center"><?php echo e(admin_lang('Quantity Decimal')); ?></th>
                            <th class="text-center"><?php echo e(admin_lang('Quantity Minimum')); ?></th>
                            <th class="text-center"><?php echo e(admin_lang('Price Decimal')); ?></th>
                            <th class="text-center"><?php echo e(admin_lang('Status')); ?></th>
                            <th class="text-end"><?php echo e(admin_lang('Actions')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $symbols; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $symbol): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <tr data-symbol-id="<?php echo e($symbol->id); ?>">
                                <td><input type="checkbox" class="form-check-input js-symbol-select" value="<?php echo e($symbol->id); ?>"
                                    aria-label="<?php echo e(admin_lang('Select')); ?> <?php echo e($symbol->symbol ?: $symbol->name); ?> · <?php echo e($symbol->exchange->displayLabel()); ?>"></td>
                                <td class="text-center">
                                    <?php if($symbol->ranking): ?>
                                        <span class="badge bg-primary-transparent text-primary">#<?php echo e($symbol->ranking); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border"><?php echo e($symbol->exchange->displayLabel()); ?></span>
                                </td>
                                <td><?php echo e(ucfirst($symbol->exchange->marketType() ?? admin_lang('Unspecified'))); ?></td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <?php if($symbol->logo_url): ?>
                                            <img src="<?php echo e($symbol->logo_url); ?>" alt="<?php echo e($symbol->name); ?>" class="me-2 rounded-circle" width="24" height="24">
                                        <?php else: ?>
                                            <div class="me-2 rounded-circle bg-secondary d-flex align-items-center justify-content-center text-white" style="width: 24px; height: 24px; font-size: 10px;">
                                                <?php echo e(substr($symbol->name, 0, 1)); ?>

                                            </div>
                                        <?php endif; ?>
                                        <span class="fw-bold"><?php echo e($symbol->name); ?></span>
                                    </div>
                                </td>
                                <td><code><?php echo e($symbol->symbol); ?></code></td>
                                <td class="text-center"><?php echo e($symbol->quantity_decimal); ?></td>
                                <td class="text-center"><?php echo e((float)$symbol->quantity_min); ?></td>
                                <td class="text-center"><?php echo e($symbol->price_decimal); ?></td>
                                <td class="text-center">
                                    <div class="d-inline-flex align-items-center gap-2">
                                        <div class="form-check form-switch mb-0">
                                            <input type="checkbox" role="switch" class="form-check-input js-symbol-toggle" <?php if($symbol->is_enabled): echo 'checked'; endif; ?>
                                                data-enable="<?php echo e(route('admin.trading-bots.symbols.enable', $symbol)); ?>"
                                                data-disable="<?php echo e(route('admin.trading-bots.symbols.disable', $symbol)); ?>"
                                                aria-label="<?php echo e(admin_lang('Enable')); ?> <?php echo e($symbol->symbol ?: $symbol->name); ?> · <?php echo e($symbol->exchange->displayLabel()); ?>">
                                        </div>
                                        <span class="badge js-symbol-status <?php echo e($symbol->is_enabled ? 'bg-success-transparent text-success' : 'bg-danger-transparent text-danger'); ?>">
                                            <?php echo e($symbol->is_enabled ? admin_lang('Enabled') : admin_lang('Disabled')); ?>

                                        </span>
                                    </div>
                                </td>
                                <td class="text-end admin-symbol-actions">
                                    <div class="btn-group">
                                        <button type="button" class="btn btn-sm btn-light dropdown-toggle" data-bs-toggle="dropdown"
                                            aria-label="<?php echo e(admin_lang('Actions')); ?>" aria-expanded="false">
                                            <i class="fa fa-ellipsis-h text-muted" aria-hidden="true"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                            <li>
                                                <a class="dropdown-item" href="<?php echo e(route('admin.trading-bots.symbols.edit', $symbol->id)); ?>">
                                                    <i class="fa fa-edit me-2 text-primary" aria-hidden="true"></i> <?php echo e(admin_lang('Edit')); ?>

                                                </a>
                                            </li>
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <form action="<?php echo e(route('admin.trading-bots.symbols.destroy', $symbol->id)); ?>" method="POST" class="js-admin-symbol-action-form">
                                                    <?php echo csrf_field(); ?>
                                                    <?php echo method_field('DELETE'); ?>
                                                    <button type="button"
                                                        class="dropdown-item text-danger js-admin-symbol-action"
                                                        data-symbol-name="<?php echo e($symbol->name); ?>"
                                                        data-symbol-code="<?php echo e($symbol->symbol); ?>">
                                                        <i class="fa fa-trash me-2" aria-hidden="true"></i> <?php echo e(admin_lang('Delete')); ?>

                                                    </button>
                                                </form>
                                            </li>
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr>
                                <td colspan="11" class="text-center text-muted py-5">
                                    <div class="mb-3">
                                        <i class="fa fa-coins fa-3x opacity-25"></i>
                                    </div>
                                    <?php echo e(admin_lang('No symbols found')); ?>

                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="mt-4">
                <?php echo e($symbols->appends(request()->query())->links()); ?>

            </div>
        </div>
    </div>

    <div class="modal fade" id="adminSymbolActionConfirmModal" tabindex="-1" aria-labelledby="adminSymbolActionConfirmModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content p-4">
                <div class="modal-header p-0 mb-3 border-0">
                    <h1 class="modal-title fs-5" id="adminSymbolActionConfirmModalLabel"><?php echo e(admin_lang('Confirm Action')); ?></h1>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo e(admin_lang('Close')); ?>"></button>
                </div>
                <div class="modal-body p-0">
                    <p class="mb-2" id="adminSymbolActionConfirmModalBody"></p>
                    <p class="small text-muted mb-0" id="symbol-status-impact"></p>
                    <div class="text-danger small mt-2" id="symbol-status-modal-error" role="alert"></div>
                    <div class="row justify-content-center g-3 mt-3">
                        <div class="col-12 col-lg">
                            <button type="button" class="btn btn-secondary w-100" data-bs-dismiss="modal"><?php echo e(admin_lang('Cancel')); ?></button>
                        </div>
                        <div class="col-12 col-lg">
                            <button type="button" class="btn w-100" id="adminSymbolActionConfirmModalConfirmBtn"><?php echo e(admin_lang('Confirm')); ?></button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('styles'); ?>
    <style>
        .symbol-scope-controls .form-select {
            padding-inline-end: 2.25rem;
        }

        .symbol-scope-controls > .btn {
            padding-block: .375rem;
        }
    </style>
<?php $__env->stopPush(); ?>

<?php $__env->startPush('scripts'); ?>
    <script>
        (function () {
            document.querySelectorAll('.admin-symbol-actions .dropdown-toggle').forEach(toggle => {
                bootstrap.Dropdown.getOrCreateInstance(toggle, { popperConfig: { strategy: 'fixed' } });
            });

            const modalEl = document.getElementById('adminSymbolActionConfirmModal');
            const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            const titleEl = document.getElementById('adminSymbolActionConfirmModalLabel');
            const bodyEl = document.getElementById('adminSymbolActionConfirmModalBody');
            const confirmBtn = document.getElementById('adminSymbolActionConfirmModalConfirmBtn');
            const impact = document.getElementById('symbol-status-impact');
            const modalError = document.getElementById('symbol-status-modal-error');
            const message = document.getElementById('symbol-status-message');
            const selectVisible = document.getElementById('symbol-select-visible');
            const clearSelection = document.getElementById('symbol-clear-selection');
            const selectedCount = document.getElementById('symbol-selected-count');
            const selectedScope = document.getElementById('symbol-selected-scope');
            const allScope = document.getElementById('symbol-all-scope');
            const selections = [...document.querySelectorAll('.js-symbol-select')];
            const toggles = [...document.querySelectorAll('.js-symbol-toggle')];
            const bulkButtons = [...document.querySelectorAll('[data-symbol-bulk]')];
            const visibleIds = selections.map(input => input.value);
            const rows = new Map(toggles.map(toggle => [toggle.closest('tr').dataset.symbolId, toggle]));
            const statusUrl = <?php echo json_encode(route('admin.trading-bots.symbols.status'), 15, 512) ?>;
            const csrfToken = <?php echo json_encode(csrf_token(), 15, 512) ?>;
            const labels = {
                enabled: <?php echo json_encode(admin_lang('Enabled'), 15, 512) ?>,
                disabled: <?php echo json_encode(admin_lang('Disabled'), 15, 512) ?>,
                saving: <?php echo json_encode(admin_lang('Saving…'), 15, 512) ?>,
                confirm: <?php echo json_encode(admin_lang('Confirm'), 15, 512) ?>,
                delete: <?php echo json_encode(admin_lang('Delete Symbol'), 15, 512) ?>,
                deleteQuestion: <?php echo json_encode(admin_lang('Are you sure you want to delete this symbol?'), 15, 512) ?>,
                failed: <?php echo json_encode(admin_lang('The symbol status could not be saved. Please try again.'), 15, 512) ?>,
                count: <?php echo json_encode(admin_lang(':count symbol records will change.'), 15, 512) ?>,
                oneChange: <?php echo json_encode(admin_lang('1 symbol record will change.'), 15, 512) ?>,
                updated: <?php echo json_encode(admin_lang(':count symbol records updated.'), 15, 512) ?>,
                oneUpdated: <?php echo json_encode(admin_lang('1 symbol record updated.'), 15, 512) ?>,
                unchanged: <?php echo json_encode(admin_lang('The selected records already have the requested status.'), 15, 512) ?>,
                enableImpact: <?php echo json_encode(admin_lang('New entries and Scale-In can proceed when all other checks pass. Paused bots stay paused.'), 15, 512) ?>,
                disableImpact: <?php echo json_encode(admin_lang('New entries and Scale-In will be blocked. Existing positions can still close.'), 15, 512) ?>,
            };
            let busy = false;
            let confirmAction = null;
            let modalTrigger = null;

            function selectedIds() {
                return selections.filter(input => input.checked).map(input => input.value);
            }

            function refreshControls() {
                const count = selectedIds().length;
                selectedCount.textContent = count;
                selectVisible.disabled = busy || selections.length === 0 || count === selections.length;
                clearSelection.disabled = busy || count === 0;
                [...selections, ...toggles, selectedScope, allScope].forEach(control => control.disabled = busy);
                bulkButtons.forEach(button => button.disabled = busy || (button.dataset.symbolBulk === 'selected' && count === 0));
            }

            function notify(text, success) {
                message.className = success ? 'alert alert-success' : 'alert alert-danger';
                message.textContent = text;
            }

            async function post(url, payload = {}) {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken},
                    body: JSON.stringify(payload),
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok || !Number.isInteger(result.affected_count)) {
                    throw new Error(result.message || labels.failed);
                }
                return result;
            }

            function renderStatus(toggle, enabled) {
                toggle.checked = enabled;
                const status = toggle.closest('tr').querySelector('.js-symbol-status');
                status.textContent = enabled ? labels.enabled : labels.disabled;
                status.className = 'badge js-symbol-status ' + (enabled ? 'bg-success-transparent text-success' : 'bg-danger-transparent text-danger');
            }

            function applyResult(result) {
                Object.entries(result.states).forEach(([id, enabled]) => {
                    if (rows.has(id)) renderStatus(rows.get(id), enabled);
                });
                const count = result.affected_count;
                notify(count === 1 ? labels.oneUpdated : count ? labels.updated.replace(':count', count) : labels.unchanged, true);
            }

            function setBusy(value) {
                busy = value;
                refreshControls();
            }

            selectVisible.addEventListener('click', () => {
                selections.forEach(input => input.checked = true);
                refreshControls();
            });
            clearSelection.addEventListener('click', () => {
                selections.forEach(input => input.checked = false);
                refreshControls();
            });
            selections.forEach(input => input.addEventListener('change', refreshControls));

            toggles.forEach(toggle => toggle.addEventListener('change', async () => {
                const desired = toggle.checked;
                const status = toggle.closest('tr').querySelector('.js-symbol-status');
                status.textContent = labels.saving;
                setBusy(true);
                try {
                    applyResult(await post(desired ? toggle.dataset.enable : toggle.dataset.disable));
                } catch (error) {
                    renderStatus(toggle, !desired);
                    notify(error.message, false);
                } finally {
                    setBusy(false);
                    toggle.focus({preventScroll: true});
                }
            }));

            function showConfirmation(trigger, title, body, impactText, buttonClass, action) {
                modalTrigger = trigger;
                titleEl.textContent = title;
                bodyEl.textContent = body;
                impact.textContent = impactText;
                modalError.textContent = '';
                confirmBtn.textContent = labels.confirm;
                confirmBtn.className = 'btn w-100 ' + buttonClass;
                confirmBtn.disabled = false;
                confirmAction = action;
                modal.show();
            }

            modalEl.addEventListener('hidden.bs.modal', () => {
                modalTrigger?.focus({preventScroll: true});
            });

            bulkButtons.forEach(button => button.addEventListener('click', async () => {
                const scope = button.dataset.symbolBulk;
                const enabled = button.dataset.enabled === 'true';
                const scopeControl = scope === 'all' ? allScope : selectedScope;
                const byExchange = scope === 'all' && /^\d+$/.test(scopeControl.value);
                const payload = {scope, enabled, exchange_scope: byExchange ? 'exchange' : scopeControl.value};
                if (byExchange) payload.exchange_id = scopeControl.value;
                if (scope === 'selected') payload.ids = selectedIds();
                const scopeLabel = scopeControl.selectedOptions[0].textContent.trim();
                setBusy(true);
                try {
                    const preview = await post(statusUrl, {...payload, preview: true});
                    if (preview.affected_count === 0) {
                        notify(labels.unchanged, true);
                        return;
                    }
                    const countText = preview.affected_count === 1 ? labels.oneChange : labels.count.replace(':count', preview.affected_count);
                    showConfirmation(button, button.textContent.trim(), scopeLabel + ' · ' + countText,
                        enabled ? labels.enableImpact : labels.disableImpact, enabled ? 'btn-success' : 'btn-danger', async () => {
                            const confirmation = scope === 'all' ? {confirmed: true} : {};
                            applyResult(await post(statusUrl, {...payload, ...confirmation, expected_count: preview.affected_count, visible_ids: visibleIds}));
                            modal.hide();
                        });
                } catch (error) {
                    notify(error.message, false);
                } finally {
                    setBusy(false);
                }
            }));

            document.addEventListener('click', function (event) {
                const actionBtn = event.target.closest('.js-admin-symbol-action');
                if (!actionBtn || busy) return;
                const symbol = actionBtn.dataset.symbolCode || actionBtn.dataset.symbolName;
                const dropdown = actionBtn.closest('.btn-group').querySelector('[data-bs-toggle="dropdown"]');
                showConfirmation(dropdown, labels.delete, labels.deleteQuestion + ' ' + symbol, '', 'btn-danger', () => actionBtn.closest('form').submit());
            });

            confirmBtn.addEventListener('click', async () => {
                if (!confirmAction || busy) return;
                setBusy(true);
                confirmBtn.disabled = true;
                confirmBtn.textContent = labels.saving;
                modalError.textContent = '';
                try {
                    await confirmAction();
                } catch (error) {
                    modalError.textContent = error.message;
                    confirmBtn.disabled = false;
                    confirmBtn.textContent = labels.confirm;
                } finally {
                    setBusy(false);
                }
            });
            refreshControls();
        })();
    </script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\bots\symbols\index.blade.php ENDPATH**/ ?>