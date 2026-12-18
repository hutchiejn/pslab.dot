

<?php $__env->startSection('title', admin_lang('Exchanges')); ?>

<?php $__env->startSection('content'); ?>
    <div class="card custom-card">
        <div class="card-header">
            <h6 class="card-title mb-0"><?php echo e(admin_lang('Exchanges')); ?></h6>
            <p class="text-muted small mb-0 mt-1">
                <?php echo e(admin_lang('Manage exchange display settings. Exchanges are added through code support and cannot be created here.')); ?>

            </p>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th><?php echo e(admin_lang('Logo')); ?></th>
                            <th><?php echo e(admin_lang('Name')); ?></th>
                            <th><?php echo e(admin_lang('Description')); ?></th>
                            <th><?php echo e(admin_lang('Development Stage')); ?></th>
                            <th><?php echo e(admin_lang('Status')); ?></th>
                            <th><?php echo e(admin_lang('Actions')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $exchanges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $exchange): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <tr>
                                <?php
                                    $exchangeSettingValues = $exchangeSettings[$exchange->id] ?? [];
                                    $developmentStageEnabled = (bool) ($exchangeSettingValues['development_stage_enabled'] ?? false);
                                ?>
                                <td>
                                    <?php if($exchange->logo_url): ?>
                                        <img src="<?php echo e($exchange->logo_url); ?>" alt="<?php echo e($exchange->name); ?>" style="width: 32px; height: 32px; object-fit: contain;">
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo e($exchange->name); ?></td>
                                <td class="text-muted small"><?php echo e($exchange->description ?: '-'); ?></td>
                                <td>
                                    <?php if($developmentStageEnabled): ?>
                                        <span class="badge bg-warning text-dark"><?php echo e(admin_lang('Enabled')); ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary"><?php echo e(admin_lang('Disabled')); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if($exchange->is_visible): ?>
                                        <span class="badge bg-success"><?php echo e(admin_lang('Enabled')); ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary"><?php echo e(admin_lang('Disabled')); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="btn-group">
                                        <button type="button" class="btn btn-sm btn-light dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                            <i class="fa fa-ellipsis-h text-muted"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                            <li>
                                                <a class="dropdown-item" href="<?php echo e(route('admin.exchanges.edit', $exchange)); ?>">
                                                    <i class="fa fa-edit me-2 text-primary"></i> <?php echo e(admin_lang('Edit')); ?>

                                                </a>
                                            </li>
                                            <li>
                                                <a class="dropdown-item" href="<?php echo e(route('admin.exchanges.settings', $exchange)); ?>">
                                                    <i class="fa fa-cog me-2 text-secondary"></i> <?php echo e(admin_lang('Manage')); ?>

                                                </a>
                                            </li>
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <?php if($exchange->is_visible): ?>
                                                    <form action="<?php echo e(route('admin.exchanges.disable', $exchange)); ?>" method="POST" class="js-admin-exchange-action-form">
                                                        <?php echo csrf_field(); ?>
                                                        <button
                                                            type="button"
                                                            class="dropdown-item text-warning js-admin-exchange-action"
                                                            data-action="disable"
                                                            data-exchange-name="<?php echo e($exchange->name); ?>">
                                                            <i class="fa fa-toggle-off me-2"></i> <?php echo e(admin_lang('Disable')); ?>

                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <form action="<?php echo e(route('admin.exchanges.enable', $exchange)); ?>" method="POST" class="js-admin-exchange-action-form">
                                                        <?php echo csrf_field(); ?>
                                                        <button
                                                            type="button"
                                                            class="dropdown-item text-success js-admin-exchange-action"
                                                            data-action="enable"
                                                            data-exchange-name="<?php echo e($exchange->name); ?>">
                                                            <i class="fa fa-toggle-on me-2"></i> <?php echo e(admin_lang('Enable')); ?>

                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </li>
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4"><?php echo e(admin_lang('No exchanges found')); ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php echo e($exchanges->links()); ?>

        </div>
    </div>

    <div class="modal fade" id="adminExchangeActionConfirmModal" tabindex="-1" aria-labelledby="adminExchangeActionConfirmModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content p-4">
                <div class="modal-header p-0 mb-3 border-0">
                    <h1 class="modal-title fs-5" id="adminExchangeActionConfirmModalLabel"><?php echo e(admin_lang('Confirm Action')); ?></h1>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo e(admin_lang('Close')); ?>"></button>
                </div>
                <div class="modal-body p-0">
                    <p class="mb-0" id="adminExchangeActionConfirmModalBody"></p>
                    <div class="row justify-content-center g-3 mt-3">
                        <div class="col-12 col-lg">
                            <button type="button" class="btn btn-secondary w-100" data-bs-dismiss="modal"><?php echo e(admin_lang('Cancel')); ?></button>
                        </div>
                        <div class="col-12 col-lg">
                            <button type="button" class="btn w-100" id="adminExchangeActionConfirmModalConfirmBtn"><?php echo e(admin_lang('Confirm')); ?></button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
    <script>
        (function () {
            let pendingForm = null;
            const modalEl = document.getElementById('adminExchangeActionConfirmModal');
            const titleEl = document.getElementById('adminExchangeActionConfirmModalLabel');
            const bodyEl = document.getElementById('adminExchangeActionConfirmModalBody');
            const confirmBtn = document.getElementById('adminExchangeActionConfirmModalConfirmBtn');

            if (!modalEl || !titleEl || !bodyEl || !confirmBtn) {
                return;
            }

            let modalInstance = null;
            const getModal = function () {
                if (window.bootstrap && window.bootstrap.Modal) {
                    modalInstance = modalInstance || new window.bootstrap.Modal(modalEl);
                    return modalInstance;
                }

                if (window.jQuery && window.jQuery(modalEl).modal) {
                    return {
                        show: function () { window.jQuery(modalEl).modal('show'); },
                        hide: function () { window.jQuery(modalEl).modal('hide'); },
                    };
                }

                return null;
            };

            const i18n = {
                enableTitle: <?php echo json_encode(admin_lang('Enable Exchange'), 15, 512) ?>,
                disableTitle: <?php echo json_encode(admin_lang('Disable Exchange'), 15, 512) ?>,
                enableQuestion: <?php echo json_encode(admin_lang('Are you sure you want to enable this exchange?'), 15, 512) ?>,
                disableQuestion: <?php echo json_encode(admin_lang('Are you sure you want to disable this exchange?'), 15, 512) ?>,
                enableLabel: <?php echo json_encode(admin_lang('Enable'), 15, 512) ?>,
                disableLabel: <?php echo json_encode(admin_lang('Disable'), 15, 512) ?>,
            };

            document.addEventListener('click', function (event) {
                const actionBtn = event.target.closest('.js-admin-exchange-action');

                if (!actionBtn) {
                    return;
                }

                const form = actionBtn.closest('form');

                if (!form) {
                    return;
                }

                pendingForm = form;
                confirmBtn.removeAttribute('disabled');

                const action = (actionBtn.getAttribute('data-action') || '').toLowerCase();
                const exchangeName = actionBtn.getAttribute('data-exchange-name') || '';

                titleEl.textContent = i18n[action + 'Title'] || <?php echo json_encode(admin_lang('Confirm Action'), 15, 512) ?>;
                bodyEl.textContent = (i18n[action + 'Question'] || <?php echo json_encode(admin_lang('Are you sure?'), 15, 512) ?>) + (exchangeName ? ' ' + exchangeName : '');
                confirmBtn.textContent = i18n[action + 'Label'] || <?php echo json_encode(admin_lang('Confirm'), 15, 512) ?>;
                confirmBtn.classList.remove('btn-success', 'btn-warning');
                confirmBtn.classList.add(action === 'enable' ? 'btn-success' : 'btn-warning');

                const modal = getModal();
                modal && modal.show();
            });

            confirmBtn.addEventListener('click', function () {
                if (!pendingForm) {
                    return;
                }

                confirmBtn.setAttribute('disabled', 'disabled');
                pendingForm.submit();
            });
        })();
    </script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\exchanges\index.blade.php ENDPATH**/ ?>