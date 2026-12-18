<?php $__env->startSection('title', admin_lang('Trading Bots')); ?>

<?php $__env->startSection('content'); ?>
    <?php
        $activeFilters = $activeFilters ?? [];
        $filterStatus = (string) ($activeFilters['status'] ?? 'all');
        $filterMode = (string) ($activeFilters['mode'] ?? 'all');
        $filterPosition = (string) ($activeFilters['position'] ?? 'all');
        $filterOrder = (string) ($activeFilters['order'] ?? 'newest');
        $filterSymbol = (string) ($activeFilters['symbol'] ?? '');
        $filterSearch = (string) ($activeFilters['search'] ?? '');

        $summaryPnl = (float) ($summary['overall_pnl'] ?? 0);
        $summaryPnlClass = $summaryPnl > 0 ? 'text-success' : ($summaryPnl < 0 ? 'text-danger' : 'text-muted');
        $summaryUnrealized = (float) ($summary['unrealized_profit'] ?? 0);
        $summaryUnrealizedClass = $summaryUnrealized > 0 ? 'text-success' : ($summaryUnrealized < 0 ? 'text-danger' : 'text-muted');
    ?>

    <div class="card custom-card mb-3">
        <div class="card-body">
            <?php if(!empty($selectedUser)): ?>
                <div class="alert alert-info mb-3">
                    <strong><?php echo e(admin_lang('User Filter')); ?>:</strong>
                    <?php echo e($selectedUser->name); ?> (<?php echo e($selectedUser->email); ?>)
                    <a href="<?php echo e(route('admin.trading-bots.bots')); ?>" class="btn btn-sm btn-outline-primary ms-2"><?php echo e(admin_lang('View All Bots')); ?></a>
                </div>
            <?php endif; ?>

            <form method="GET" action="<?php echo e(route('admin.trading-bots.bots')); ?>" class="admin-bot-filters">
                <?php if(!empty($selectedUser)): ?>
                    <input type="hidden" name="user" value="<?php echo e($selectedUser->id); ?>">
                <?php endif; ?>
                <div class="admin-bot-filter-item admin-bot-filter-item-search">
                    <label class="form-label"><?php echo e(admin_lang('Search')); ?></label>
                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        value="<?php echo e($filterSearch); ?>"
                        placeholder="<?php echo e(admin_lang('Bot name or owner')); ?>">
                </div>
                <div class="admin-bot-filter-item">
                    <label class="form-label"><?php echo e(admin_lang('Symbol')); ?></label>
                    <input
                        type="text"
                        name="symbol"
                        class="form-control"
                        value="<?php echo e($filterSymbol); ?>"
                        placeholder="BTCUSDT">
                </div>
                <div class="admin-bot-filter-item">
                    <label class="form-label"><?php echo e(admin_lang('Status')); ?></label>
                    <select name="status" class="form-select">
                        <?php $__currentLoopData = $statusOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($value); ?>" <?php echo e($filterStatus === (string) $value ? 'selected' : ''); ?>><?php echo e($label); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="admin-bot-filter-item">
                    <label class="form-label"><?php echo e(admin_lang('Mode')); ?></label>
                    <select name="mode" class="form-select">
                        <?php $__currentLoopData = $modeOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($value); ?>" <?php echo e($filterMode === (string) $value ? 'selected' : ''); ?>><?php echo e($label); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="admin-bot-filter-item">
                    <label class="form-label"><?php echo e(admin_lang('Position')); ?></label>
                    <select name="position" class="form-select">
                        <?php $__currentLoopData = $positionOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($value); ?>" <?php echo e($filterPosition === (string) $value ? 'selected' : ''); ?>><?php echo e($label); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="admin-bot-filter-item admin-bot-filter-item-sort">
                    <label class="form-label"><?php echo e(admin_lang('Sort')); ?></label>
                    <select name="order" class="form-select">
                        <?php $__currentLoopData = $orderOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($value); ?>" <?php echo e($filterOrder === (string) $value ? 'selected' : ''); ?>><?php echo e($label); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="admin-bot-filter-actions d-flex gap-2">
                    <button class="btn btn-primary"><?php echo e(admin_lang('Apply')); ?></button>
                    <a href="<?php echo e(route('admin.trading-bots.bots', !empty($selectedUser) ? ['user' => $selectedUser->id] : [])); ?>" class="btn btn-secondary"><?php echo e(admin_lang('Reset')); ?></a>
                </div>
            </form>
        </div>
    </div>

    <?php if($showOpenPositionMetrics): ?>
        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="text-muted small"><?php echo e(admin_lang('Overall PnL')); ?></div>
                        <div class="fw-semibold <?php echo e($summaryPnlClass); ?>">
                            <?php echo e($summaryPnl > 0 ? '+' : ''); ?><?php echo e(number_format($summaryPnl, 2)); ?> USDT
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="text-muted small"><?php echo e(admin_lang('Wins')); ?></div>
                        <div class="fw-semibold text-success"><?php echo e((int) ($summary['total_wins'] ?? 0)); ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="text-muted small"><?php echo e(admin_lang('Losses')); ?></div>
                        <div class="fw-semibold text-danger"><?php echo e((int) ($summary['total_losses'] ?? 0)); ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="text-muted small"><?php echo e(admin_lang('Trades')); ?></div>
                        <div class="fw-semibold"><?php echo e((int) ($summary['total_trades'] ?? 0)); ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="text-muted small"><?php echo e(admin_lang('Unrealized Profit')); ?></div>
                        <div class="fw-semibold <?php echo e($summaryUnrealizedClass); ?>">
                            <?php echo e($summaryUnrealized > 0 ? '+' : ''); ?><?php echo e(number_format($summaryUnrealized, 2)); ?> USDT
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="text-muted small"><?php echo e(admin_lang('Total Margin')); ?></div>
                        <div class="fw-semibold"><?php echo e(number_format((float) ($summary['total_margin'] ?? 0), 2)); ?> USDT</div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="text-muted small"><?php echo e(admin_lang('Average Leverage')); ?></div>
                        <div class="fw-semibold"><?php echo e(number_format((float) ($summary['average_leverage'] ?? 0), 2)); ?>x</div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if($bots->count()): ?>
        <div class="card custom-card mb-3">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th><?php echo e(admin_lang('Bot')); ?></th>
                                <th><?php echo e(admin_lang('Owner')); ?></th>
                                <th><?php echo e(admin_lang('Exchange API')); ?></th>
                                <th><?php echo e(admin_lang('Margin Mode')); ?></th>
                                <th><?php echo e(admin_lang('Performance')); ?></th>
                                <th><?php echo e(admin_lang('Unrealized PnL')); ?></th>
                                <th><?php echo e(admin_lang('Date Opened')); ?></th>
                                <th><?php echo e(admin_lang('Last Open')); ?></th>
                                <th><?php echo e(admin_lang('Status')); ?></th>
                                <th><?php echo e(admin_lang('Enabled At')); ?></th>
                                <th class="text-end admin-bot-actions-column"><?php echo e(admin_lang('Action')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $__currentLoopData = $bots; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $bot): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <?php
                                    $pnlClass = $bot->cumulative_pnl > 0 ? 'text-success' : ($bot->cumulative_pnl < 0 ? 'text-danger' : 'text-muted');
                                    $exchange = $bot->exchangeApiKey?->exchange;
                                    $exchangeName = $exchange ? $exchange->displayLabel() : '-';
                                    $marginMode = $bot->normalizedMarginMode();
                                    $activePosition = $bot->activePosition;
                                    $hasActivePosition = (bool) $activePosition;
                                    $openedAt = $activePosition?->created_at ?? $bot->bot_opened;
                                    $unrealized = $hasActivePosition ? (float) ($activePosition->pnl ?? 0) : null;
                                    $unrealizedClass = $unrealized > 0 ? 'text-success' : ($unrealized < 0 ? 'text-danger' : 'text-muted');
                                ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?php echo e($bot->name); ?></div>
                                        <div class="text-muted small"><?php echo e($bot->symbol); ?> <i class="fas fa-circle" style="font-size: 4px; vertical-align: middle; opacity: 0.6; margin: 0 4px;"></i> <?php echo e(ucfirst($bot->bot_type)); ?></div>
                                    </td>
                                    <td>
                                        <?php if($bot->user): ?>
                                            <a href="<?php echo e(route('admin.trading-bots.bots', ['user' => $bot->user->id])); ?>" class="text-decoration-none">
                                                <div><?php echo e($bot->user->name); ?></div>
                                                <div class="text-muted small"><?php echo e($bot->user->email); ?></div>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div><?php echo e($exchangeName); ?></div>
                                        <div class="text-muted small"><?php echo e(optional($bot->exchangeApiKey)->name ?: '-'); ?></div>
                                    </td>
                                    <td>
                                        <?php if(!$exchange || $exchange->isSpotMarket()): ?>
                                            <span class="text-muted"><?php echo e($exchange ? admin_lang('N/A') : '-'); ?></span>
                                        <?php elseif($marginMode): ?>
                                            <span class="badge <?php echo e($marginMode === \App\Models\Bot::MARGIN_MODE_CROSS ? 'bg-info' : 'bg-primary'); ?>">
                                                <?php echo e(admin_lang(ucfirst($marginMode))); ?>

                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-warning"><?php echo e(admin_lang('Review required')); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="fw-semibold <?php echo e($pnlClass); ?>">
                                            <?php echo e($bot->cumulative_pnl > 0 ? '+' : ''); ?><?php echo e(number_format($bot->cumulative_pnl, 2)); ?> USDT
                                        </div>
                                        <div class="small d-flex gap-2">
                                            <span class="text-success fw-semibold"><?php echo e($bot->total_wins); ?>W</span>
                                            <span class="text-danger fw-semibold"><?php echo e($bot->total_losses); ?>L</span>
                                            <span class="text-muted"><?php echo e($bot->total_trades); ?>T</span>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if($hasActivePosition): ?>
                                            <span class="fw-semibold <?php echo e($unrealizedClass); ?>">
                                                <?php echo e($unrealized > 0 ? '+' : ''); ?><?php echo e(number_format($unrealized, 2)); ?> USDT
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if($openedAt): ?>
                                            <?php echo e($openedAt->format('M d, Y H:i')); ?>

                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if($openedAt): ?>
                                            <?php echo e($openedAt->diffForHumans()); ?>

                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-column align-items-start gap-1">
                                            <span class="badge <?php echo e($bot->status ? 'bg-success' : 'bg-secondary'); ?>"><?php echo e($bot->status ? 'Enabled' : 'Disabled'); ?></span>
                                            <?php if($bot->is_public): ?>
                                                <span class="badge bg-info"><?php echo e(admin_lang('Public')); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td><?php echo e($bot->admin_activated_at ? $bot->admin_activated_at->format('M d, Y H:i') : '-'); ?></td>
                                    <td class="text-end admin-bot-actions-column">
                                        <div class="btn-group">
                                            <button type="button" class="btn btn-sm btn-light dropdown-toggle" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false" aria-label="<?php echo e(admin_lang('Bot actions')); ?>">
                                                <i class="fa fa-ellipsis-h text-muted"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                                <?php if (! ($executionSettingsEditableForAll)): ?>
                                                    <li>
                                                        <form action="<?php echo e(route('admin.trading-bots.bots.execution-settings-access', $bot)); ?>" method="POST">
                                                            <?php echo csrf_field(); ?>
                                                            <input type="hidden" name="execution_settings_editable" value="<?php echo e($bot->execution_settings_editable ? 0 : 1); ?>">
                                                            <button type="submit" class="dropdown-item">
                                                                <?php echo e($bot->execution_settings_editable ? admin_lang('Disable execution settings editing') : admin_lang('Enable execution settings editing')); ?>

                                                            </button>
                                                        </form>
                                                    </li>
                                                <?php endif; ?>
                                                <li>
                                                    <?php if($bot->status): ?>
                                                        <form action="<?php echo e(route('admin.trading-bots.bots.pause', $bot)); ?>" method="POST" class="js-admin-bot-toggle-form">
                                                            <?php echo csrf_field(); ?>
                                                            <button type="button" class="dropdown-item text-warning js-admin-bot-toggle" data-action="disable" data-bot-name="<?php echo e($bot->name); ?>" data-bot-symbol="<?php echo e($bot->symbol); ?>">
                                                                <i class="fa fa-toggle-off me-2"></i><?php echo e(admin_lang('Disable')); ?>

                                                            </button>
                                                        </form>
                                                    <?php else: ?>
                                                        <form action="<?php echo e(route('admin.trading-bots.bots.resume', $bot)); ?>" method="POST" class="js-admin-bot-toggle-form">
                                                            <?php echo csrf_field(); ?>
                                                            <button type="button" class="dropdown-item text-success js-admin-bot-toggle" data-action="enable" data-bot-name="<?php echo e($bot->name); ?>" data-bot-symbol="<?php echo e($bot->symbol); ?>">
                                                                <i class="fa fa-toggle-on me-2"></i><?php echo e(admin_lang('Enable')); ?>

                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                </li>
                                                <?php if(!$bot->is_child_bot): ?>
                                                    <li>
                                                        <a href="<?php echo e(route('admin.trading-bots.public.edit', $bot)); ?>" class="dropdown-item">
                                                            <i class="fa fa-globe me-2 text-primary"></i><?php echo e(admin_lang('Public')); ?>

                                                        </a>
                                                    </li>
                                                <?php endif; ?>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <?php echo e($bots->appends(request()->query())->links()); ?>

    <?php else: ?>
        <?php echo $__env->make('admin.includes.empty', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php endif; ?>

    <div class="modal fade" id="adminBotToggleConfirmModal" tabindex="-1" aria-labelledby="adminBotToggleConfirmModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content p-4">
                <div class="modal-header p-0 mb-3 border-0">
                    <h1 class="modal-title fs-5" id="adminBotToggleConfirmModalLabel"><?php echo e(admin_lang('Confirm Action')); ?></h1>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo e(admin_lang('Close')); ?>"></button>
                </div>
                <div class="modal-body p-0">
                    <p class="mb-0" id="adminBotToggleConfirmModalBody"></p>
                    <div class="row justify-content-center g-3 mt-3">
                        <div class="col-12 col-lg">
                            <button type="button" class="btn btn-secondary w-100" data-bs-dismiss="modal"><?php echo e(admin_lang('Cancel')); ?></button>
                        </div>
                        <div class="col-12 col-lg">
                            <button type="button" class="btn w-100" id="adminBotToggleConfirmModalConfirmBtn"><?php echo e(admin_lang('Confirm')); ?></button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('styles'); ?>
    <style>
        .admin-bot-filters {
            display: grid;
            grid-template-columns: minmax(240px, 1.8fr) repeat(4, minmax(160px, 1fr)) minmax(120px, 0.8fr);
            gap: 1rem;
            align-items: end;
        }

        .admin-bot-filter-item {
            min-width: 0;
        }

        .admin-bot-filter-item .form-control,
        .admin-bot-filter-item .form-select {
            width: 100%;
        }

        .admin-bot-filter-actions {
            grid-column: 1 / -1;
            flex-wrap: wrap;
        }

        .admin-bot-actions-column {
            width: 1%;
            white-space: nowrap;
        }

        @media (max-width: 1399.98px) {
            .admin-bot-filters {
                grid-template-columns: repeat(3, minmax(180px, 1fr));
            }
        }

        @media (max-width: 991.98px) {
            .admin-bot-filters {
                grid-template-columns: repeat(2, minmax(170px, 1fr));
            }
        }

        @media (max-width: 575.98px) {
            .admin-bot-filters {
                grid-template-columns: 1fr;
            }
        }
    </style>
<?php $__env->stopPush(); ?>

<?php $__env->startPush('scripts'); ?>
    <script>
        (function () {
            if (window.bootstrap?.Dropdown) {
                document.querySelectorAll('.admin-bot-actions-column .dropdown-toggle').forEach((toggle) => {
                    window.bootstrap.Dropdown.getOrCreateInstance(toggle, {
                        popperConfig: { strategy: 'fixed' },
                    });
                });
            }

            let pendingForm = null;
            const modalEl = document.getElementById('adminBotToggleConfirmModal');
            const titleEl = document.getElementById('adminBotToggleConfirmModalLabel');
            const bodyEl = document.getElementById('adminBotToggleConfirmModalBody');
            const confirmBtn = document.getElementById('adminBotToggleConfirmModalConfirmBtn');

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
                enableTitle: <?php echo json_encode(admin_lang('Enable Bot'), 15, 512) ?>,
                disableTitle: <?php echo json_encode(admin_lang('Disable Bot'), 15, 512) ?>,
                enableQuestion: <?php echo json_encode(admin_lang('Are you sure you want to enable this bot?'), 15, 512) ?>,
                disableQuestion: <?php echo json_encode(admin_lang('Are you sure you want to disable this bot?'), 15, 512) ?>,
                enableLabel: <?php echo json_encode(admin_lang('Enable'), 15, 512) ?>,
                disableLabel: <?php echo json_encode(admin_lang('Disable'), 15, 512) ?>,
            };

            document.addEventListener('click', function (event) {
                const toggleBtn = event.target.closest('.js-admin-bot-toggle');

                if (!toggleBtn) {
                    return;
                }

                const form = toggleBtn.closest('form');

                if (!form) {
                    return;
                }

                pendingForm = form;
                confirmBtn.removeAttribute('disabled');

                const action = (toggleBtn.getAttribute('data-action') || '').toLowerCase();
                const isEnable = action === 'enable';

                const botName = toggleBtn.getAttribute('data-bot-name') || '';
                const botSymbol = toggleBtn.getAttribute('data-bot-symbol') || '';

                titleEl.textContent = isEnable ? i18n.enableTitle : i18n.disableTitle;
                confirmBtn.textContent = isEnable ? i18n.enableLabel : i18n.disableLabel;
                confirmBtn.classList.remove('btn-success', 'btn-warning', 'btn-danger');
                confirmBtn.classList.add(isEnable ? 'btn-success' : 'btn-warning');

                const parts = [];
                if (botName) parts.push(botName);
                if (botSymbol) parts.push('(' + botSymbol + ')');
                const botLabel = parts.length ? ' ' + parts.join(' ') : '';
                bodyEl.textContent = (isEnable ? i18n.enableQuestion : i18n.disableQuestion) + botLabel;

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

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\bots\index.blade.php ENDPATH**/ ?>